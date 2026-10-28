<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveManualActivityRequest;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualActivityController extends Controller
{
    public function update(SaveManualActivityRequest $request, Topic $topic, RecordAuditLog $audit): RedirectResponse
    {
        abort_unless($topic->isManuallyAuthored(), 409, 'Choose manual input when creating the topic to edit games manually.');
        DB::transaction(function () use ($request, $topic): void {
            $current = Topic::whereKey($topic->id)->lockForUpdate()->firstOrFail();
            $data = $request->validated();
            if ($current->isPublished() && (count($data['flashcards']) < 10 || count($data['matching_game']) < 10)) {
                throw ValidationException::withMessages(['flashcards' => 'A published topic needs at least 10 flashcards and 10 matching pairs.']);
            }
            $cards = array_map(fn (array $card, int $index): array => [...$card, 'card_id' => $index + 1, 'hint' => $card['hint'] ?? ''], $data['flashcards'], array_keys($data['flashcards']));
            $pairs = array_map(fn (array $pair, int $index): array => [...$pair, 'pair_id' => $index + 1], $data['matching_game'], array_keys($data['matching_game']));
            $options = array_column($pairs, 'match');
            $rounds = array_map(fn (array $pair): array => ['type' => 'multiple_choice', 'prompt' => $pair['item'], 'options' => $options, 'answer' => $pair['match'], 'explanation' => $pair['match']], $pairs);
            $payload = ['title' => $data['title'], 'type' => ActivityType::Mixed, 'status' => $current->status, 'order' => 0, 'points' => count($rounds),
                'instructions' => 'Review the flashcards, then match each mathematical prompt to its answer.',
                'configuration' => ['generator' => 'manual', 'passing_percentage' => config('xplora.activity.passing_percentage'),
                    'rounds' => $rounds, 'mini_games' => ['flashcards' => $cards, 'matching_game' => $pairs]]];
            $activity = $current->activities()->orderBy('order')->first();
            $activity ? $activity->update($payload) : $current->activities()->create($payload);
        });
        $audit->handle($request->user(), 'topic.manual_games.updated', 'topic', $topic->id);

        return back()->with('success', 'Manual flashcards and matching game saved.');
    }
}
