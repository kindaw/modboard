<?php

namespace Kindaw\Modboard\Jobs;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Services\ApplyService;
use Kindaw\Modboard\Services\ScanService;

/**
 * Scan the server's mods/ folder again. Skipped while an apply runs (the apply scans at its end).
 * The outcome is in RescanJob::status($server).
 */
class RescanJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public Server $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server->id;
    }

    public function handle(): void
    {
        if (ApplyService::isBusy($this->server)) {
            return;
        }
        self::putStatus($this->server, ['state' => 'running']);
        try {
            $scan = ScanService::scan($this->server);
            self::putStatus($this->server, ['state' => 'done', 'count' => count($scan)]);
        } catch (ModboardException $e) {
            self::putStatus($this->server, ['state' => 'failed', 'error' => $e->getMessage()]);
        }
    }

    public function failed(?\Throwable $e): void
    {
        self::putStatus($this->server, ['state' => 'failed',
            'error' => $e instanceof ModboardException ? $e->getMessage() : (string) __('modboard::apply.errors.job_failed')]);
    }

    /** @return array{state: string, count: ?int, error: ?string, at: ?string} state is idle|running|done|failed */
    public static function status(Server $server): array
    {
        $s = Cache::get('modboard:scan:'.$server->id);

        return array_merge(['state' => 'idle', 'count' => null, 'error' => null, 'at' => null], is_array($s) ? $s : []);
    }

    /** @param array<string, mixed> $s */
    private static function putStatus(Server $server, array $s): void
    {
        Cache::put('modboard:scan:'.$server->id, $s + ['count' => null, 'error' => null, 'at' => now()->toIso8601String()], 86400);
    }
}
