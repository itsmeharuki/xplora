<?php

namespace App\Http\Controllers;

use App\Actions\SubmitActivity;
use App\Http\Requests\SubmitActivityRequest;
use App\Models\Term;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    /**
     * Grade a mini-game round set. Returns JSON because the game keeps
     * running in place; the score itself is calculated by the server.
     */
    public function submit(Request $request, Term $term, Topic $topic, SubmitActivityRequest $action): JsonResponse
    {
        abort_unless($topic->term_id === $term->id, 404);

        $activity = $topic->publishedActivity();

        abort_unless($activity !== null, 404);

        $result = app(SubmitActivity::class)->handle(
            $request->user(),
            $activity,
            $action->validated('answers'),
        );

        $progress = $topic->progress()
            ->where('user_id', $request->user()->id)
            ->first();

        return response()->json([
            'result' => $result,
            'topic_completed' => (bool) $progress?->isCompleted(),
        ]);
    }
}
