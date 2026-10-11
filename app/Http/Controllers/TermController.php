<?php

namespace App\Http\Controllers;

use App\Models\Term;
use App\Models\TopicProgress;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TermController extends Controller
{
    /**
     * Published terms with this student's completion status.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));

        $terms = Term::query()
            ->published()
            ->with('unlockedSections:id,name')
            ->with(['assessments' => fn ($query) => $query->published()])
            ->withCount(['topics as total_topics' => fn ($query) => $query->published()])
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')))
            ->orderBy('order')
            ->paginate(6)
            ->withQueryString();

        $completedPerTerm = TopicProgress::query()
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->with('topic:id,term_id')
            ->get()
            ->groupBy(fn ($row) => $row->topic?->term_id);

        return Inertia::render('Learning/Terms', [
            'terms' => collect($terms->items())->map(fn (Term $term) => [
                'id' => $term->id,
                'locked' => ! $user->canAccessTerm($term),
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
                'topic_count' => $term->total_topics,
                'completed' => $completedPerTerm->get($term->id, collect())->count(),
                'percentage' => $term->total_topics > 0
                    ? (int) round(($completedPerTerm->get($term->id, collect())->count() / $term->total_topics) * 100)
                    : 0,
                'has_assessment' => $term->publishedAssessment() !== null,
            ])->values(),
            'filters' => ['search' => $search],
            'pagination' => [
                'current_page' => $terms->currentPage(),
                'last_page' => $terms->lastPage(),
                'total' => $terms->total(),
            ],
        ]);
    }
}
