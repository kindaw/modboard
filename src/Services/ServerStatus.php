<?php

namespace Kindaw\Modboard\Services;

use App\Enums\ContainerStatus;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;

/**
 * The server's container state from Wings, and whether a normal Apply may run.
 *
 * Call as ServerStatus::get($server) / ServerStatus::canApply($server). Both go through the instance
 * bound in the container, so tests can swap it (override fetch()).
 */
class ServerStatus
{
    /** States that count as stopped (docs/design.md section 4, decided 2026-12-01). */
    public const STOPPED = ['offline', 'exited', 'dead'];

    /** null means Wings did not answer. */
    public static function get(Server $server): ?ContainerStatus
    {
        return app(self::class)->fetch($server);
    }

    /** True for offline, exited and dead. False for null (no answer), missing, running, starting, stopping, … */
    public static function canApply(Server $server): bool
    {
        return self::isStopped(self::get($server));
    }

    public static function isStopped(?ContainerStatus $status): bool
    {
        return $status !== null && in_array($status->value, self::STOPPED, true);
    }

    protected function fetch(Server $server): ?ContainerStatus
    {
        try {
            return app(DaemonServerRepository::class)->setServer($server)->getState();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
