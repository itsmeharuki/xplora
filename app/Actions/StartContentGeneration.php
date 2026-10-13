<?php

namespace App\Actions;

use App\Jobs\GenerateLearningContent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class StartContentGeneration
{
    /** @param array<string, mixed> $context */
    public function handle(User $user, string $kind, int $resourceId, array $context = []): string
    {
        $key = 'generation:active:'.$user->id.':'.$kind.':'.$resourceId;

        return Cache::lock($key.':lock', 10)->block(5, function () use ($user, $kind, $resourceId, $context, $key): string {
            $existing = Cache::get($key);
            if (is_string($existing) && in_array(Cache::get('generation:'.$existing)['status'] ?? null, ['queued', 'running'], true)) {
                return $existing;
            }
            $id = (string) Str::uuid();
            Cache::put('generation:'.$id, [
                'user_id' => $user->id, 'status' => 'queued', 'message' => 'Queued. Generation will begin when a worker is available.',
                'progress' => 0, 'created_at' => now()->toIso8601String(),
            ], now()->addHour());
            Cache::put($key, $id, now()->addMinutes(15));
            GenerateLearningContent::dispatch($id, $user->id, $kind, $resourceId, $context)->afterCommit();

            return $id;
        });
    }
}
