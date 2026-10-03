<?php

namespace App\Http\Controllers;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Support\AnswerFormatter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResultController extends Controller
{
    /**
     * Review one evaluation attempt with per-question feedback.
     */
    public function evaluation(Request $request, EvaluationAttempt $attempt): Response
    {
        $this->authorize('viewEvaluationAttempt', $attempt);

        $attempt->load(['topic:id,title,slug,term_id', 'topic.term:id,name,slug', 'evaluation:id,title,passing_score,topic_id']);

        $answers = $attempt->answers()->with('question.choices')->get();

        return Inertia::render('Assessment/Result', [
            'kind' => 'evaluation',
            'result' => [
                'score' => $attempt->score,
                'max_score' => $attempt->max_score,
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'passing_score' => $attempt->evaluation?->passing_score ?? 0,
            ],
            'title' => $attempt->evaluation?->title ?: ($attempt->topic?->title ?: 'Evaluation'),
            'context' => $attempt->topic ? [
                'term_slug' => $attempt->topic->term?->slug,
                'topic_slug' => $attempt->topic->slug,
                'topic_title' => $attempt->topic->title,
            ] : null,
            'answers' => $answers->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'prompt' => $answer->question_prompt,
                'your_answer' => $answer->question
                    ? AnswerFormatter::answerDisplay($answer->question, $answer->answer)
                    : json_encode($answer->answer),
                'correct_answer' => $answer->question
                    ? AnswerFormatter::correctAnswerDisplay($answer->question)
                    : '',
                'is_correct' => $answer->is_correct,
                'points_earned' => $answer->points_earned,
                'explanation' => $answer->question?->explanation,
            ])->values(),
        ]);
    }

    /**
     * Review one assessment attempt with per-question feedback.
     */
    public function assessment(Request $request, AssessmentAttempt $attempt): Response
    {
        $this->authorize('viewAssessmentAttempt', $attempt);

        $attempt->load(['term:id,name,slug', 'assessment:id,title,passing_score,term_id']);

        $answers = $attempt->answers()->with(['question.choices', 'topic:id,title']);

        return Inertia::render('Assessment/Result', [
            'kind' => 'assessment',
            'result' => [
                'score' => $attempt->score,
                'max_score' => $attempt->max_score,
                'percentage' => $attempt->percentage,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at?->toISOString(),
                'passing_score' => $attempt->assessment?->passing_score ?? 0,
            ],
            'title' => $attempt->assessment?->title ?: (($attempt->term?->name ?: 'Term').' assessment'),
            'context' => [
                'term_slug' => $attempt->term?->slug,
            ],
            'answers' => $answers->get()->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'prompt' => $answer->question_prompt,
                'topic' => $answer->topic?->title,
                'your_answer' => $answer->question
                    ? AnswerFormatter::answerDisplay($answer->question, $answer->answer)
                    : json_encode($answer->answer),
                'correct_answer' => $answer->question
                    ? AnswerFormatter::correctAnswerDisplay($answer->question)
                    : '',
                'is_correct' => $answer->is_correct,
                'points_earned' => $answer->points_earned,
                'explanation' => $answer->question?->explanation,
            ])->values(),
        ]);
    }
}
