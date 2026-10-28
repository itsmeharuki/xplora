<?php

namespace App\Http\Controllers;

use App\Actions\GenerateTopicEvaluation;
use App\Actions\SubmitEvaluation;
use App\Http\Requests\SubmitEvaluationRequest;
use App\Models\Term;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EvaluationController extends Controller
{
    public function generate(Request $request, Term $term, Topic $topic, GenerateTopicEvaluation $generate): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);
        abort_unless($request->user()->canTakeQuizzes(), 403);
        abort_if($topic->quizLockReason($request->user()) !== null, 403, $topic->quizLockReason($request->user()));
        $evaluation = $generate->handle($topic);

        return $evaluation
            ? redirect()->route('evaluations.show', ['term' => $term->slug, 'topic' => $topic->slug])
            : back()->with('error', 'Quiz generation is unavailable. Please retry in a moment.');
    }

    /**
     * Show the evaluation. Correct answers are never included here.
     */
    public function show(Request $request, Term $term, Topic $topic): Response
    {
        abort_unless($topic->term_id === $term->id, 404);

        $evaluation = $topic->publishedEvaluation();

        abort_unless($evaluation !== null, 404);
        $this->authorize('attempt', $evaluation);

        $user = $request->user();

        $questions = $evaluation->evaluationQuestions()
            ->with('question.choices')
            ->get()
            ->filter(fn ($item) => $item->question?->status->isPublished())
            ->map(fn ($item) => $this->questionProps($item->question, (int) ($item->points ?: $item->question->points)))
            ->values();

        $previousAttempts = $evaluation->attempts()
            ->where('user_id', $user->id)
            ->count();

        $best = $evaluation->attempts()
            ->where('user_id', $user->id)
            ->max('percentage');

        return Inertia::render('Learning/Evaluation', [
            'term' => ['name' => $term->name, 'slug' => $term->slug],
            'topic' => ['title' => $topic->title, 'slug' => $topic->slug],
            'evaluation' => [
                'id' => $evaluation->id,
                'title' => $evaluation->title,
                'instructions' => $evaluation->instructions,
                'passing_score' => $evaluation->passing_score,
                'attempts' => $previousAttempts,
                'best_score' => $best,
            ],
            'questions' => $questions,
        ]);
    }

    /**
     * Grade the submission on the server and store the attempt.
     */
    public function submit(Request $request, Term $term, Topic $topic, SubmitEvaluationRequest $action): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);

        $evaluation = $topic->publishedEvaluation();

        abort_unless($evaluation !== null, 404);

        $result = app(SubmitEvaluation::class)->handle(
            $request->user(),
            $evaluation,
            $action->validated('answers'),
            $action->validated('client_token'),
        );

        return redirect()
            ->route('results.evaluation', $result->attempt)
            ->with('success', $result->attempt->passed
                ? 'Nice work — you passed!'
                : 'Attempt saved. Review the feedback and try again.');
    }

    /**
     * @return array<string, mixed>
     */
    private function questionProps($question, int $points): array
    {
        return [
            'id' => $question->id,
            'type' => $question->type->value,
            'prompt' => $question->prompt,
            'points' => $points,
            'choices' => $question->type->usesChoices()
                ? $question->choices->map(fn ($choice) => [
                    'id' => $choice->id,
                    'label' => $choice->label,
                    'value' => $choice->value,
                ])->values()
                : [],
        ];
    }
}
