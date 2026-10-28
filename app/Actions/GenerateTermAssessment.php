<?php

namespace App\Actions;

use App\Enums\ContentStatus;
use App\Models\Assessment;
use App\Models\Term;
use App\Models\Topic;
use App\Services\Ai\TopicQuestionGenerator;
use App\Services\Ai\VerifiedCurriculumExamQuestions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GenerateTermAssessment
{
    public function __construct(private readonly TopicQuestionGenerator $questions) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Term $term, ?Assessment $assessment = null, array $attributes = [], bool $force = false): ?Assessment
    {
        if ($assessment !== null && $assessment->term_id !== $term->id) {
            return null;
        }
        $assessment ??= $term->assessments()->where('status', '!=', ContentStatus::Archived->value)->orderBy('id')->first();
        $hash = self::sourceHash($term);
        if (! $force && $assessment?->source_hash === $hash) {
            $assessment->update(['status' => ContentStatus::Published, ...$attributes]);

            return $assessment;
        }
        $topics = $term->publishedTopics()->with('lesson.sections')->orderBy('order')->orderBy('id')->get();
        if ($topics->isEmpty()) {
            return null;
        }

        $prepared = [];
        $verifiedCurriculum = true;
        $limit = self::questionLimit();
        $deadline = microtime(true) + 480;
        foreach ($topics as $topic) {
            $key = 'assessment:prepared:'.$term->id.':'.$hash.':'.$topic->id;
            $generated = app(VerifiedCurriculumExamQuestions::class)->generate($topic, $limit);
            if ($generated === []) {
                $verifiedCurriculum = false;
                $generated = $force ? null : Cache::get($key);
            }
            if (! is_array($generated) || $generated === []) {
                $generated = $this->questions->generate($topic, $limit, finalExam: true, deadline: $deadline);
                if ($generated !== []) {
                    Cache::put($key, $generated, now()->addHour());
                }
            }
            if ($generated !== []) {
                foreach ($generated as $question) {
                    $prepared[] = ['topic_id' => $topic->id, 'generated' => $question];
                }

                continue;
            }

            return null;
        }

        return DB::transaction(function () use ($term, $assessment, $attributes, $hash, $prepared, $force, $verifiedCurriculum) {
            Term::whereKey($term->id)->lockForUpdate()->firstOrFail();
            if (self::sourceHash($term) !== $hash) {
                return null;
            }
            $assessment ??= $term->assessments()->where('status', '!=', ContentStatus::Archived->value)->orderBy('id')->first();
            if (! $force && $assessment?->fresh()?->source_hash === $hash) {
                $assessment->update(['status' => ContentStatus::Published, ...$attributes]);

                return $assessment->fresh();
            }
            $assessment ??= $term->assessments()->create([
                'title' => $term->name.' final exam',
                'instructions' => ! config('xplora.documents.use_ai') && ! $term->publishedTopics()->whereNull('document')->exists()
                    ? 'Answer all questions based on the uploaded modules across this term.'
                    : 'Apply what you learned across the term. These questions require deeper reasoning and multiple steps.',
                'passing_score' => 60,
                'status' => ContentStatus::Published,
                ...$attributes,
            ]);
            if (! $assessment->exists) {
                $assessment->save();
            }
            $links = [];
            foreach ($prepared as $order => $item) {
                $question = $this->questions->store($item['topic_id'], $item['generated']);
                $links[$question->id] = ['topic_id' => $item['topic_id'], 'order' => $order, 'points' => $question->points];
            }
            $assessment->questions()->sync($links);
            $assessment->fill(['status' => ContentStatus::Published, ...$attributes]);
            $assessment->source_hash = $hash;
            $assessment->generator = $verifiedCurriculum ? 'verified_curriculum' : ($term->publishedTopics()->whereNull('document')->exists() || config('xplora.documents.use_ai')
                || $term->publishedTopics()->where('document->pipeline_version', 'v1')->exists() ? 'ai' : 'source');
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

        return hash('sha256', json_encode([$content, self::questionLimit(), (bool) config('xplora.documents.use_ai'), 'final-exam-v3-solving', VerifiedCurriculumExamQuestions::VERSION], JSON_THROW_ON_ERROR));
    }

    public static function questionLimit(): int
    {
        return GenerateTopicEvaluation::questionLimit() * 2;
    }
}
