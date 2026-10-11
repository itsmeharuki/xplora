<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Assessment;
use App\Models\Term;
use App\Models\Topic;
use App\Services\Ai\TopicQuestionGenerator;
use Illuminate\Support\Facades\DB;

class GenerateTermAssessment
{
    public function __construct(private readonly TopicQuestionGenerator $questions) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Term $term, ?Assessment $assessment = null, array $attributes = [], bool $force = false): ?Assessment
    {
        $assessment ??= $term->assessments()->where('status', '!=', ContentStatus::Archived->value)->orderBy('id')->first();
        $hash = self::sourceHash($term);
        if (! $force && $assessment?->source_hash === $hash) {
            return $assessment;
        }
        $topics = $term->publishedTopics()->with('lesson.sections')->orderBy('order')->orderBy('id')->get();
        if ($topics->isEmpty()) {
            return null;
        }

        $prepared = [];
        $usedAi = false;
        $limit = max(1, min(40, (int) config('xplora.assessment.questions_per_topic')));
        foreach ($topics as $topic) {
            $evaluation = $topic->evaluations()->where('generator', 'ai')->orderBy('id')->first();
            if (! $force && $evaluation?->source_hash === GenerateTopicEvaluation::sourceHash($topic)) {
                $existingQuestions = $evaluation->questions()->published()->where('assessment_only', true)->reorder()->inRandomOrder()->limit($limit)->get();
                if ($existingQuestions->count() === $limit) {
                    $usedAi = true;
                    foreach ($existingQuestions as $question) {
                        $prepared[] = ['topic_id' => $topic->id, 'existing' => $question];
                    }

                    continue;
                }
            }
            $generated = $this->questions->generate($topic, $limit);
            if ($generated !== []) {
                $usedAi = true;
                foreach ($generated as $question) {
                    $prepared[] = ['topic_id' => $topic->id, 'generated' => $question];
                }

                continue;
            }
            $questions = $topic->questions()->published()->inRandomOrder()->limit($limit)->get();
            if ($questions->isEmpty()) {
                return null;
            }
            foreach ($questions as $question) {
                $prepared[] = ['topic_id' => $topic->id, 'existing' => $question];
            }
        }

        return DB::transaction(function () use ($term, $assessment, $attributes, $hash, $prepared, $usedAi, $force) {
            Term::whereKey($term->id)->lockForUpdate()->firstOrFail();
            if (self::sourceHash($term) !== $hash) {
                return null;
            }
            $assessment ??= $term->assessments()->where('status', '!=', ContentStatus::Archived->value)->orderBy('id')->first();
            if (! $force && $assessment?->fresh()?->source_hash === $hash) {
                return $assessment->fresh();
            }
            $assessment ??= $term->assessments()->create([
                'title' => $term->name.' assessment',
                'instructions' => 'Answer every question based on the lessons you completed.',
                'passing_score' => 60,
                'status' => ContentStatus::Published,
                ...$attributes,
            ]);
            if (! $assessment->exists) {
                $assessment->save();
            }
            $links = [];
            foreach ($prepared as $order => $item) {
                $question = $item['existing'] ?? null;
                if ($question === null) {
                    $question = $this->questions->store($item['topic_id'], $item['generated']);
                }
                $links[$question->id] = ['topic_id' => $item['topic_id'], 'order' => $order, 'points' => $question->points];
            }
            $assessment->questions()->sync($links);
            $assessment->fill($attributes);
            $assessment->source_hash = $hash;
            $assessment->generator = $usedAi ? 'ai' : 'question_bank';
            $assessment->save();

            return $assessment;
        });
    }

    public static function sourceHash(Term $term): string
    {
        $topics = $term->publishedTopics()->with('lesson.sections')->orderBy('order')->orderBy('id')->get();
        $content = $topics->map(fn (Topic $topic) => [
            'id' => $topic->id, 'title' => $topic->title, 'objective' => $topic->learning_objective,
            'description' => $topic->short_description,
            'lesson' => $topic->lesson?->status === ContentStatus::Published ? [
                'title' => $topic->lesson->title, 'introduction' => $topic->lesson->introduction,
                'sections' => $topic->lesson->sections->map(fn ($section) => [$section->title, $section->body])->all(),
            ] : null,
        ])->all();

        return hash('sha256', json_encode([$content, config('xplora.assessment.questions_per_topic')], JSON_THROW_ON_ERROR));
    }
}
