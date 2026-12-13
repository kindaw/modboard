<?php

namespace Kindaw\Modboard\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\ModService;

/**
 * Look for newer files for every mod of one server (one site request per mod: 20-30 s for a big list).
 * Runs on the queue so the board never waits for it; the answer is kept 10 minutes under key().
 */
class CheckUpdatesJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function __construct(public int $serverId) {}

    public function uniqueId(): string
    {
        return (string) $this->serverId;
    }

    public static function key(int $serverId): string
    {
        return 'modboard:updates:'.$serverId;
    }

    public function handle(ModService $mods): void
    {
        $row = ServerSettings::query()->where('server_id', $this->serverId)->first();
        if ($row === null) {
            return;
        }
        try {
            $found = $mods->checkUpdates($row);
        } catch (ModboardException) {
            $found = []; // a site is down: show no updates rather than keep the board waiting
        }
        Cache::put(self::key($this->serverId), $found, 600);
    }

    public function failed(?\Throwable $e): void
    {
        Cache::put(self::key($this->serverId), [], 60); // stops the board's polling; tried again in a minute
    }
}
