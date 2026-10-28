<?php

namespace App\Actions;

use App\Jobs\GenerateLearningContent;
use App\Models\Topic;
use App\Models\User;
use App\Services\Ai\ContentGenerationWorker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StartContentGeneration
{
    /** @param array<string, mixed> $context */
    public function handle(User $user, string $kind, int $resourceId, array $context = []): string
    {
        if ($kind !== 'exam' && $kind !== 'video' && Topic::findOrFail($resourceId)->isManuallyAuthored()) {
            throw ValidationException::withMessages(['generation' => 'This topic uses manual input. Save its lesson, quiz, and minigames in the editor.']);
        }
        $key = 'generation:active:'.$user->id.':'.$kind.':'.$resourceId;

        return Cache::lock($key.':lock', 10)->block(5, function () use ($user, $kind, $resourceId, $context, $key): string {
            $existing = Cache::get($key);
            if (is_string($existing) && in_array(Cache::get('generation:'.$existing)['status'] ?? null, ['queued', 'running'], true)) {
                return $existing;
            }
            $id = (string) Str::uuid();
            Cache::put('generation:'.$id, [
                'user_id' => $user->id, 'status' => 'queued', 'message' => 'Waiting to prepare math learning content…',
                'progress' => 0, 'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String(),
                'kind' => $kind, 'resource_id' => $resourceId, 'context' => $context,
            ], now()->addHour());
            Cache::put($key, $id, now()->addMinutes(15));
            GenerateLearningContent::dispatch($id, $user->id, $kind, $resourceId, $context)
                ->onQueue(config('xplora.queue.autostart') ? 'content-generation' : 'default')->afterCommit();
            DB::afterCommit(fn () => app(ContentGenerationWorker::class)->ensureRunning());

            return $id;
        });
    }
}
