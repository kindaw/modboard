<?php

namespace Kindaw\Modboard\Services;

use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;

/**
 * Writes Modboard events to the panel's server activity log, with the user who asked.
 * Jobs have no logged-in user, so the actor is set by id. Skipped quietly outside the panel.
 */
class ActivityLogger
{
    /** @param array<string, mixed> $properties */
    public function log(Server $server, ?int $userId, string $event, array $properties = []): void
    {
        if (! class_exists(Activity::class)) {
            return;
        }
        try {
            $entry = Activity::event($event)->subject($server)->property($properties);
            $user = $userId !== null && class_exists(User::class) ? User::query()->find($userId) : null;
            if ($user !== null) {
                $entry->actor($user);
            }
            $entry->log();
        } catch (\Throwable $e) {
            report($e); // the log must never fail an apply
        }
    }
}
