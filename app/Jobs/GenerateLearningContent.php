<?php

namespace App\Jobs;

use App\Actions\DiscoverLessonVideo;
use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicActivity;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\GenerateTopicModule;
use App\Actions\PublishDocumentCategories;
use App\Enums\ContentStatus;
use App\Models\Evaluation;
use App\Models\Section;
use App\Models\Term;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Documents\DocumentTextCleaner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class GenerateLearningContent implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 120;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    private ?string $pipelineFailure = null;

    /** @param array<string, mixed> $context */
    public function __construct(
        public string $generationId,
        public int $userId,
        public string $kind,
        public int $resourceId,
        public array $context = [],
    ) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping(($this->kind === 'exam' ? 'term:' : 'topic:').$this->resourceId))
            ->shared()->releaseAfter(5)->expireAfter(660)];
    }

    public function handle(GenerateTopicActivity $activity, GenerateTopicEvaluation $evaluation, DiscoverLessonVideo $video, GenerateTermAssessment $exam, ?PublishDocumentCategories $publish = null): void
    {
        $this->state('running', match ($this->kind) {
            'activity' => 'Creating practice games and checking their answers…',
            'video' => 'Searching for a short, topic-related math video…',
            'exam' => 'Creating and checking the final exam questions…',
            default => 'Creating topic quiz questions and checking their answers…',
        });
        $user = User::findOrFail($this->userId);
        abort_unless($user->isApproved(), 403);
        if ($this->kind === 'exam') {
            $term = Term::findOrFail($this->resourceId);
            Gate::forUser($user)->authorize('view', $term);
            if (isset($this->context['teacher_section_id'])) {
                $section = Section::findOrFail($this->context['teacher_section_id']);
                Gate::forUser($user)->authorize('manageFinalExam', [$term, $section]);
                if (! $term->sectionExamCompletion($section)['ready']) {
                    $this->state('failed', 'All approved students in this section must complete every topic in this term before generating the final exam.');

                    return;
                }
            } elseif (! $user->canTakeQuizzes() || ! $term->sectionCompletion($user)['ready']) {
                $this->state('failed', 'Your section must complete all published topics before the exam is available.');

                return;
            }
            $result = $exam->handle($term);
        } else {
            $topic = Topic::findOrFail($this->resourceId);
            Gate::forUser($user)->authorize('view', $topic);
            if (in_array($this->kind, ['lesson', 'topic', 'video'], true) || ($this->context['force'] ?? false)) {
                Gate::forUser($user)->authorize('manage-content');
            } else {
                abort_unless($user->canTakeQuizzes(), 403);
            }
            $result = match ($this->kind) {
                'activity' => GenerateTopicModule::enabled() && ($this->context['force'] ?? false)
                    ? $this->prepareLesson($topic, $activity, $evaluation, $video)
                    : $activity->handle($topic, force: (bool) ($this->context['force'] ?? false), context: $this->context['content'] ?? []),
                'evaluation' => $evaluation->handle($topic, force: (bool) ($this->context['force'] ?? false)),
                'topic' => GenerateTopicModule::enabled() ? $this->prepareLesson($topic, $activity, $evaluation, $video) : $evaluation->handle($topic, force: (bool) ($this->context['force'] ?? false)),
                'video' => $video->handle($topic->lesson ?? $topic->lesson()->make(['title' => $topic->title, 'status' => $topic->status, 'order' => 0])),
                'lesson' => $this->prepareLesson($topic, $activity, $evaluation, $video),
                default => null,
            };
            if ($result !== null && $topic->document !== null) {
                ($publish ?? app(PublishDocumentCategories::class))->handle($topic->fresh());
            }
            if ($result !== null && $topic->document === null && ($this->context['auto_publish'] ?? false)) {
                DB::transaction(function () use ($topic): void {
                    $current = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
                    if ($current->status !== ContentStatus::Draft) {
                        return;
                    }
                    $current->update(['status' => ContentStatus::Published]);
                    $current->lesson?->update(['status' => ContentStatus::Published]);
                    $hash = GenerateTopicEvaluation::sourceHash($current);
                    $current->evaluations()->where('source_hash', $hash)->update(['status' => ContentStatus::Published]);
                    $current->activities()->where('configuration->source_hash', $hash)->update(['status' => ContentStatus::Published]);
                });
            }
        }
        if ($result === null) {
            if (($this->kind === 'exam' || ($this->context['document'] ?? false))
                && ! in_array($this->connection ?? config('queue.default'), ['sync', 'deferred'], true) && app(AiClient::class)->configured()
                && $this->job !== null && $this->attempts() < 4) {
                $this->state('queued', 'The content provider could not finish. Retrying automatically…');
                $this->release([30, 120, 300][$this->attempts() - 1]);

                return;
            }
            $message = match ($this->kind) {
                'activity' => $this->pipelineFailure ?? $activity->failureMessage(),
                'video' => 'No video passed the math and topic relevance checks. You can retry or choose a video manually.',
                default => ($this->context['document'] ?? false)
                    ? (GenerateTopicModule::enabled()
                        ? ($this->pipelineFailure ?? 'The module pipeline could not finish. Previous content is preserved. Retry module preparation.')
                        : 'Your document lesson is ready, but its quiz or practice games could not finish. Use the generation buttons to retry.')
                    : (GenerateTopicModule::enabled() && in_array($this->kind, ['lesson', 'topic'], true) ? $this->pipelineFailure : $evaluation->failureMessage()),
            };
            $this->state('failed', $message ?? 'Generation could not finish. Previous content is preserved. Please retry.');

            return;
        }
        $this->state('completed', 'Your content is ready.', 100);
    }

    private function prepareLesson(Topic $topic, GenerateTopicActivity $activity, GenerateTopicEvaluation $evaluation, DiscoverLessonVideo $video): ?Evaluation
    {
        if (GenerateTopicModule::enabled()) {
            $module = app(GenerateTopicModule::class);
            $result = $module->handle($topic,
                fn (string $message, int $progress) => $this->state('running', $message, $progress));
            $this->pipelineFailure = $module->failureMessage();
            if ($result === null && $topic->document !== null) {
                $this->state('running', 'The AI provider is busy. Preparing the lesson and games directly from the uploaded module…', 50);
                $result = $this->prepareFromUploadedSource($topic, $evaluation, $activity);
            }
            if ($result !== null && ($this->context['auto_video'] ?? false)) {
                $lesson = $topic->fresh()->lesson;
                if ($lesson !== null) {
                    $this->state('running', 'Module ready. Searching for a related lesson video…', 98);
                    $video->handle($lesson);
                }
            }

            return $result;
        }
        $result = $evaluation->handle($topic);
        if ($result === null && ! ($this->context['document'] ?? false)) {
            return null;
        }
        $findVideo = (($this->context['auto_video'] ?? false) || ($topic->document !== null && ! config('xplora.documents.use_ai'))) && $topic->lesson !== null;
        $this->state('running', $result !== null
            ? 'Topic quiz ready. Creating practice games and checking their answers…'
            : 'Quiz generation could not finish. Preparing practice games from the document…', $findVideo ? 33 : 50);
        $game = $activity->handle($topic, force: (bool) ($this->context['force'] ?? false));
        if ($findVideo) {
            $this->state('running', 'Quiz and practice step finished. Searching for a topic-related math video…', 67);
            $video->handle($topic->lesson);
        }

        if (($this->context['document'] ?? false) && $game === null) {
            return null;
        }

        return $result;
    }

    private function prepareFromUploadedSource(Topic $topic, GenerateTopicEvaluation $evaluation, GenerateTopicActivity $activity): ?Evaluation
    {
        $sourceSections = $topic->document['source_input']['lesson']['sections'] ?? [];
        if ($sourceSections === []) {
            return null;
        }

        $cleaner = app(DocumentTextCleaner::class);
        $lesson = $topic->lesson()->firstOrCreate([], ['title' => $topic->title, 'status' => $topic->status, 'order' => 0]);
        $lesson->update(['introduction' => $topic->short_description, 'status' => $topic->status]);
        $lesson->sections()->delete();
        $order = 0;
        foreach ($sourceSections as $sourceSection) {
            foreach ($cleaner->split((string) ($sourceSection['body'] ?? ''), 5000) as $part => $body) {
                $lesson->sections()->create([
                    'title' => $part === 0 ? ($sourceSection['title'] ?? null) : null,
                    'body' => $body,
                    'order' => $order++,
                ]);
            }
        }

        $originalUseAi = config('xplora.documents.use_ai');
        config()->set('xplora.documents.use_ai', false);
        try {
            $topic->refresh();
            $topic->update(['document' => [...$topic->document, 'pipeline_version' => 'source-v1']]);
            $result = $evaluation->handle($topic->fresh(), force: true);
            if ($result === null) {
                $topic->refresh();
                $topic->update(['document' => array_diff_key($topic->document, ['pipeline_version' => true])]);

                return null;
            }

            $game = $activity->handle($topic->fresh(), force: true);
            if ($game === null) {
                $topic->refresh();
                $topic->update(['document' => array_diff_key($topic->document, ['pipeline_version' => true])]);

                return null;
            }

            return $result;
        } finally {
            config()->set('xplora.documents.use_ai', $originalUseAi);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->state('failed', $exception !== null && $exception::class === \RuntimeException::class
            ? $exception->getMessage()
            : 'Generation stopped before it finished. Previous content is preserved. Please retry.');
    }

    private function state(string $status, string $message, ?int $progress = null): void
    {
        $previous = Cache::get('generation:'.$this->generationId, []);
        Cache::put('generation:'.$this->generationId, [
            ...$previous,
            'user_id' => $this->userId, 'status' => $status, 'message' => $message,
            'progress' => max($progress ?? 0, $previous['progress'] ?? 0),
            'created_at' => $previous['created_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ], now()->addHour());
        if (in_array($status, ['queued', 'running'], true)) {
            Cache::put('generation:active:'.$this->userId.':'.$this->kind.':'.$this->resourceId, $this->generationId, now()->addMinutes(15));
        }
    }
}
