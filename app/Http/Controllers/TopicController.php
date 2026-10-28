<?php

namespace App\Http\Controllers;

use App\Actions\CalculateTermGrade;
use App\Actions\GenerateTermAssessment;
use App\Actions\GenerateTopicEvaluation;
use App\Actions\RecordTopicProgress;
use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicNote;
use App\Models\TopicProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TopicController extends Controller
{
    /**
     * Topic list for one term.
     */
    public function index(Request $request, Term $term): Response
    {
        $this->authorize('view', $term);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));

        // Every published topic of the term feeds the header progress summary;
        // the list below is what gets searched and paginated.
        $publishedIds = $term->publishedTopics()->pluck('id');

        $progress = TopicProgress::where('user_id', $user->id)
            ->whereIn('topic_id', $publishedIds)
            ->get()
            ->keyBy('topic_id');

        $completedAll = $progress->filter(fn (TopicProgress $row) => $row->isCompleted())->count();
        $totalAll = $publishedIds->count();

        $topics = $term->publishedTopics()
            ->with([
                'evaluations' => fn ($query) => $query->published(),
                'activities' => fn ($query) => $query->published(),
            ])
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('short_description', 'like', '%'.$search.'%')))
            ->orderBy('order')
            ->paginate(10)
            ->withQueryString();

        $assessment = $term->publishedAssessment();
        $lastAssessmentAttempt = $assessment
            ? $assessment->attempts()->where('user_id', $user->id)->latest('submitted_at')->first()
            : null;

        return Inertia::render('Learning/Topics', [
            'term' => [
                'id' => $term->id,
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
            ],
            'topics' => $topics->getCollection()->map(fn (Topic $topic) => [
                'id' => $topic->id,
                'title' => $topic->title,
                'slug' => $topic->slug,
                'short_description' => $topic->short_description,
                'estimated_minutes' => $topic->estimated_minutes,
                'position' => $topic->order,
                'started' => $progress->get($topic->id)?->started_at !== null,
                'completed' => $progress->get($topic->id)?->isCompleted() ?? false,
                'best_score' => $progress->get($topic->id)?->best_score ?? 0,
                'passing_score' => $topic->publishedEvaluation()?->passing_score,
                'has_evaluation' => $topic->publishedEvaluation() !== null,
                'has_activity' => $topic->publishedActivity() !== null,
            ])->values(),
            'summary' => [
                'completed' => $completedAll,
                'total' => $totalAll,
                'percentage' => $totalAll > 0 ? (int) round(($completedAll / $totalAll) * 100) : 0,
            ],
            'section_completion' => $term->sectionCompletion($user),
            'term_grade' => collect(app(CalculateTermGrade::class)->handle(collect([$user]))->get($user->id))->firstWhere('term_id', $term->id),
            'exam_needs_generation' => $assessment?->source_hash !== GenerateTermAssessment::sourceHash($term),
            'filters' => ['search' => $search],
            'pagination' => [
                'current_page' => $topics->currentPage(),
                'last_page' => $topics->lastPage(),
                'total' => $topics->total(),
            ],
            'assessment' => $assessment ? [
                'id' => $assessment->id,
                'lock_reason' => $assessment->lockReason($user),
                'title' => $assessment->title,
                'question_count' => $assessment->questions()->count(),
                'last_result' => $lastAssessmentAttempt ? [
                    'percentage' => $lastAssessmentAttempt->percentage,
                    'passed' => $lastAssessmentAttempt->passed,
                    'submitted_at' => $lastAssessmentAttempt->submitted_at?->toISOString(),
                ] : null,
            ] : null,
        ]);
    }

    /**
     * The topic learning experience: introduction, lesson, video,
     * evaluation entry point and optional mini-game.
     */
    public function show(Request $request, Term $term, Topic $topic): Response
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);

        $user = $request->user();

        $lesson = $topic->publishedLesson();
        $evaluation = $topic->publishedEvaluation();
        $activity = $topic->publishedActivity();

        $progress = TopicProgress::where('user_id', $user->id)
            ->where('topic_id', $topic->id)
            ->first();

        $note = TopicNote::where('user_id', $user->id)
            ->where('topic_id', $topic->id)
            ->first();

        $siblings = $term->publishedTopics()->orderBy('order')->get();
        $position = $siblings->search(fn (Topic $item) => $item->id === $topic->id);
        $next = $siblings[$position + 1] ?? null;
        $previous = $position > 0 ? $siblings[$position - 1] : null;

        return Inertia::render('Learning/Topic', [
            'term' => ['name' => $term->name, 'slug' => $term->slug],
            'topic' => [
                'id' => $topic->id,
                'title' => $topic->title,
                'slug' => $topic->slug,
                'short_description' => $topic->short_description,
                'learning_objective' => $topic->learning_objective,
                'estimated_minutes' => $topic->estimated_minutes,
                'position' => is_int($position) ? $position + 1 : 1,
                'total' => $siblings->count(),
            ],
            'lesson' => $lesson ? [
                'id' => $lesson->id,
                'references' => $activity?->configuration['web_sources'] ?? [],
                'title' => $lesson->title,
                'introduction' => $lesson->introduction,
                'sections' => $lesson->sections->map(fn ($section) => [
                    'id' => $section->id,
                    'title' => $section->title,
                    'body' => $section->body,
                ])->values(),
                'videos' => $lesson->videos->map(fn ($video) => [
                    'id' => $video->id,
                    'title' => $video->title,
                    'embed_url' => $video->embedUrl(),
                    'watch_url' => $video->watchUrl(),
                    'thumbnail_url' => $video->thumbnail_url,
                    'author' => $video->author,
                    'source' => $video->source,
                    'duration_seconds' => $video->duration_seconds,
                ])->values(),
            ] : null,
            'evaluation' => $evaluation ? [
                'id' => $evaluation->id,
                'current' => $evaluation->source_hash === null || $evaluation->source_hash === GenerateTopicEvaluation::sourceHash($topic),
                'title' => $evaluation->title,
                'instructions' => $evaluation->instructions,
                'passing_score' => $evaluation->passing_score,
                'question_count' => $evaluation->evaluationQuestions()->count(),
            ] : null,
            'activity' => $activity ? [
                'id' => $activity->id,
                'type' => $activity->type->value,
                'title' => $activity->title,
                'instructions' => $activity->instructions,
                'flashcards' => $activity->configuration['mini_games']['flashcards'] ?? [],
                'boards' => $activity->memoryBoards(),
                'revision' => $activity->playRevision(),
                'check_url' => route('activities.check', [$term, $topic]),
                'rounds' => collect($activity->rounds())->map(fn ($round, $index) => [
                    'index' => $index,
                    'type' => $round['type'] ?? 'arithmetic',
                    'prompt' => $round['prompt'] ?? '',
                    'options' => $round['options'] ?? [],
                ])->values(),
                'passing_percentage' => $activity->passingPercentage(),
            ] : null,
            'progress' => $progress ? [
                'started' => $progress->started_at !== null,
                'lesson_viewed' => $progress->lesson_viewed_at !== null,
                'evaluation_completed' => $progress->evaluation_completed_at !== null,
                'activity_completed' => $progress->activity_completed_at !== null,
                'completed' => $progress->isCompleted(),
                'best_score' => $progress->best_score,
                'activity_best_score' => $progress->activity_best_score,
                'attempts_count' => $progress->attempts_count,
            ] : [
                'started' => false,
                'lesson_viewed' => false,
                'evaluation_completed' => false,
                'activity_completed' => false,
                'completed' => false,
                'best_score' => 0,
                'activity_best_score' => 0,
                'attempts_count' => 0,
            ],
            'note' => [
                'drawing' => $note?->drawing,
                'updated_at' => $note?->updated_at?->toISOString(),
                'save_url' => route('topics.note', ['term' => $term->slug, 'topic' => $topic->slug]),
            ],
            'navigation' => [
                'previous' => $previous ? ['title' => $previous->title, 'slug' => $previous->slug] : null,
                'next' => $next ? ['title' => $next->title, 'slug' => $next->slug] : null,
            ],
        ]);
    }

    /**
     * Record that the student started the topic.
     */
    public function start(Request $request, Term $term, Topic $topic, RecordTopicProgress $action): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);

        $action->markStarted($request->user(), $topic);

        return back();
    }

    /**
     * Record that the student read the lesson (completion fact).
     */
    public function lessonViewed(Request $request, Term $term, Topic $topic, RecordTopicProgress $action): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);

        $action->markLessonViewed($request->user(), $topic);

        return back();
    }
}
