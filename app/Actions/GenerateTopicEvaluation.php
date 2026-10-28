<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Evaluation;
use App\Models\Topic;
use App\Services\Ai\TopicQuestionGenerator;
use App\Services\Documents\SourceQuestionGenerator;
use Illuminate\Support\Facades\DB;

class GenerateTopicEvaluation
{
    public function __construct(private readonly TopicQuestionGenerator $questions) {}

    public function failureMessage(): ?string
    {
        return $this->questions->failureMessage();
    }

    /** @param list<array<string, mixed>>|null $preparedQuestions */
    public function handle(Topic $topic, bool $force = false, ?array $preparedQuestions = null, bool $replaceQuestions = false): ?Evaluation
    {
        if ($topic->isManuallyAuthored()) {
            return $topic->evaluations()->orderBy('id')->first();
        }
        if ($topic->status === ContentStatus::Archived) {
            return null;
        }
        $evaluation = $topic->evaluations()->orderBy('id')->first();
        $hash = self::sourceHash($topic);
        if (! $force && $evaluation?->source_hash === $hash) {
            return $evaluation;
        }
        $limit = self::questionLimit();
        $generated = $preparedQuestions ?? $this->questions->generate($topic, $limit, includeDraftLesson: ! $topic->isPublished());
        $sourceBased = $preparedQuestions === null && $topic->document !== null && ! config('xplora.documents.use_ai');
        if ($generated === [] || (! $sourceBased && count($generated) !== $limit)) {
            return null;
        }

        return DB::transaction(function () use ($topic, $generated, $hash, $force, $sourceBased, $replaceQuestions): ?Evaluation {
            $currentTopic = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
            if (self::sourceHash($currentTopic) !== $hash) {
                return null;
            }
            $evaluation = $currentTopic->evaluations()->orderBy('id')->first();
            if (! $force && $evaluation?->source_hash === $hash) {
                return $evaluation;
            }
            $evaluation ??= $currentTopic->evaluations()->create([
                'title' => $currentTopic->title.' evaluation', 'passing_score' => 60,
                'status' => $currentTopic->status,
                'instructions' => 'Answer all questions about this topic. Read each question carefully.',
            ]);
            $links = [];
            foreach (! $replaceQuestions && $currentTopic->document === null ? $evaluation->questions()->where('assessment_only', false)->get() : [] as $question) {
                $links[$question->id] = ['order' => count($links), 'points' => $question->points];
            }
            foreach ($generated as $data) {
                $question = $this->questions->store($currentTopic->id, $data);
                $links[$question->id] = ['order' => count($links), 'points' => 1];
            }
            $evaluation->questions()->sync($links);
            $evaluation->update(['source_hash' => $hash, 'generator' => $sourceBased ? 'source' : 'ai', 'status' => $currentTopic->status]);
            if ($sourceBased) {
                $currentTopic->update(['document' => [...$currentTopic->document, 'questions_required' => count($generated)]]);
            }

            return $evaluation;
        });
    }

    public static function sourceHash(Topic $topic): string
    {
        return hash('sha256', json_encode([
            TopicQuestionGenerator::content($topic, includeDraftLesson: ! $topic->isPublished()), self::questionLimit(),
            ($topic->document['pipeline_version'] ?? null) === 'v1' ? 'pipeline-v1' : ($topic->document !== null && ! config('xplora.documents.use_ai') ? SourceQuestionGenerator::VERSION : 'ai-v3-solving'),
        ], JSON_THROW_ON_ERROR));
    }

    public static function questionLimit(): int
    {
        return max(1, min(20, (int) config('xplora.evaluation.questions_per_topic', 20)));
    }

    public static function requiredQuestionCount(Topic $topic): int
    {
        return $topic->document !== null && ! config('xplora.documents.use_ai')
            ? max(1, (int) ($topic->document['questions_required'] ?? 1)) : self::questionLimit();
    }
}
