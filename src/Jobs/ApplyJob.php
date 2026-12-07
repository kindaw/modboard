<?php

namespace Kindaw\Modboard\Jobs;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Kindaw\Modboard\Services\ApplyService;

/**
 * Apply the list to a stopped server. Queue with ApplyService::startApply().
 * Runs once ($tries = 1); a repeat is still safe because the apply starts from a fresh scan.
 */
class ApplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(public Server $server, public int $userId) {}

    public function handle(ApplyService $apply): void
    {
        $apply->runApply($this->server, $this->userId);
    }

    public function failed(?\Throwable $e): void
    {
        ApplyService::markFailed($this->server, $e ?? new \RuntimeException('failed'));
    }
}
