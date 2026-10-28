<?php

namespace App\Http\Controllers;

use App\Actions\GenerateTopicActivity;
use App\Actions\SubmitActivity;
use App\Http\Requests\SubmitActivityRequest;
use App\Models\Term;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function check(Request $request, Term $term, Topic $topic, SubmitActivity $grade): JsonResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);
        abort_unless($request->user()->canTakeQuizzes(), 403);
        $activity = $topic->publishedActivity();
        abort_unless($activity !== null, 404);
        $data = $request->validate([
            'round' => ['required', 'integer', 'min:0'],
            'answer' => ['required', 'string', 'max:1000'],
            'revision' => ['required', 'string', 'size:64'],
        ]);
        abort_unless(hash_equals($activity->playRevision(), $data['revision']), 409, 'This practice game changed. Reload the page to play the updated game.');
        $round = $activity->rounds()[$data['round']] ?? null;
        abort_unless($round !== null, 422, 'Choose a round from this practice game.');
        $correct = $grade->isCorrect($round, $data['answer']);

        return response()->json([
            'correct' => $correct,
            'explanation' => $correct ? $round['explanation'] : null,
        ]);
    }

    public function generate(Request $request, Term $term, Topic $topic, GenerateTopicActivity $generate): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);
        abort_unless($request->user()->canTakeQuizzes(), 403);

        $activity = $generate->handle($topic);

        return back()->with($activity ? 'success' : 'error', $activity
            ? count($activity->rounds()).' practice rounds are ready. Let’s play!'
            : 'Practice generation is unavailable. Please retry in a moment.');
    }

    /**
     * Grade a mini-game round set. Returns JSON because the game keeps
     * running in place; the score itself is calculated by the server.
     */
    public function submit(Request $request, Term $term, Topic $topic, SubmitActivityRequest $action): JsonResponse
    {
        abort_unless($topic->term_id === $term->id, 404);

        // Administrators assign activities; they do not play them. Returning
        // JSON keeps the in-place game from retrying the rejected request.
        if ($request->user()?->canTakeQuizzes() === false) {
            return response()->json([
                'message' => 'Administrators do not submit activities. Students do.',
            ], 403);
        }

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
