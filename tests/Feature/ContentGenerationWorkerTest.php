<?php

namespace Tests\Feature;

use App\Services\Ai\ContentGenerationWorker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ContentGenerationWorkerTest extends TestCase
{
    public function test_starts_a_detached_worker_only_for_content_generation_and_throttles_launches(): void
    {
        Process::fake();
        Cache::flush();
        config(['queue.default' => 'database', 'xplora.queue.autostart' => true, 'xplora.queue.php_binary' => '/opt/alt/php84/usr/bin/php']);
        $worker = app(ContentGenerationWorker::class);

        $this->assertTrue($worker->ensureRunning());
        $this->assertTrue($worker->ensureRunning());
        Process::assertRan(fn ($process): bool => $process->command[0] === 'sh'
            && str_contains($process->command[2], '--queue=content-generation')
            && str_contains($process->command[2], 'flock -n')
            && str_contains($process->command[2], 'nohup')
            && str_contains($process->command[2], '/opt/alt/php84/usr/bin/php'));
        Process::assertRanTimes(fn ($process): bool => $process->command[0] === 'sh', 1);
    }

    public function test_does_not_start_workers_for_deferred_or_disabled_installations(): void
    {
        Process::fake();
        config(['queue.default' => 'deferred', 'xplora.queue.autostart' => true]);
        $this->assertFalse(app(ContentGenerationWorker::class)->ensureRunning());
        config(['queue.default' => 'database', 'xplora.queue.autostart' => false]);
        $this->assertFalse(app(ContentGenerationWorker::class)->ensureRunning());
        Process::assertNothingRan();
    }

    public function test_failed_launch_can_be_retried(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);
        Cache::flush();
        config(['queue.default' => 'database', 'xplora.queue.autostart' => true]);
        $this->assertFalse(app(ContentGenerationWorker::class)->ensureRunning());
        $this->assertFalse(app(ContentGenerationWorker::class)->ensureRunning());
        Process::assertRanTimes(fn ($process): bool => $process->command[0] === 'sh', 2);
    }
}
