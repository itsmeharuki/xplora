<?php

namespace App\Http\Controllers;

use App\Actions\StartContentGeneration;
use App\Models\Term;
use App\Models\Topic;
use App\Services\Ai\ContentGenerationWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class GenerationController extends Controller
{
    public function store(Request $request, Topic $topic, string $kind, StartContentGeneration $start): JsonResponse
    {
        $this->authorize('view', $topic);
        abort_unless(in_array($kind, ['activity', 'evaluation', 'video'], true), 404);
        $admin = $request->user()->can('manage-content');
        abort_unless($admin || ($kind !== 'video' && $request->user()->canTakeQuizzes()), 403);
        if (! $admin && $kind === 'evaluation') {
            abort_if($topic->quizLockReason($request->user()) !== null, 403, $topic->quizLockReason($request->user()));
        }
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
        abort_unless($request->user()->canTakeQuizzes() && $term->sectionCompletion($request->user())['ready'], 403);

        return response()->json(['id' => $start->handle($request->user(), 'exam', $term->id)], 202);
    }

    public function show(Request $request, string $generation): JsonResponse
    {
        $stateKey = 'generation:'.$generation;
        $state = Cache::get($stateKey);
        abort_unless(is_array($state) && $state['user_id'] === $request->user()->id, 404);

        if (isset($state['replacement_id'])) {
            $replacement = Cache::get('generation:'.$state['replacement_id']);
            if (is_array($replacement) && $replacement['user_id'] === $request->user()->id) {
                $stateKey = 'generation:'.$state['replacement_id'];
                $state = $replacement;
            }
        }

        if (in_array($state['status'], ['queued', 'running'], true)) {
            app(ContentGenerationWorker::class)->ensureRunning();
            $updated = Carbon::parse($state['updated_at'] ?? $state['created_at'] ?? now());
            if ($updated->lt(now()->subSeconds(660))) {
                $state = [...$state, 'status' => 'failed', 'message' => 'Generation stopped before it finished. Your completed stages are saved. Save the topic to resume generation.', 'updated_at' => now()->toIso8601String()];
                Cache::put($stateKey, $state, now()->addHour());
            }
        }

        return response()->json([
            'status' => $state['status'], 'message' => $state['message'],
            'progress' => $state['progress'] ?? 0, 'created_at' => $state['created_at'] ?? null,
            'updated_at' => $state['updated_at'] ?? $state['created_at'] ?? null,
        ]);
    }
}
