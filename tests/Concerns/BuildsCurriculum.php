<?php

namespace Tests\Concerns;

use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Assessment;
use App\Models\Evaluation;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\Section;
use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Support\Str;

trait BuildsCurriculum
{
    protected function completeTermFor(User $student, Term $term): void
    {
        foreach ($term->publishedTopics as $topic) {
            TopicProgress::updateOrCreate(['user_id' => $student->id, 'topic_id' => $topic->id], [
                'lesson_viewed_at' => now(), 'activity_completed_at' => now(), 'evaluation_completed_at' => now(), 'completed_at' => now(),
            ]);
        }
    }

    protected function unlockTermsFor(User $student): User
    {
        $section = Section::firstOrCreate(
            ['name' => $student->section ?: 'Test section '.$student->id],
            ['grade_level' => $student->grade_level ?: 'Grade 10'],
        );
        $student->update(['section' => $section->name]);
        $section->unlockedTerms()->syncWithoutDetaching(Term::pluck('id')->all());

        return $student;
    }

    protected function prepareQuizFor(User $student, Topic $topic): void
    {
        $student->topicProgress()->updateOrCreate(['topic_id' => $topic->id], [
            'lesson_viewed_at' => now(), 'activity_completed_at' => now(),
        ]);
    }

    protected function makeTerm(array $overrides = []): Term
    {
        static $order = 0;
        $order++;

        $name = $overrides['name'] ?? 'Term '.$order;

        return Term::create([
            ...$overrides,
            'name' => $name,
            'slug' => $overrides['slug'] ?? Str::slug($name),
            'order' => $overrides['order'] ?? $order,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);
    }

    protected function makeTopic(Term $term, array $overrides = []): Topic
    {
        static $order = 0;
        $order++;

        $title = $overrides['title'] ?? 'Topic '.$order;

        return $term->topics()->create([
            ...$overrides,
            'title' => $title,
            'slug' => $overrides['slug'] ?? Str::slug($title),
            'order' => $overrides['order'] ?? $order,
            'estimated_minutes' => $overrides['estimated_minutes'] ?? 10,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);
    }

    protected function makePublishedLesson(Topic $topic): Lesson
    {
        $lesson = $topic->lessons()->create([
            'title' => $topic->title.' lesson',
            'introduction' => 'Welcome to the lesson.',
            'status' => ContentStatus::Published->value,
            'order' => 0,
        ]);

        $lesson->sections()->create([
            'title' => 'Concept',
            'body' => 'A linear equation has power one.',
            'order' => 0,
        ]);

        return $lesson;
    }

    protected function makeEvaluation(Topic $topic, array $overrides = []): Evaluation
    {
        return $topic->evaluations()->create([
            ...$overrides,
            'title' => $overrides['title'] ?? $topic->title.' evaluation',
            'passing_score' => $overrides['passing_score'] ?? 60,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);
    }

    protected function attachQuestion(Evaluation $evaluation, Question $question, int $order = 0): void
    {
        $evaluation->evaluationQuestions()->firstOrCreate(
            ['question_id' => $question->id],
            ['order' => $order, 'points' => $question->points],
        );
    }

    protected function makeNumericQuestion(Topic $topic, string $answer, array $overrides = []): Question
    {
        $question = $topic->questions()->create([
            'type' => QuestionType::Numeric,
            'prompt' => $overrides['prompt'] ?? 'Solve 2x + 4 = 10.',
            'correct_answer' => $answer,
            'points' => $overrides['points'] ?? 1,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);

        return $question;
    }

    protected function makeChoiceQuestion(Topic $topic, array $choices, array $overrides = []): Question
    {
        $question = $topic->questions()->create([
            'type' => QuestionType::MultipleChoice,
            'prompt' => $overrides['prompt'] ?? 'Which value solves x - 5 = 9?',
            'points' => $overrides['points'] ?? 1,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);

        foreach ($choices as $index => $choice) {
            $question->choices()->create([
                'label' => $choice['label'],
                'value' => $choice['value'],
                'is_correct' => $choice['correct'] ?? false,
                'order' => $index,
            ]);
        }

        return $question;
    }

    protected function makeTrueFalseQuestion(Topic $topic, string $answer, array $overrides = []): Question
    {
        return $topic->questions()->create([
            'type' => QuestionType::TrueFalse,
            'prompt' => $overrides['prompt'] ?? '3x = 21, so x = 7.',
            'correct_answer' => $answer,
            'points' => $overrides['points'] ?? 1,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);
    }

    protected function makeActivity(Topic $topic, array $overrides = []): Activity
    {
        return $topic->activities()->create([
            'type' => 'number_match',
            'title' => $overrides['title'] ?? 'Number Match',
            'instructions' => 'Pick the value that solves each equation.',
            'configuration' => $overrides['configuration'] ?? [
                'passing_percentage' => 60,
                'rounds' => [
                    ['prompt' => 'x + 5 = 9', 'answer' => 4, 'options' => [3, 4, 5, 6]],
                    ['prompt' => '2x = 10', 'answer' => 5, 'options' => [4, 5, 6, 7]],
                    ['prompt' => 'x/2 = 3', 'answer' => 6, 'options' => [2, 3, 6, 9]],
                    ['prompt' => 'x - 1 = 4', 'answer' => 5, 'options' => [1, 4, 5, 8]],
                    ['prompt' => '3x = 15', 'answer' => 5, 'options' => [3, 5, 6, 7]],
                ],
            ],
            'points' => 5,
            'order' => 0,
            'status' => ContentStatus::Published->value,
        ]);
    }

    protected function makeAssessment(Term $term, array $questions, array $overrides = []): Assessment
    {
        $assessment = $term->assessments()->create([
            ...$overrides,
            'title' => $overrides['title'] ?? $term->name.' assessment',
            'passing_score' => $overrides['passing_score'] ?? 60,
            'status' => $overrides['status'] ?? ContentStatus::Published->value,
        ]);

        foreach ($questions as $index => $question) {
            $assessment->questions()->attach($question->id, [
                'topic_id' => $question->topic_id,
                'order' => $index,
                'points' => $question->points,
            ]);
        }

        return $assessment;
    }

    protected function makeStudent(array $overrides = []): User
    {
        static $count = 0;
        $count++;

        return User::create([
            'username' => $overrides['username'] ?? 'student'.$count,
            'password' => bcrypt('password'),
            'role' => Role::Student,
            'display_name' => $overrides['display_name'] ?? 'Student '.$count,
        ]);
    }
}
