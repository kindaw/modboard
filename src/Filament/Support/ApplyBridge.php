<?php

namespace Kindaw\Modboard\Filament\Support;

use Kindaw\Modboard\Jobs\AdoptJob;
use Kindaw\Modboard\Jobs\RescanJob;
use Kindaw\Modboard\Models\ServerState;
use Kindaw\Modboard\Services\ApplyService;
use Kindaw\Modboard\Services\ScanService;
use Kindaw\Modboard\Services\ServerStatus;

/**
 * The only place the UI touches the Apply path (Services\ApplyService, ScanService, ServerStatus and the jobs).
 * Every method that changes something takes the acting user and checks the permission for the given server.
 *
 *  ServerStatus::get / canApply         ScanService::plan             ApplyService::progress / startApply /
 *  RescanJob, AdoptJob (dispatched)     ApplyService::startForceApply / cancel
 */
class ApplyBridge
{
    public const ACTIVE_STATES = ['warning', 'stopping', 'applying', 'starting'];

    /** The server's power state as a plain string ("offline", "running", ...) or null if Wings did not answer. */
    public static function status(object $server): ?string
    {
        try {
            $s = ServerStatus::get($server);
        } catch (\Throwable) {
            return null;
        }

        return $s === null ? null : (string) ($s->value ?? $s->name ?? null);
    }

    public static function canApply(object $server): bool
    {
        try {
            return (bool) ServerStatus::canApply($server);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{added: list<array>, changed: list<array>, removed: list<array>, missing: list<array>, purple: list<array>, count: int} */
    public static function plan(object $server): array
    {
        $empty = ['added' => [], 'changed' => [], 'removed' => [], 'missing' => [], 'purple' => [], 'count' => 0];
        try {
            return array_merge($empty, (array) ScanService::plan($server));
        } catch (\Throwable $e) {
            report($e);

            return $empty;
        }
    }

    /** @return array{state: string, secondsLeft: ?int, step: ?string, message: ?string, error: ?string} */
    public static function progress(object $server): array
    {
        $idle = ['state' => 'idle', 'secondsLeft' => null, 'step' => null, 'message' => null, 'error' => null];
        try {
            return array_merge($idle, (array) ApplyService::progress($server));
        } catch (\Throwable $e) {
            report($e);

            return $idle;
        }
    }

    public static function isBusy(array $progress): bool
    {
        return in_array($progress['state'] ?? 'idle', self::ACTIVE_STATES, true);
    }

    /**
     * Stop with 403 unless this user has every permission on THIS server. The page checks too, but the
     * bridge is where the server and the user are explicit, so a mistake in a caller can't skip it.
     */
    public static function authorize(object $user, object $server, string ...$permissions): void
    {
        foreach ($permissions as $p) {
            abort_unless((bool) $user->can($p, $server), 403);
        }
    }

    /** Needs mods.view: a rescan only reads the server's file list (and stores the result in mm_server_state). */
    public static function rescan(object $server, object $user): void
    {
        self::authorize($user, $server, 'mods.view');
        RescanJob::dispatch($server);
    }

    /**
     * Needs mods.apply. Refuses (ModboardException) when the server is not stopped or an apply is running.
     *
     * @throws \Kindaw\Modboard\Exceptions\ModboardException
     */
    public static function apply(object $server, object $user): void
    {
        self::authorize($user, $server, 'mods.apply');
        ApplyService::startApply($server, (int) $user->id);
    }

    /**
     * Needs mods.apply, control.stop and control.start.
     *
     * @param  'warn'|'now'  $mode
     *
     * @throws \Kindaw\Modboard\Exceptions\ModboardException
     */
    public static function forceApply(object $server, object $user, string $mode): void
    {
        self::authorize($user, $server, 'mods.apply', 'control.stop', 'control.start');
        ApplyService::startForceApply($server, (int) $user->id, $mode === 'now' ? 'now' : 'warn');
    }

    /** Needs mods.manage: adopting changes the list. */
    public static function adopt(object $server, string $filename, object $user): void
    {
        self::authorize($user, $server, 'mods.manage');
        AdoptJob::dispatch($server, $filename, (int) $user->id);
    }

    /** Needs mods.apply. Ask a running Force apply to stop; false once the server is going down. */
    public static function cancel(object $server, object $user): bool
    {
        self::authorize($user, $server, 'mods.apply');

        return ApplyService::cancel($server);
    }

    public static function state(object $server): ServerState
    {
        return ServerState::query()->firstOrCreate(['server_id' => $server->id]);
    }

    /** Hand-added jars the user chose to remove on apply, or to keep quietly (the sha1 goes in "ignored"). */
    public static function markRemove(object $server, string $filename, object $user): void
    {
        self::authorize($user, $server, 'mods.manage');
        $st = self::state($server);
        $list = $st->remove_on_apply ?? [];
        if (! in_array($filename, $list, true)) {
            $list[] = $filename;
        }
        $st->remove_on_apply = array_values($list);
        $st->save();
    }

    public static function unmarkRemove(object $server, string $filename, object $user): void
    {
        self::authorize($user, $server, 'mods.manage');
        $st = self::state($server);
        $st->remove_on_apply = array_values(array_diff($st->remove_on_apply ?? [], [$filename]));
        $st->save();
    }

    public static function ignore(object $server, string $sha1, object $user): void
    {
        self::authorize($user, $server, 'mods.manage');
        $st = self::state($server);
        $list = $st->ignored ?? [];
        if (! in_array(strtolower($sha1), $list, true)) {
            $list[] = strtolower($sha1);
        }
        $st->ignored = array_values($list);
        $st->save();
    }
}
