<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTermRequest;
use App\Models\Term;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TermController extends Controller
{
    /**
     * List every term (all statuses), searchable and paginated.
     */
    public function index(Request $request): Response
    {
        $this->authorize('manage-content');

        $search = trim((string) $request->query('search', ''));

        $terms = Term::withCount('topics')
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('slug', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')))
            ->orderBy('order')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Terms', [
            'terms' => collect($terms->items())->map(fn (Term $term) => [
                'id' => $term->id,
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
                'order' => $term->order,
                'status' => $term->status->value,
                'topics_count' => $term->topics_count,
                'has_assessment' => $term->assessments()->where('status', 'published')->exists(),
            ]),
            'filters' => ['search' => $search],
            'pagination' => [
                'current_page' => $terms->currentPage(),
                'last_page' => $terms->lastPage(),
                'total' => $terms->total(),
            ],
        ]);
    }

    /**
     * Create a term.
     */
    public function store(SaveTermRequest $request, RecordAuditLog $audit): RedirectResponse
    {
        $validated = $request->validated();

        $term = Term::create([
            ...$validated,
            'slug' => $this->uniqueSlug($request->slug()),
        ]);

        $audit->handle($request->user(), 'term.created', 'term', $term->id, ['name' => $term->name]);

        return redirect()->route('admin.terms.index')->with('success', 'Term created.');
    }

    /**
     * Update a term.
     */
    public function update(SaveTermRequest $request, Term $term, RecordAuditLog $audit): RedirectResponse
    {
        $validated = $request->validated();

        $term->fill($validated);

        if ($term->isDirty('name')) {
            $term->slug = $this->uniqueSlug($request->slug(), $term->id);
        }

        $term->save();

        $audit->handle($request->user(), 'term.updated', 'term', $term->id, ['name' => $term->name]);

        return back()->with('success', 'Term updated.');
    }

    private function uniqueSlug(string $slug, ?int $ignoreId = null): string
    {
        $base = $slug ?: 'term';
        $candidate = $base;
        $suffix = 2;

        while (Term::where('slug', $candidate)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
