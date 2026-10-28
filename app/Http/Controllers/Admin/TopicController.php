<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\GenerateTopicModule;
use App\Actions\RecordAuditLog;
use App\Actions\StartContentGeneration;
use App\Actions\ValidateManualTopic;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateTopicRequest;
use App\Http\Requests\Admin\SaveTopicRequest;
use App\Http\Requests\Admin\UploadTopicDocumentRequest;
use App\Jobs\ImportTopicDocument;
use App\Models\Term;
use App\Models\Topic;
use App\Services\Documents\DocumentTextExtractor;
use App\Services\Documents\TopicDocumentUploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
            'document_formats' => DocumentTextExtractor::extensions(),
            'document_max_bytes' => config('xplora.documents.max_bytes'),
            'topics' => collect($topics->items())->map(fn (Topic $topic) => [
                'id' => $topic->id,
                'title' => $topic->title,
                'slug' => $topic->slug,
                'order' => $topic->order,
                'status' => $topic->status->value,
                'term' => $topic->term?->name,
                'term_id' => $topic->term_id,
                'document' => $topic->document ? collect($topic->document)->only(['name', 'status', 'error', 'generation_id'])->all() : null,
                'questions' => $topic->evaluations()->orderBy('id')->first()?->questions()->count() ?? $topic->questions()->count(),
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
    public function store(GenerateTopicRequest $request, RecordAuditLog $audit): RedirectResponse
    {
        if ($request->hasFile('document')) {
            return $this->importLegacyDocument($request, $audit);
        }

        $title = trim($request->validated('title'));
        $termId = (int) $request->validated('term_id');
        $topic = DB::transaction(function () use ($request, $title, $termId): Topic {
            $topic = Topic::create([
                'term_id' => $termId, 'title' => $title,
                'short_description' => trim($request->validated('short_description')),
                'slug' => $this->uniqueSlug(Str::slug($title), $termId),
                'estimated_minutes' => 1, 'order' => (int) Topic::where('term_id', $termId)->max('order') + 1,
                'status' => ContentStatus::Draft, 'authoring_mode' => $request->validated('authoring_mode', 'ai'),
            ]);

            return $topic;
        });
        $audit->handle($request->user(), 'topic.created', 'topic', $topic->id, ['title' => $topic->title]);
        if ($topic->isManuallyAuthored()) {
            $topic->evaluations()->create(['title' => mb_substr($topic->title.' evaluation', 0, 120), 'passing_score' => 60, 'status' => ContentStatus::Draft, 'generator' => 'manual']);

            return redirect()->route('admin.topics.edit', $topic)->with('success', 'Manual topic created. Add your lesson, quiz questions, and minigames, then publish when complete.');
        }
        $id = app(StartContentGeneration::class)->handle($request->user(), 'topic', $topic->id, ['auto_publish' => true]);

        return redirect()->route('admin.topics.edit', $topic)->with('generation_id', $id)->with('success', 'Your math topic is queued. AI will prepare related lessons, practice minigames, and an assessment, then publish the complete topic.');
    }

    private function importLegacyDocument(UploadTopicDocumentRequest $request, RecordAuditLog $audit): RedirectResponse
    {
        $file = $request->file('document');
        $title = mb_substr(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 0, 120) ?: 'Uploaded lesson';
        $termId = (int) $request->validated('term_id');
        $topic = DB::transaction(function () use ($request, $title, $termId): Topic {
            $topic = Topic::create([
                'term_id' => $termId, 'title' => $title,
                'slug' => $this->uniqueSlug(Str::slug($title), $termId),
                'estimated_minutes' => 1, 'order' => (int) Topic::where('term_id', $termId)->max('order') + 1,
                'status' => ContentStatus::Draft,
            ]);
            $this->queueDocument($request, $topic);

            return $topic;
        });
        $audit->handle($request->user(), 'topic.created', 'topic', $topic->id, ['title' => $topic->title]);

        return redirect()->route('admin.topics.edit', $topic)->with('success', 'The existing module import is being prepared.');
    }

    public function document(UploadTopicDocumentRequest $request, Topic $topic, RecordAuditLog $audit): RedirectResponse
    {
        $this->queueDocument($request, $topic);
        $audit->handle($request->user(), 'topic.document.uploaded', 'topic', $topic->id);

        return back()->with('success', 'Module uploaded. Its new lessons, assessments, and games will publish automatically when complete.');
    }

    private function queueDocument(UploadTopicDocumentRequest $request, Topic $topic): void
    {
        $file = $request->file('document');
        if ($request->filled('upload_id')) {
            $path = 'topic-documents/'.Str::uuid().'.'.$file->getClientOriginalExtension();
            $file->move(Storage::disk('local')->path('topic-documents'), basename($path));
            app(TopicDocumentUploads::class)->discard($request->user()->id, $request->input('upload_id'));
        } else {
            $path = $file->store('topic-documents', 'local');
        }
        if (! is_string($path)) {
            throw ValidationException::withMessages(['document' => 'The document could not be saved. Please retry the upload.']);
        }
        try {
            DB::transaction(function () use ($request, $topic, $file, $path): void {
                $locked = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
                if (isset($locked->document['source_topic_id']) && $locked->document['source_topic_id'] !== $locked->id) {
                    throw ValidationException::withMessages(['document' => 'Replace the document from its first category to update all of its topics together.']);
                }
                $generationId = $locked->document['generation_id'] ?? null;
                if (in_array($locked->document['status'] ?? null, ['queued', 'processing'], true)
                    || ($generationId && in_array(Cache::get('generation:'.$generationId)['status'] ?? null, ['queued', 'running'], true))) {
                    throw ValidationException::withMessages(['document' => 'Wait for the current document and content preparation to finish before uploading another document.']);
                }
                $categories = Topic::where('document->source_topic_id', $locked->id)->whereKeyNot($locked->id)->get();
                foreach ($categories as $category) {
                    $active = $category->document['generation_id'] ?? null;
                    if ($active && in_array(Cache::get('generation:'.$active)['status'] ?? null, ['queued', 'running'], true)) {
                        throw ValidationException::withMessages(['document' => 'Wait for all document categories to finish preparing before replacing the document.']);
                    }
                    $category->update(['status' => ContentStatus::Archived]);
                    $category->lesson?->update(['status' => ContentStatus::Archived]);
                    $category->evaluations()->update(['status' => ContentStatus::Archived]);
                    $category->activities()->update(['status' => ContentStatus::Archived]);
                }
                $locked->progress()->update([
                    'lesson_viewed_at' => null, 'evaluation_completed_at' => null,
                    'activity_completed_at' => null, 'completed_at' => null,
                ]);
                $locked->update(['status' => ContentStatus::Draft, 'document' => [
                    'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'extension' => strtolower($file->getClientOriginalExtension()), 'status' => 'queued', 'error' => null, 'auto_publish' => true,
                ]]);
                $locked->lesson?->update(['status' => ContentStatus::Draft]);
                $locked->evaluations()->update(['status' => ContentStatus::Draft]);
                $locked->activities()->update(['status' => ContentStatus::Draft]);
                ImportTopicDocument::dispatch($locked->id, $request->user()->id, $path)->afterCommit();
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    /**
     * Topic editor: fields, lesson, questions, evaluation membership.
     */
    public function edit(Request $request, Topic $topic): Response
    {
        $this->authorize('manage-content');

        $topic->load(['lesson.sections', 'lesson.videos', 'questions.choices', 'evaluations', 'activities']);

        $evaluation = $topic->evaluations()->orderBy('id')->first() ?? $topic->evaluations()->create([
            'title' => $topic->title.' evaluation', 'passing_score' => 60,
            'status' => $topic->status,
        ]);

        $attachedIds = $evaluation->evaluationQuestions()->pluck('question_id')->all();
        $editorQuestions = $evaluation->questions()->with('choices')->get()
            ->merge($topic->questions->whereNotIn('id', $attachedIds))->values();

        return Inertia::render('Admin/TopicEditor', [
            'document_formats' => DocumentTextExtractor::extensions(),
            'document_max_bytes' => config('xplora.documents.max_bytes'),
            'document_categories' => $topic->document === null ? [] : Topic::where('document->source_topic_id', $topic->document['source_topic_id'] ?? $topic->id)
                ->where('status', '!=', ContentStatus::Archived->value)->orderBy('order')->get(['id', 'title', 'status']),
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
                'authoring_mode' => $topic->authoring_mode ?? 'ai',
                'generation_id' => Cache::get('generation:active:'.$request->user()->id.':topic:'.$topic->id),
            ],
            'document' => $topic->document ? collect($topic->document)->only(['name', 'status', 'error', 'generation_id', 'auto_publish'])->all() : null,
            'terms' => Term::orderBy('order')->get(['id', 'name']),
            'research' => [
                'status' => $topic->activities->first()?->configuration['research_status'] ?? null,
                'sources' => $topic->activities->first()?->configuration['web_sources'] ?? [],
            ],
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
                'mini_games' => $activity->configuration['mini_games'] ?? ['flashcards' => [], 'matching_game' => []],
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
        if ($topic->document !== null) {
            throw ValidationException::withMessages(['title' => 'This topic uses a document lesson. Upload a replacement document to change its content.']);
        }
        if ($topic->isManuallyAuthored() && $request->validated('status') !== $topic->status->value) {
            throw ValidationException::withMessages(['status' => 'Use Publish or Unpublish to change a manual topic status.']);
        }
        if ($topic->isManuallyAuthored() && $request->validated('status') === 'published') {
            app(ValidateManualTopic::class)->handle($topic);
        }
        $topic->fill($request->validated());

        if (! $topic->isManuallyAuthored() && $request->boolean('background') && $topic->status !== ContentStatus::Archived
            && $topic->isDirty(['title', 'short_description', 'learning_objective'])) {
            $topic->status = ContentStatus::Draft;
        }

        if ($topic->isDirty('title')) {
            $topic->slug = $this->uniqueSlug($request->slug(), $topic->term_id, $topic->id);
        }

        $topic->save();

        if ($topic->isManuallyAuthored()) {
            $audit->handle($request->user(), 'topic.updated', 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Manual topic details saved.');
        }
        if ($request->boolean('background')) {
            $id = app(StartContentGeneration::class)->handle($request->user(), 'topic', $topic->id, ['auto_publish' => $topic->status === ContentStatus::Draft]);
            $audit->handle($request->user(), 'topic.updated', 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Topic saved. Its math lessons, minigames, and assessment are being prepared.')->with('generation_id', $id);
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

        if ($validated['status'] === 'published' && ! $topic->isManuallyAuthored() && $topic->document === null && GenerateTopicModule::enabled()) {
            $hash = GenerateTopicEvaluation::sourceHash($topic);
            $quiz = $topic->evaluations()->where('source_hash', $hash)->first();
            $game = $topic->activities()->where('configuration->source_hash', $hash)->first();
            if ($topic->lesson === null || ! $topic->lesson->sections()->exists()
                || $quiz === null || $quiz->questions()->count() < GenerateTopicEvaluation::questionLimit()
                || $game === null || $game->rounds() === []) {
                throw ValidationException::withMessages(['status' => 'Generate the complete math lessons, assessment, and minigames before publishing.']);
            }
        }

        if ($validated['status'] === 'published' && $topic->document !== null && ($topic->document['status'] ?? null) !== 'ready') {
            throw ValidationException::withMessages(['status' => 'Wait for the document lesson to finish processing before publishing.']);
        }

        if ($validated['status'] === 'published' && $topic->document !== null) {
            $hash = GenerateTopicEvaluation::sourceHash($topic);
            $quiz = $topic->evaluations()->where('source_hash', $hash)->first();
            $game = $topic->activities()->where('configuration->source_hash', $hash)->first();
            if ($quiz === null || $quiz->questions()->count() < GenerateTopicEvaluation::requiredQuestionCount($topic)
                || $game === null || $game->rounds() === []) {
                throw ValidationException::withMessages(['status' => 'Prepare the complete document-based assessment and minigame before publishing this category.']);
            }
        }

        if ($topic->isManuallyAuthored()) {
            DB::transaction(function () use ($topic, $validated): void {
                $current = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
                if ($validated['status'] === 'published') {
                    app(ValidateManualTopic::class)->handle($current);
                }
                $current->update(['status' => $validated['status']]);
                $current->lesson?->update(['status' => $validated['status']]);
                $current->lesson?->videos()->update(['status' => $validated['status']]);
                $current->evaluations()->where('generator', 'manual')->update(['status' => $validated['status']]);
                $current->questions()->update(['status' => $validated['status']]);
                $current->activities()->update(['status' => $validated['status']]);
            });
            $audit->handle($request->user(), 'topic.'.$validated['status'], 'topic', $topic->id, ['title' => $topic->title]);

            return back()->with('success', 'Manual topic is now '.$validated['status'].'.');
        }

        $topic->update(['status' => $validated['status']]);
        $topic->lesson?->update(['status' => $validated['status']]);
        // The lesson's video is shown to students only when published, so it
        // must follow the topic's status — otherwise publishing hides the clip.
        $topic->lesson?->videos()->update(['status' => $validated['status']]);
        $evaluations = $topic->evaluations()->whereIn('generator', ['ai', 'source']);
        if ($topic->document !== null && $validated['status'] === 'published') {
            $evaluations->where('source_hash', GenerateTopicEvaluation::sourceHash($topic));
        }
        $evaluations->update(['status' => $validated['status']]);
        $activities = $topic->activities();
        if ($topic->document !== null && $validated['status'] === 'published') {
            $activities->where('configuration->source_hash', GenerateTopicEvaluation::sourceHash($topic));
        }
        $activities->update(['status' => $validated['status']]);
        if ($topic->document === null && ! $topic->isManuallyAuthored()) {
            $generateEvaluation->handle($topic);
            $generateAssessment->handle($topic->term);
        }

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
