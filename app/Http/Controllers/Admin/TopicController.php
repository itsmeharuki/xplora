<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\RecordAuditLog;
use App\Actions\StartContentGeneration;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTopicRequest;
use App\Models\Term;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TopicController extends Controller
{
    /**
     * All topics, filterable by term.
     */
    public function index(Request $request): Response
    {
        $this->authorize('manage-content');

        $search = trim((string) $request->query('search', ''));

        $topics = Topic::with('term:id,name,order')
            ->when($request->query('term'), fn ($query, $termId) => $query->where('term_id', $termId))
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('slug', 'like', '%'.$search.'%')
                ->orWhere('short_description', 'like', '%'.$search.'%')))
            ->orderBy('term_id')
            ->orderBy('order')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Topics', [
            'topics' => collect($topics->items())->map(fn (Topic $topic) => [
                'id' => $topic->id,
                'title' => $topic->title,
                'slug' => $topic->slug,
                'order' => $topic->order,
                'status' => $topic->status->value,
                'term' => $topic->term?->name,
                'term_id' => $topic->term_id,
                'questions' => $topic->questions()->count(),
            ]),
            'terms' => Term::orderBy('order')->get(['id', 'name']),
            'filters' => [
                'term' => $request->query('term') ? (int) $request->query('term') : null,
                'search' => $search,
            ],
            'pagination' => [
                'current_page' => $topics->currentPage(),
                'last_page' => $topics->lastPage(),
                'total' => $topics->total(),
            ],
        ]);
    }

    /**
     * Create a topic.
     */
    public function store(SaveTopicRequest $request, RecordAuditLog $audit, GenerateTopicEvaluation $generateEvaluation, GenerateTermAssessment $generateAssessment): RedirectResponse
    {
        $topic = Topic::create([
            ...$request->validated(),
            'slug' => $this->uniqueSlug($request->slug(), (int) $request->validated('term_id')),
        ]);

        if ($request->boolean('background')) {
            $id = app(StartContentGeneration::class)->handle($request->user(), 'topic', $topic->id, ['prepare_exam' => true]);
            $audit->handle($request->user(), 'topic.created', 'topic', $topic->id, ['title' => $topic->title]);

            return redirect()->route('admin.topics.edit', $topic)->with('success', 'Topic created. Its quiz is being prepared.')->with('generation_id', $id);
        }
        $evaluation = $generateEvaluation->handle($topic);
        $generateAssessment->handle($topic->term);

        $audit->handle($request->user(), 'topic.created', 'topic', $topic->id, ['title' => $topic->title]);

        return redirect()
            ->route('admin.topics.edit', $topic)
            ->with('success', $evaluation !== null
                ? 'Topic created with an automatic '.$evaluation->questions()->count().' question evaluation.'
                : 'Topic created. Automatic evaluation generation will retry when you save the topic or lesson.');
    }

    /**
     * Topic editor: fields, lesson, questions, evaluation membership.
     */
    public function edit(Topic $topic): Response
    {
        $this->authorize('manage-content');

        $topic->load(['lesson.sections', 'lesson.videos', 'questions.choices', 'evaluations', 'activities']);

        $evaluation = $topic->evaluations()->orderBy('id')->first() ?? $topic->evaluations()->create([
            'title' => $topic->title.' evaluation', 'passing_score' => 60,
            'status' => ContentStatus::Published->value,
        ]);

        $attachedIds = $evaluation->evaluationQuestions()->pluck('question_id')->all();
        $editorQuestions = $topic->questions->merge($evaluation->questions()->with('choices')->get())->unique('id')->values();

        return Inertia::render('Admin/TopicEditor', [
            'topic' => [
                'id' => $topic->id,
                'title' => $topic->title,
                'slug' => $topic->slug,
                'short_description' => $topic->short_description,
                'learning_objective' => $topic->learning_objective,
                'estimated_minutes' => $topic->estimated_minutes,
                'order' => $topic->order,
                'status' => $topic->status->value,
                'term_id' => $topic->term_id,
            ],
            'terms' => Term::orderBy('order')->get(['id', 'name']),
            'lesson' => $topic->lesson ? [
                'id' => $topic->lesson->id,
                'title' => $topic->lesson->title,
                'introduction' => $topic->lesson->introduction,
                'status' => $topic->lesson->status->value,
                'sections' => $topic->lesson->sections->map(fn ($section) => [
                    'id' => $section->id,
                    'title' => $section->title,
                    'body' => $section->body,
                ])->values(),
                'video' => ($video = $topic->lesson->videos->first()) ? [
                    'title' => $video->title,
                    'url' => $video->url,
                    'duration_seconds' => $video->duration_seconds,
                    'status' => $video->status->value,
                    'source' => $video->source,
                    'external_id' => $video->external_id,
                    'thumbnail_url' => $video->thumbnail_url,
                    'author' => $video->author,
                ] : null,
            ] : null,
            'activity' => ($activity = $topic->activities->first()) ? [
                'id' => $activity->id,
                'title' => $activity->title,
                'type' => $activity->type->value,
                'generator' => $activity->configuration['generator'] ?? null,
                'generated_at' => $activity->configuration['generated_at'] ?? null,
                'rounds' => collect($activity->rounds())->map(fn ($round) => [
                    'type' => $round['type'],
                    'prompt' => $round['prompt'],
                    'options' => $round['options'],
                    'answer' => $round['answer'],
                ])->values(),
            ] : null,
            'questions' => $editorQuestions->map(fn ($question) => [
                'id' => $question->id,
                'type' => $question->type->value,
                'prompt' => $question->prompt,
                'explanation' => $question->explanation,
                'points' => $question->points,
                'status' => $question->status->value,
                'correct_answer' => $question->correct_answer,
                'in_evaluation' => in_array($question->id, $attachedIds, true),
                'choices' => $question->choices->map(fn ($choice) => [
                    'id' => $choice->id,
                    'label' => $choice->label,
                    'value' => $choice->value,
                    'is_correct' => $choice->is_correct,
                ])->values(),
            ])->values(),
            'evaluation' => [
                'id' => $evaluation->id,
                'title' => $evaluation->title,
                'passing_score' => $evaluation->passing_score,
                'status' => $evaluation->status->value,
                'questions_count' => $evaluation->questions()->count(),
                'generator' => $evaluation->generator,
                'is_current' => $evaluation->source_hash === null || $evaluation->source_hash === GenerateTopicEvaluation::sourceHash($topic),
            ],
        ]);
    }

    /**
     * Update a topic.
     */
    public function update(SaveTopicRequest $request, Topic $topic, RecordAuditLog $audit, GenerateTopicEvaluation $generateEvaluation, GenerateTermAssessment $generateAssessment): RedirectResponse
    {
        $topic->fill($request->validated());

        if ($topic->isDirty('title')) {
            $topic->slug = $this->uniqueSlug($request->slug(), $topic->term_id, $topic->id);
        }

        $topic->save();

        if ($request->boolean('background')) {
            $id = app(StartContentGeneration::class)->handle($request->user(), 'topic', $topic->id, ['prepare_exam' => true]);
            $audit->handle($request->user(), 'topic.updated', 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Topic saved. Its quiz is being prepared in the background.')->with('generation_id', $id);
        }
        $evaluation = $generateEvaluation->handle($topic);
        $generateAssessment->handle($topic->term);

        $audit->handle($request->user(), 'topic.updated', 'topic', $topic->id, ['title' => $topic->title]);

        return back()->with('success', $evaluation !== null
            ? 'Topic updated. Its automatic evaluation is ready with '.$evaluation->questions()->count().' questions.'
            : 'Topic updated. Automatic evaluation generation could not finish; save again to retry.');
    }

    /**
     * Publish or unpublish a topic (and its lesson).
     */
    public function status(Request $request, Topic $topic, RecordAuditLog $audit, GenerateTopicEvaluation $generateEvaluation, GenerateTermAssessment $generateAssessment): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $topic->update(['status' => $validated['status']]);
        $topic->lesson?->update(['status' => $validated['status']]);
        // The lesson's video is shown to students only when published, so it
        // must follow the topic's status — otherwise publishing hides the clip.
        $topic->lesson?->videos()->update(['status' => $validated['status']]);
        $topic->evaluations()->where('generator', 'ai')->update(['status' => $validated['status']]);
        $generateEvaluation->handle($topic);
        $generateAssessment->handle($topic->term);

        $audit->handle(
            $request->user(),
            'topic.'.$validated['status'],
            'topic',
            $topic->id,
            ['title' => $topic->title],
        );

        return back()->with('success', 'Topic is now '.$validated['status'].'.');
    }

    private function uniqueSlug(string $slug, int $termId, ?int $ignoreId = null): string
    {
        $base = $slug ?: 'topic';
        $candidate = $base;
        $suffix = 2;

        while (Topic::where('term_id', $termId)
            ->where('slug', $candidate)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
