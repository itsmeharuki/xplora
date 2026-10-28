<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveQuestionRequest;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionController extends Controller
{
    /**
     * Create a question for a topic and optionally attach it to the
     * topic's evaluation.
     */
    public function store(SaveQuestionRequest $request, Topic $topic, RecordAuditLog $audit): RedirectResponse
    {
        $this->assertChoicesValid($request);

        DB::transaction(function () use ($request, $topic) {
            $current = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
            if ($current->isManuallyAuthored() && $current->questions()->count() >= 20) {
                throw ValidationException::withMessages(['prompt' => 'A manual quiz can contain at most 20 questions.']);
            }
            $validated = $request->validated();
            if ($current->isManuallyAuthored()) {
                $validated['status'] = $current->status;
            }
            $choices = $validated['choices'] ?? [];
            unset($validated['choices'], $validated['in_evaluation']);

            $question = $topic->questions()->create($validated);

            foreach ($choices as $index => $choice) {
                $question->choices()->create([
                    'label' => $choice['label'],
                    'value' => $choice['value'] ?? $choice['label'],
                    'is_correct' => (bool) ($choice['is_correct'] ?? false),
                    'order' => $index,
                ]);
            }

            if ($request->boolean('in_evaluation')) {
                $this->attachToEvaluation($topic, $question);
            }
        });

        $audit->handle($request->user(), 'question.created', 'topic', $topic->id, [
            'prompt' => mb_substr($request->validated('prompt'), 0, 60),
        ]);

        return back()->with('success', 'Question added.');
    }

    /**
     * Update a question.
     */
    public function update(SaveQuestionRequest $request, Question $question, RecordAuditLog $audit): RedirectResponse
    {
        $this->assertChoicesValid($request);

        DB::transaction(function () use ($request, $question) {
            $current = Topic::whereKey($question->topic_id)->lockForUpdate()->firstOrFail();
            $validated = $request->validated();
            if ($current->isManuallyAuthored()) {
                $validated['status'] = $current->status;
            }
            $choices = $current->isManuallyAuthored() && $validated['type'] !== 'multiple_choice' ? [] : ($validated['choices'] ?? null);
            $inEvaluation = $validated['in_evaluation'] ?? null;
            unset($validated['choices'], $validated['in_evaluation']);

            $question->update($validated);

            if ($choices !== null) {
                $question->choices()->delete();

                foreach ($choices as $index => $choice) {
                    $question->choices()->create([
                        'label' => $choice['label'],
                        'value' => $choice['value'] ?? $choice['label'],
                        'is_correct' => (bool) ($choice['is_correct'] ?? false),
                        'order' => $index,
                    ]);
                }
            }

            if ($inEvaluation !== null) {
                $evaluation = $question->topic->evaluations()->first();

                if ($evaluation !== null) {
                    $inEvaluation
                        ? $this->attachToEvaluation($question->topic, $question, $evaluation)
                        : $evaluation->evaluationQuestions()->where('question_id', $question->id)->delete();
                }
            }
        });

        $audit->handle($request->user(), 'question.updated', 'question', $question->id, []);

        return back()->with('success', 'Question updated.');
    }

    /**
     * Remove a question (historical attempts keep their snapshots).
     */
    public function destroy(Request $request, Question $question, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-content');

        DB::transaction(function () use ($question): void {
            $topic = Topic::whereKey($question->topic_id)->lockForUpdate()->firstOrFail();
            if ($topic->isManuallyAuthored() && $topic->isPublished() && $topic->evaluations()->first()?->questions()->count() <= 10) {
                throw ValidationException::withMessages(['question' => 'Unpublish this topic before reducing its quiz below 10 questions.']);
            }
            $question->delete();
        });

        $audit->handle($request->user(), 'question.deleted', 'question', $question->id, [
            'prompt' => mb_substr($question->prompt, 0, 60),
        ]);

        return back()->with('success', 'Question deleted.');
    }

    private function assertChoicesValid(SaveQuestionRequest $request): void
    {
        if ($request->validated('type') === 'multiple_choice' && ! $request->hasCorrectChoice()) {
            throw ValidationException::withMessages([
                'choices' => 'Mark exactly one correct choice.',
            ]);
        }
    }

    private function attachToEvaluation(Topic $topic, Question $question, $evaluation = null): void
    {
        $evaluation ??= $topic->evaluations()->first();

        if ($evaluation === null && $topic->isManuallyAuthored()) {
            $evaluation = $topic->evaluations()->create(['title' => mb_substr($topic->title.' evaluation', 0, 120), 'passing_score' => 60, 'status' => $topic->status, 'generator' => 'manual']);
        }
        if ($evaluation === null) {
            return;
        }

        $nextOrder = (int) $evaluation->evaluationQuestions()->max('order') + 1;

        $link = $evaluation->evaluationQuestions()->firstOrCreate(
            ['question_id' => $question->id],
            ['order' => $nextOrder, 'points' => $question->points],
        );
        if ($topic->isManuallyAuthored()) {
            $link->update(['points' => $question->points]);
        }
    }
}
