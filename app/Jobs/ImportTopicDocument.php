<?php

namespace App\Jobs;

use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Models\Topic;
use App\Models\User;
use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImportTopicDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public int $topicId, public int $userId, public string $path) {}

    /**
     * Execute the job.
     */
    public function handle(DocumentTextExtractor $extractor, StartContentGeneration $generation): void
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
        try {
            $text = $extractor->extract(Storage::disk('local')->path($this->path), $topic->document['extension']);
        } catch (Throwable $exception) {
            $this->fail($exception);

            return;
        }
        DB::transaction(function () use ($text): void {
            $topic = Topic::whereKey($this->topicId)->lockForUpdate()->firstOrFail();
            if (($topic->document['path'] ?? null) !== $this->path) {
                return;
            }
            $lesson = $topic->lesson()->firstOrCreate([], ['title' => $topic->title, 'status' => ContentStatus::Draft, 'order' => 0]);
            $lesson->update(['title' => $topic->title, 'introduction' => null, 'status' => ContentStatus::Draft]);
            $lesson->sections()->delete();
            foreach (mb_str_split($text, 5000) as $index => $body) {
                $lesson->sections()->create(['title' => null, 'body' => $body, 'order' => $index]);
            }
            $topic->update([
                'short_description' => mb_substr(preg_replace('/\s+/u', ' ', $text) ?? $text, 0, 500),
                'estimated_minutes' => max(1, min(240, (int) ceil(str_word_count($text) / 180))),
                'document' => [...$topic->document, 'status' => 'ready', 'error' => null],
            ]);
        });
        $topic->refresh();
        if (($topic->document['path'] ?? null) !== $this->path) {
            return;
        }
        $id = $generation->handle($user, 'lesson', $topic->id, ['document' => true, 'force' => true]);
        $topic->update(['document' => [...$topic->document, 'generation_id' => $id]]);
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
