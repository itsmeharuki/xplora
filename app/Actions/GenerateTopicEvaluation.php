<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Evaluation;
use App\Models\Topic;
use App\Services\Ai\TopicQuestionGenerator;
use Illuminate\Support\Facades\DB;

class GenerateTopicEvaluation
{
    public function __construct(private readonly TopicQuestionGenerator $questions) {}

    public function failureMessage(): ?string
    {
        return $this->questions->failureMessage();
    }

    public function handle(Topic $topic, bool $force = false): ?Evaluation
    {
        if ($topic->status === ContentStatus::Archived) {
            return null;
        }
        $evaluation = $topic->evaluations()->orderBy('id')->first();
        $hash = self::sourceHash($topic);
        if (! $force && $evaluation?->source_hash === $hash) {
            return $evaluation;
        }
        $limit = self::questionLimit();
        $generated = $this->questions->generate($topic, $limit, includeDraftLesson: ! $topic->isPublished());
        if ($generated === []) {
            return null;
        }

        return DB::transaction(function () use ($topic, $generated, $hash, $force): ?Evaluation {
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
            foreach ($currentTopic->document === null ? $evaluation->questions()->where('assessment_only', false)->get() : [] as $question) {
                $links[$question->id] = ['order' => count($links), 'points' => $question->points];
            }
            foreach ($generated as $data) {
                $question = $this->questions->store($currentTopic->id, $data);
                $links[$question->id] = ['order' => count($links), 'points' => 1];
            }
            $evaluation->questions()->sync($links);
            $evaluation->update(['source_hash' => $hash, 'generator' => 'ai', 'status' => $currentTopic->status]);

            return $evaluation;
        });
    }

    public static function sourceHash(Topic $topic): string
    {
        return hash('sha256', json_encode([
            TopicQuestionGenerator::content($topic, includeDraftLesson: ! $topic->isPublished()), self::questionLimit(),
        ], JSON_THROW_ON_ERROR));
    }

    public static function questionLimit(): int
    {
        return max(1, min(100, (int) config('xplora.evaluation.questions_per_topic')));
    }
}
