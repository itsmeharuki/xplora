<?php

namespace App\Http\Controllers;

use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Persists the student's hand-drawn notebook page for a topic. Drawings are
 * PNG data URLs produced by the in-app canvas; an empty value clears it.
 */
class TopicNoteController extends Controller
{
    public function update(Request $request, Term $term, Topic $topic): RedirectResponse
    {
        abort_unless($topic->term_id === $term->id, 404);
        $this->authorize('view', $topic);

        $drawing = $request->input('drawing');
        $maxBytes = (int) config('xplora.notes.max_bytes');

        if (is_string($drawing) && $drawing !== '') {
            if (! str_starts_with($drawing, 'data:image/')) {
                throw ValidationException::withMessages([
                    'drawing' => 'The notebook expects an image drawing.',
                ]);
            }

            if (strlen($drawing) > $maxBytes) {
                throw ValidationException::withMessages([
                    'drawing' => 'That drawing is too large to save. Clear some space and try again.',
                ]);
            }
        } else {
            $drawing = null;
        }

        TopicNote::updateOrCreate(
            ['user_id' => $request->user()->id, 'topic_id' => $topic->id],
            ['drawing' => $drawing],
        );

        return back()->with('success', $drawing === null ? 'Notebook cleared.' : 'Notebook saved.');
    }
}
