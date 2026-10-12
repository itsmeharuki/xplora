<?php

namespace App\Jobs;

use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentCategorizer;
use App\Services\Documents\DocumentTextCleaner;
use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportTopicDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public int $topicId, public int $userId, public string $path) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('module-sync:'.$this->topicId))->withPrefix('')->shared()->releaseAfter(5)->expireAfter(650)];
    }

    /**
     * Execute the job.
     */
    public function handle(DocumentTextExtractor $extractor, StartContentGeneration $generation, ?DocumentCategorizer $categorizer = null, bool $queueGeneration = true, ?DocumentTextCleaner $cleaner = null): void
    {
        $topic = Topic::findOrFail($this->topicId);
        if (($topic->document['path'] ?? null) !== $this->path || ($topic->document['status'] ?? null) === 'ready') {
            return;
        }
        $user = User::findOrFail($this->userId);
        if (! $user->isApproved() || ! $user->can('manage-content')) {
            throw new RuntimeException('Document processing stopped because your content-management access changed.');
        }
        $topic->update(['document' => [...$topic->document, 'status' => 'processing', 'error' => null]]);
        $categorizer ??= app(DocumentCategorizer::class);
        $cleaner ??= app(DocumentTextCleaner::class);
        $singleModule = ! config('xplora.documents.use_ai');
        $prepared = tmpfile();
        if ($prepared === false) {
            throw new RuntimeException('Temporary lesson storage is unavailable.');
        }
        try {
            $deadline = microtime(true) + ($queueGeneration ? 480 : 10);
            foreach ($extractor->chunks(Storage::disk('local')->path($this->path), $topic->document['extension']) as $chunk) {
                foreach ($singleModule ? [['title' => $topic->title, 'body' => $chunk]] : $categorizer->categorize($chunk, $topic->title, $deadline) as $category) {
                    $line = json_encode($category, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                    if (fwrite($prepared, $line) !== strlen($line)) {
                        throw new RuntimeException('There is not enough temporary storage to prepare the lesson.');
                    }
                }
            }
            rewind($prepared);
            DB::transaction(function () use ($prepared, $singleModule, $cleaner): void {
                $topic = Topic::whereKey($this->topicId)->lockForUpdate()->firstOrFail();
                if (($topic->document['path'] ?? null) !== $this->path) {
                    return;
                }
                $categoryIndex = 0;
                $sectionOrder = 0;
                $term = $topic->term()->lockForUpdate()->firstOrFail();
                $order = (int) $term->topics()->max('order');
                $metadata = [...$topic->document, 'source_topic_id' => $topic->id];
                while (($line = fgets($prepared)) !== false) {
                    $category = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    if (! $singleModule && $categoryIndex > 0 && $category['title'] === $topic->title) {
                        $category['title'] = mb_substr($topic->title, 0, 100).' — Part '.($categoryIndex + 1);
                    }
                    $current = $singleModule || $categoryIndex === 0 ? $topic : $term->topics()->create([
                        'title' => $category['title'], 'slug' => Str::slug($category['title']).'-'.Str::lower(Str::random(8)),
                        'status' => ContentStatus::Draft, 'estimated_minutes' => 1, 'order' => ++$order,
                    ]);
                    $current->update([
                        'title' => $category['title'],
                        'short_description' => $singleModule && $categoryIndex > 0 ? $current->short_description : mb_substr(preg_replace('/\s+/u', ' ', $category['body']) ?? $category['body'], 0, 500),
                        'estimated_minutes' => max(1, min(240, (int) ceil(str_word_count($category['body']) / 180))),
                        'document' => [...$metadata, 'category_index' => $singleModule ? 0 : $categoryIndex, 'status' => 'ready', 'error' => null],
                    ]);
                    $lesson = $current->lesson()->firstOrCreate([], ['title' => $current->title, 'status' => ContentStatus::Draft, 'order' => 0]);
                    $lesson->update(['title' => $current->title, 'introduction' => null, 'status' => ContentStatus::Draft]);
                    if (! $singleModule || $categoryIndex === 0) {
                        $lesson->sections()->delete();
                        $sectionOrder = 0;
                    }
                    foreach ($cleaner->split($category['body'], 5000) as $body) {
                        $lesson->sections()->create(['title' => $sectionOrder === 0 ? $category['title'] : null, 'body' => $body, 'order' => $sectionOrder++]);
                    }
                    $categoryIndex++;
                }
            });
        } catch (Throwable $exception) {
            if ($this->job !== null) {
                $this->fail($exception);
            } else {
                $this->failed($exception);
            }

            return;
        } finally {
            fclose($prepared);
        }
        $topic->refresh();
        if (! $queueGeneration) {
            return;
        }
        if (($topic->document['path'] ?? null) !== $this->path) {
            return;
        }
        foreach (Topic::where('document->source_topic_id', $topic->id)->where('document->path', $this->path)->orderBy('order')->cursor() as $category) {
            $id = $generation->handle($user, 'lesson', $category->id, ['document' => true, 'force' => true]);
            $category->refresh();
            $category->update(['document' => [...$category->document, 'generation_id' => $id]]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $topic = Topic::find($this->topicId);
        if ($topic !== null && ($topic->document['path'] ?? null) === $this->path) {
            $topic->update(['document' => [
                ...$topic->document, 'status' => 'failed',
                'error' => $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'This document could not be processed. Save a new copy as PDF, DOCX, or TXT and upload it again.',
            ]]);
        }
    }
}
