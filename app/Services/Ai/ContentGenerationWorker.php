<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

class ContentGenerationWorker
{
    public function ensureRunning(): bool
    {
        if (! config('xplora.queue.autostart') || config('queue.default') !== 'database') {
            return false;
        }
        if (! Cache::add('content-generation:worker-launch', true, now()->addSeconds(10))) {
            return true;
        }
        $php = escapeshellarg((string) config('xplora.queue.php_binary', PHP_BINARY));
        $artisan = escapeshellarg(base_path('artisan'));
        $lock = escapeshellarg(storage_path('framework/content-generation-worker.lock'));
        $log = escapeshellarg(storage_path('logs/content-generation-worker.log'));
        $command = 'for worker_fd in /proc/self/fd/*; do worker_fd=${worker_fd##*/}; if [ "$worker_fd" -gt 2 ] 2>/dev/null; then eval "exec ${worker_fd}>&-"; fi; done; nohup flock -n '.$lock.' '.$php.' '.$artisan.' queue:work database --queue=content-generation --sleep=1 --tries=4 --timeout=600 --max-time=1800 < /dev/null >> '.$log.' 2>&1 &';
        try {
            $result = Process::path(base_path())->timeout(5)->run(['sh', '-c', $command]);
            if ($result->successful()) {
                return true;
            }
        } catch (Throwable $exception) {
            Log::warning('Content generation worker could not start.', ['exception_type' => $exception::class]);
        }
        Cache::forget('content-generation:worker-launch');

        return false;
    }
}
