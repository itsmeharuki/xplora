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

        $terms = Term::query()
            ->published()
            ->with(['assessments' => fn ($query) => $query->published()])
            ->withCount(['topics as total_topics' => fn ($query) => $query->published()])
            ->orderBy('order')
            ->get();

        $completedPerTerm = TopicProgress::query()
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->with('topic:id,term_id')
            ->get()
            ->groupBy(fn ($row) => $row->topic?->term_id);

        return Inertia::render('Learning/Terms', [
            'terms' => $terms->map(fn (Term $term) => [
                'id' => $term->id,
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
        ]);
    }
}
