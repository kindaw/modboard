<?php

namespace Kindaw\Modboard\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\LoaderSwitch;

/**
 * Asks the mod sites which mods of a server's list have a file for another loader and Minecraft version
 * (LoaderSwitch::check) and keeps the answer, so the Mods page never calls a mod site while it renders.
 * Reads only; it changes nothing.
 */
class CompatCheckJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $serverId, public string $loader, public string $mc) {}

    public function handle(LoaderSwitch $switch): void
    {
        $row = ServerSettings::query()->where('server_id', $this->serverId)->first();
        if ($row !== null) {
            $switch->check($row, $this->loader, $this->mc);
        }
        Cache::forget(LoaderSwitch::pendingKey($this->serverId, $this->loader, $this->mc));
    }

    public function failed(?\Throwable $e): void
    {
        Cache::forget(LoaderSwitch::pendingKey($this->serverId, $this->loader, $this->mc));
    }
}
