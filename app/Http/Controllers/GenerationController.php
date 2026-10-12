<?php

namespace App\Http\Controllers;

use App\Actions\StartContentGeneration;
use App\Models\Term;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GenerationController extends Controller
{
    public function store(Request $request, Topic $topic, string $kind, StartContentGeneration $start): JsonResponse
    {
        $this->authorize('view', $topic);
        abort_unless(in_array($kind, ['activity', 'evaluation', 'video'], true), 404);
        $admin = $request->user()->can('manage-content');
        abort_unless($admin || ($kind !== 'video' && $request->user()->canTakeQuizzes()), 403);
        $content = $admin ? $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'learning_objective' => ['nullable', 'string', 'max:1000'],
            'introduction' => ['nullable', 'string', 'max:1000'],
            'sections' => ['sometimes', 'array', 'max:30'],
            'sections.*' => ['array:title,body'],
            'sections.*.title' => ['nullable', 'string', 'max:120'],
            'sections.*.body' => ['nullable', 'string', 'max:5000'],
        ]) : [];
        $id = $start->handle($request->user(), $kind, $topic->id, ['force' => $admin, 'content' => $content]);

        return response()->json(['id' => $id], 202);
    }

    public function exam(Request $request, Term $term, StartContentGeneration $start): JsonResponse
    {
        $this->authorize('view', $term);
        $preview = $request->user()->can('manage-content');
        abort_unless($preview || ($request->user()->canTakeQuizzes() && $term->sectionCompletion($request->user())['ready']), 403);

        return response()->json(['id' => $start->handle($request->user(), 'exam', $term->id, ['preview' => $preview])], 202);
    }

    public function show(Request $request, string $generation): JsonResponse
    {
        $state = Cache::get('generation:'.$generation);
        abort_unless(is_array($state) && $state['user_id'] === $request->user()->id, 404);

        return response()->json([
            'status' => $state['status'], 'message' => $state['message'],
            'progress' => $state['progress'] ?? 0, 'created_at' => $state['created_at'] ?? null,
        ]);
    }
}
