<?php

namespace App\Actions;

use App\Jobs\ImportTopicDocument;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\TopicQuestionGenerator;
use App\Services\Documents\DocumentTextExtractor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SyncTopicDocument
{
    public function __construct(
        private readonly TopicQuestionGenerator $questions,
        private readonly GenerateTopicEvaluation $evaluation,
        private readonly GenerateTopicActivity $activity,
        private readonly PublishDocumentCategories $publish,
    ) {}

    /** @return array<string, mixed> */
    public function step(Topic $topic, User $user): array
    {
        $source = $this->source($topic);
        if (GenerateTopicModule::enabled()) {
            if (($source->document['status'] ?? null) !== 'ready') {
                if (($source->document['status'] ?? null) === 'failed') {
                    $source->update(['document' => [...$source->document, 'status' => 'queued', 'error' => null]]);
                    ImportTopicDocument::dispatch($source->id, $user->id, $source->document['path'])->afterCommit();
                }
            } elseif ($this->status($source)['status'] !== 'completed') {
                $id = app(StartContentGeneration::class)->handle($user, 'lesson', $source->id, ['document' => true, 'force' => true]);
                $source->refresh();
                $source->update(['document' => [...$source->document, 'generation_id' => $id]]);
            }

            return $this->status($source->fresh());
        }
        $lock = Cache::lock('module-sync:'.$source->id, 650);
        abort_unless($lock->get(), 409, 'This module is already syncing. Please wait a moment.');
        try {
            if (($source->document['status'] ?? null) !== 'ready') {
                $job = new ImportTopicDocument($source->id, $user->id, $source->document['path']);
                $job->handle(app(DocumentTextExtractor::class), app(StartContentGeneration::class), queueGeneration: false);
                $source->refresh();
                if (($source->document['status'] ?? null) !== 'ready') {
                    throw ValidationException::withMessages(['document' => $source->document['error'] ?? 'The module could not be read. Please upload a searchable document.']);
                }

                return $this->status($source);
            }
            if (! config('xplora.documents.use_ai')) {
                $this->consolidate($source);
                $source->refresh();
                $quiz = $this->evaluation->handle($source);
                if ($quiz === null) {
                    throw ValidationException::withMessages(['document' => 'The module needs readable sentences or worked math examples to create an assessment. Upload a searchable document with lesson text.']);
                }
                $source->refresh();
                $hash = GenerateTopicEvaluation::sourceHash($source);
                $game = $source->activities()->where('configuration->source_hash', $hash)->first();
                if ($game === null || $game->rounds() === []) {
                    $game = $this->activity->handle($source, force: true);
                }
                if ($game === null) {
                    throw ValidationException::withMessages(['document' => 'The module practice game could not be prepared. Retry to continue.']);
                }
                $wasPublished = $source->isPublished();
                $this->publish->handle($source);
                $source->refresh();
                if (! $wasPublished && $source->isPublished()) {
                    $source->update(['document' => [...$source->document, 'video_status' => 'pending']]);
                } elseif ($wasPublished && ($source->document['video_status'] ?? null) === 'pending') {
                    $video = app(DiscoverLessonVideo::class)->handle($source->lesson);
                    $source->update(['document' => [...$source->document, 'video_status' => $video === null ? 'unavailable' : 'ready']]);
                }

                return $this->status($source->fresh());
            }
            foreach ($this->categories($source) as $category) {
                $hash = GenerateTopicEvaluation::sourceHash($category);
                $quiz = $category->evaluations()->where('source_hash', $hash)->first();
                if ($quiz === null || $quiz->questions()->count() < GenerateTopicEvaluation::questionLimit()) {
                    $key = $this->preparedKey($category, $hash);
                    $prepared = Cache::get($key, []);
                    $remaining = GenerateTopicEvaluation::questionLimit() - count($prepared);
                    if ($remaining > 0) {
                        $batch = $this->questions->generate($category, min(5, $remaining), includeDraftLesson: true, deadline: microtime(true) + 20,
                            excludedPrompts: array_column($prepared, 'prompt'));
                        if ($batch === []) {
                            throw ValidationException::withMessages(['document' => ($this->questions->failureMessage() ?? 'The AI provider could not finish this batch.').' Your completed steps are saved. Retry sync to continue.']);
                        }
                        array_push($prepared, ...$batch);
                        Cache::put($key, $prepared, now()->addDay());
                    }
                    if (count($prepared) === GenerateTopicEvaluation::questionLimit()) {
                        if ($this->evaluation->handle($category, preparedQuestions: $prepared) === null) {
                            throw ValidationException::withMessages(['document' => 'The lesson changed during sync. Retry to prepare its updated assessment.']);
                        }
                        Cache::forget($key);
                    }

                    return $this->status($source);
                }
                $game = $category->activities()->where('configuration->source_hash', $hash)->first();
                if ($game === null || $game->rounds() === []) {
                    $enabled = config('xplora.ai.enabled');
                    try {
                        config()->set('xplora.ai.enabled', false);
                        $game = $this->activity->handle($category, force: true);
                    } finally {
                        config()->set('xplora.ai.enabled', $enabled);
                    }
                    if ($game === null) {
                        throw ValidationException::withMessages(['document' => 'Practice games could not be prepared. Retry sync to continue.']);
                    }

                    return $this->status($source);
                }
            }
            $this->publish->handle($source);

            return $this->status($source->fresh());
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, mixed> */
    public function status(Topic $topic): array
    {
        $source = $this->source($topic);
        if (GenerateTopicModule::enabled()) {
            $generation = Cache::get('generation:'.($source->document['generation_id'] ?? ''), []);
            $hash = GenerateTopicEvaluation::sourceHash($source);
            $quiz = $source->evaluations()->where('source_hash', $hash)->first();
            $game = $source->activities()->where('configuration->source_hash', $hash)->first();
            $complete = ($source->document['pipeline_version'] ?? null) === 'v1' && ! ($source->document['auto_publish'] ?? false)
                && $quiz !== null && $quiz->questions()->count() >= GenerateTopicEvaluation::requiredQuestionCount($source)
                && $game !== null && $game->rounds() !== [];
            $documentStatus = $source->document['status'] ?? null;
            $status = $generation['status'] ?? match ($documentStatus) {
                'failed' => 'failed',
                'processing' => 'running',
                default => 'queued',
            };
            $status = $status === 'completed' ? ($complete ? 'completed' : 'failed') : $status;
            $progress = $generation['progress'] ?? ($complete ? 100 : ($documentStatus === 'processing' ? 10 : 0));
            $message = $generation['message'] ?? match ($status) {
                'running' => $documentStatus === 'processing'
                    ? 'Reading the uploaded module and preparing its lesson sections…'
                    : 'Preparing lessons, assessment questions, and practice games…',
                'failed' => $source->document['error'] ?? 'Preparation could not finish. Retry module preparation.',
                'completed' => 'Lessons, flashcards, matching games, and quiz are ready.',
                default => 'Queued for background document and module preparation.',
            };

            return ['status' => $generation === [] && $complete ? 'completed' : $status, 'progress' => $progress,
                'message' => $message,
                'error' => $status === 'failed' ? ($source->document['error'] ?? $generation['message'] ?? 'Preparation could not finish. Retry to continue.') : null,
                'categories' => [], 'background' => true];
        }
        $read = ($source->document['status'] ?? null) === 'ready';
        $rows = $read ? $this->categories($source)->map(function (Topic $category): array {
            $hash = GenerateTopicEvaluation::sourceHash($category);
            $quiz = $category->evaluations()->where('source_hash', $hash)->first();
            $game = $category->activities()->where('configuration->source_hash', $hash)->first();

            return ['id' => $category->id, 'title' => $category->title, 'status' => $category->status->value,
                'questions' => $quiz?->questions()->count() ?? count(Cache::get($this->preparedKey($category, $hash), [])),
                'required' => GenerateTopicEvaluation::requiredQuestionCount($category), 'quiz_ready' => $quiz !== null && $quiz->questions()->count() >= GenerateTopicEvaluation::requiredQuestionCount($category),
                'game_ready' => $game !== null && $game->rounds() !== []];
        }) : collect();
        $finished = $read && $rows->isNotEmpty() && $rows->every(fn (array $row): bool => $row['quiz_ready'] && $row['game_ready'])
            && ! ($source->document['auto_publish'] ?? false);
        $progress = $read ? 20 + (int) round($rows->sum(fn (array $row): float => 60 * min(1, $row['questions'] / $row['required']) + ($row['game_ready'] ? 15 : 0)) / max(1, $rows->count())) : 0;

        return ['status' => $finished ? 'completed' : (($source->document['status'] ?? null) === 'failed' ? 'failed' : ($read ? 'running' : 'queued')),
            'progress' => $finished ? 100 : $progress, 'categories' => $rows->values()->all(),
            'message' => $finished ? 'Module synced. Lessons, assessments, and games are ready for students.' : ($read ? 'Preparing each category assessment and practice game.' : 'The document is waiting to be read. Sync module to continue.'),
            'error' => $source->document['error'] ?? null,
            'video_status' => $source->document['video_status'] ?? null];
    }

    private function source(Topic $topic): Topic
    {
        abort_unless($topic->document !== null, 404);

        return Topic::findOrFail($topic->document['source_topic_id'] ?? $topic->id);
    }

    /** @return Collection<int, Topic> */
    private function categories(Topic $source): Collection
    {
        return Topic::where('document->source_topic_id', $source->id)->where('document->path', $source->document['path'])
            ->where('status', '!=', 'archived')->orderBy('order')->get();
    }

    private function preparedKey(Topic $topic, string $hash): string
    {
        return 'module-sync:questions:'.$topic->id.':'.$hash;
    }

    private function consolidate(Topic $source): void
    {
        $categories = $this->categories($source);
        if ($categories->count() < 2 || ! ($source->document['auto_publish'] ?? false)) {
            return;
        }
        if ($categories->contains(fn (Topic $topic): bool => $topic->status->value !== 'draft' || $topic->progress()->exists())) {
            throw ValidationException::withMessages(['document' => 'This older module has student activity. Its existing categories are preserved; ask the administrator to prepare a replacement module.']);
        }
        $backup = $categories->map(fn (Topic $topic): array => ['id' => $topic->id, 'status' => $topic->status->value, 'document' => $topic->document,
            'lesson_status' => $topic->lesson?->status->value, 'section_count' => $topic->lesson?->sections()->count()]);
        if (! Storage::disk('local')->put('module-backups/'.$source->id.'/before-consolidation-'.now()->format('YmdHis').'.json', $backup->toJson())) {
            throw ValidationException::withMessages(['document' => 'The module could not be safely backed up. Retry sync to continue.']);
        }
        DB::transaction(function () use ($source, $categories): void {
            $root = Topic::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $lesson = $root->lesson;
            $order = (int) $lesson->sections()->max('order') + 1;
            foreach ($categories->sortBy(fn (Topic $topic): int => (int) ($topic->document['category_index'] ?? 0)) as $category) {
                if ($category->id === $root->id) {
                    continue;
                }
                foreach ($category->lesson->sections()->orderBy('order')->cursor() as $section) {
                    $lesson->sections()->create(['title' => null, 'body' => $section->body, 'order' => $order++]);
                }
                $category->update(['status' => 'archived']);
                $category->lesson->update(['status' => 'archived']);
                $category->evaluations()->update(['status' => 'archived']);
                $category->activities()->update(['status' => 'archived']);
            }
            $root->update(['document' => [...$root->document, 'single_module' => true]]);
        });
    }
}
