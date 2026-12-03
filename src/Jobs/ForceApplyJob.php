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
 * Force apply: mode "warn" says a countdown in the console (modboard.countdown_seconds), then stops the
 * server, waits until it is stopped, applies and starts it again. Mode "now" skips the countdown.
 * Cancellable until the stop through ApplyService::cancel() (cache key modboard:cancel:<server_id>).
 * Queue with ApplyService::startForceApply(). The caller checks mods.apply, control.stop and control.start.
 */
class ForceApplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public bool $failOnTimeout = true;

    public function __construct(public Server $server, public int $userId, public string $mode) {}

    public function handle(ApplyService $apply): void
    {
        $apply->runForceApply($this->server, $this->userId, $this->mode);
    }

    public function failed(?\Throwable $e): void
    {
        ApplyService::markFailed($this->server, $e ?? new \RuntimeException('failed'));
    }
}
