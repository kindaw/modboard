<?php

namespace Kindaw\Modboard\Services;

use App\Models\Server;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Kindaw\Modboard\Exceptions\ApplyException;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Jobs\ApplyJob;
use Kindaw\Modboard\Jobs\ForceApplyJob;
use Kindaw\Modboard\Models\Mod;

/**
 * Apply and Force apply (docs/design.md section 4).
 *
 * - A normal Apply refuses unless ServerStatus::canApply. Force apply is the only path that stops the server.
 * - One apply at a time per server: cache lock modboard:apply:<uuid>.
 * - Writes only mods/*.jar, through ServerFiles. Mod site files are pulled by Wings and checked by sha1;
 *   cached and uploaded jars are streamed from the JarCache. Removed, disabled and client-only mods'
 *   files are deleted. Everything is worked out again from a fresh scan, so a retry only does what is left.
 * - Progress for the UI lives in the cache (progress()); a cancel request in modboard:cancel:<server_id>.
 *
 * The static methods are for the UI; the jobs call the instance methods.
 */
class ApplyService
{
    public const STATES = ['idle', 'warning', 'stopping', 'applying', 'starting', 'done', 'failed', 'cancelled'];

    public const ACTIVE = ['warning', 'stopping', 'applying', 'starting'];

    public const MODES = ['warn', 'now'];

    /** Seconds left at which players are told again (plus the start of the countdown). */
    public const SAY_AT = [30, 10, 5, 4, 3, 2, 1];

    /** Lock lifetime: long enough for a countdown, a stop and a large apply. Released at the end. */
    public const LOCK_SECONDS = 3600;

    private const PROGRESS_TTL = 86400;

    public function __construct(
        private readonly ServerFiles $files,
        private readonly ServerPower $power,
        private readonly JarCache $cache,
        private readonly ActivityLogger $activity,
    ) {}

    // ================================================================== for the UI

    /**
     * @return array{state: string, secondsLeft: ?int, step: ?string, message: ?string, error: ?string, mode: ?string, updatedAt: ?string,
     *     jars: array<string, array{st: string, pct: int, est: bool}>, failedAt: ?string}
     *     jars: per file name, st is queued|busy|done|failed; failedAt is the step a failed run was on
     */
    public static function progress(Server $server): array
    {
        $p = Cache::get(self::progressKey($server));

        return array_merge(self::blankProgress(), is_array($p) ? $p : []);
    }

    /** True while an apply holds the lock or the progress says one is under way. */
    public static function isBusy(Server $server): bool
    {
        $lock = Cache::lock(self::lockKey($server), 5);
        if (! $lock->get()) {
            return true;
        }
        $lock->release();

        return false;
    }

    /**
     * Queue a normal Apply. Refuses when the server is not stopped or an apply is running.
     *
     * @throws ModboardException
     */
    public static function startApply(Server $server, int $userId): void
    {
        self::refuseUnlessStopped(ServerStatus::get($server));
        if (self::isBusy($server)) {
            throw new ApplyException('busy');
        }
        self::writeProgress($server, 'applying', ['step' => 'queued', 'mode' => null, 'jars' => [], 'message' => __('modboard::apply.progress.queued')]);
        ApplyJob::dispatch($server, $userId);
    }

    /**
     * Queue a Force apply: mode "warn" (countdown in the console first) or "now".
     *
     * @throws ModboardException
     */
    public static function startForceApply(Server $server, int $userId, string $mode): void
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new ApplyException('bad_mode');
        }
        if (self::isBusy($server)) {
            throw new ApplyException('busy');
        }
        Cache::forget(self::cancelKey($server));
        self::writeProgress($server, $mode === 'warn' ? 'warning' : 'stopping', [
            'step' => 'queued', 'mode' => $mode, 'jars' => [], 'message' => __('modboard::apply.progress.queued'),
            'secondsLeft' => $mode === 'warn' ? self::countdownSeconds() : null,
        ]);
        ForceApplyJob::dispatch($server, $userId, $mode);
    }

    /**
     * Ask a Force apply to stop. Only possible before the server is stopped; returns false after that.
     */
    public static function cancel(Server $server): bool
    {
        $p = self::progress($server);
        if (! in_array($p['state'], ['warning', 'stopping'], true) || ! in_array($p['step'], ['queued', 'countdown'], true)) {
            return false;
        }
        Cache::put(self::cancelKey($server), true, 600);

        return true;
    }

    public static function cancelRequested(Server $server): bool
    {
        return (bool) Cache::get(self::cancelKey($server), false);
    }

    /** Back to idle (for example after the UI has shown a finished apply). Not while one is running. */
    public static function clearProgress(Server $server): void
    {
        if (! in_array(self::progress($server)['state'], self::ACTIVE, true)) {
            Cache::forget(self::progressKey($server));
        }
    }

    public static function countdownSeconds(): int
    {
        return max(5, min(600, (int) config('modboard.countdown_seconds', 60)));
    }

    public static function lockKey(Server $server): string
    {
        return 'modboard:apply:'.$server->uuid;
    }

    public static function cancelKey(Server $server): string
    {
        return 'modboard:cancel:'.$server->id;
    }

    public static function progressKey(Server $server): string
    {
        return 'modboard:progress:'.$server->id;
    }

    // ================================================================== jobs

    /** ApplyJob: lock, apply, report. Returns false when another apply holds the lock. */
    public function runApply(Server $server, int $userId): bool
    {
        $lock = $this->lock($server);
        if ($lock === null) {
            return false;
        }
        try {
            $result = $this->apply($server, $userId);
            self::writeProgress($server, 'done', ['step' => 'done', 'message' => self::summary($result)]);
        } catch (ModboardException $e) {
            self::writeProgress($server, 'failed', ['step' => 'failed', 'error' => $e->getMessage()]);
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * ForceApplyJob: warn (mode "warn"), stop, wait for the stop, apply, start again.
     * Cancellable until the server is told to stop. Returns false when another apply holds the lock.
     */
    public function runForceApply(Server $server, int $userId, string $mode): bool
    {
        $lock = $this->lock($server);
        if ($lock === null) {
            return false;
        }
        $announced = false;
        try {
            if (! in_array($mode, self::MODES, true)) {
                throw new ApplyException('bad_mode');
            }
            $this->activity->log($server, $userId, 'server:modboard.force-apply', ['mode' => $mode]);

            $status = ServerStatus::get($server);
            if ($status === null) {
                throw new ApplyException('state_unknown');
            }
            if ($status->value === 'missing') {
                throw new ApplyException('server_missing');
            }
            $wasRunning = ! ServerStatus::isStopped($status);

            if ($wasRunning && $mode === 'warn') {
                $seconds = self::countdownSeconds();
                for ($left = $seconds; $left > 0; $left--) {
                    if (self::cancelRequested($server)) {
                        return $this->cancelled($server, $announced);
                    }
                    self::writeProgress($server, 'warning', ['step' => 'countdown', 'mode' => $mode, 'secondsLeft' => $left,
                        'message' => __('modboard::apply.progress.countdown', ['seconds' => $left])]);
                    if ($left === $seconds || in_array($left, self::SAY_AT, true)) {
                        $this->power->say($server, (string) __('modboard::apply.say.countdown', ['seconds' => $left]));
                        $announced = true;
                    }
                    Sleep::sleep(1);
                }
            }
            if (self::cancelRequested($server)) {
                return $this->cancelled($server, $announced);
            }

            if ($wasRunning) {
                // From here on there is no cancel: the server is going down.
                self::writeProgress($server, 'stopping', ['step' => 'stop', 'mode' => $mode, 'secondsLeft' => null,
                    'message' => __('modboard::apply.progress.stopping')]);
                $this->power->stop($server);
                $this->waitForStop($server);
            }

            self::writeProgress($server, 'applying', ['step' => 'scan', 'mode' => $mode,
                'message' => __('modboard::apply.progress.scanning')]);
            $result = $this->apply($server, $userId, true);

            if ($wasRunning) {
                self::writeProgress($server, 'starting', ['step' => 'start', 'mode' => $mode,
                    'message' => __('modboard::apply.progress.starting')]);
                $this->power->start($server);
            }
            self::writeProgress($server, 'done', ['step' => 'done', 'mode' => $mode,
                'message' => self::summary($result).($wasRunning ? ' '.__('modboard::apply.progress.restarted') : '')]);
        } catch (ModboardException $e) {
            self::writeProgress($server, 'failed', ['step' => 'failed', 'mode' => $mode, 'secondsLeft' => null, 'error' => $e->getMessage()]);
        } finally {
            Cache::forget(self::cancelKey($server));
            $lock->release();
        }

        return true;
    }

    /**
     * The apply itself. The caller holds the lock. Refuses unless the server is stopped.
     *
     * @return array{written: list<string>, deleted: list<string>, added: int, changed: int, removed: int}
     *
     * @throws ModboardException
     */
    public function apply(Server $server, ?int $userId, bool $forced = false): array
    {
        self::refuseUnlessStopped(ServerStatus::get($server));

        self::writeProgress($server, 'applying', ['step' => 'scan', 'message' => __('modboard::apply.progress.scanning')]);
        $scan = ScanService::scan($server);
        $scanned = [];
        foreach ($scan as $f) {
            $scanned[$f['name']] = $f;
        }
        $state = ScanService::state($server);
        $applied = $state->applied ?? [];
        $removeOnApply = array_values($state->remove_on_apply ?? []);

        $mods = Mod::query()->where('server_id', $server->id)->orderBy('id')->get()->all();
        $plan = ChangePlanner::plan($mods, $applied, $scan, $removeOnApply, array_values($state->ignored ?? []));
        $want = ChangePlanner::desired($mods);

        // What to write: wanted files not on the server with the right sha1.
        $toWrite = [];
        foreach ($want as $fn => $m) {
            $fn = (string) $fn;
            ServerFiles::name($fn);
            $on = $scanned[$fn] ?? null;
            if ($on === null || strtolower((string) $on['sha1']) !== strtolower((string) $m->sha1)) {
                $toWrite[$fn] = $m;
            }
        }
        // What to delete: files of the last apply that are no longer wanted, and hand-added files marked for removal.
        $toDelete = [];
        foreach ([...array_map('strval', array_keys($applied)), ...$removeOnApply] as $fn) {
            if (! isset($want[$fn]) && isset($scanned[$fn]) && ! in_array($fn, $toDelete, true)) {
                $toDelete[] = $fn;
            }
        }

        // Check every source before touching the server.
        $noSource = [];
        foreach ($toWrite as $m) {
            if (! $this->cache->has((string) $m->sha1) && ! $m->file_url) {
                $noSource[] = $m->title.' ('.$m->filename.')';
            }
        }
        if ($noSource) {
            throw new ApplyException('no_source', ['list' => implode(', ', $noSource)]);
        }

        // Per-jar progress for the Apply tab, keyed by file name. est: pulled by Wings, so the % is partly a guess.
        $jars = [];
        foreach ($toWrite as $fn => $m) {
            $jars[(string) $fn] = ['st' => 'queued', 'pct' => 0, 'est' => ! $this->cache->has((string) $m->sha1)];
        }
        $written = [];
        $i = 0;
        foreach ($toWrite as $fn => $m) {
            $i++;
            $fn = (string) $fn;
            $msg = __('modboard::apply.progress.writing', ['title' => $m->title, 'n' => $i, 'total' => count($toWrite)]);
            $jars[$fn]['st'] = 'busy';
            self::writeProgress($server, 'applying', ['step' => 'write', 'message' => $msg, 'jars' => $jars]);
            $last = microtime(true);
            $tick = function (float $f) use ($server, $msg, $fn, &$jars, &$last) {
                if (microtime(true) - $last < 0.5) {
                    return; // the cache write is not free; twice a second is plenty for the UI
                }
                $last = microtime(true);
                $jars[$fn]['pct'] = (int) floor(min(1, $f) * 100);
                self::writeProgress($server, 'applying', ['step' => 'write', 'message' => $msg, 'jars' => $jars]);
            };
            try {
                if ($this->cache->has((string) $m->sha1)) {
                    $this->files->writeJar($server, $fn, $this->cache->path((string) $m->sha1), (string) $m->sha1, true, $tick);
                    $this->cache->markUsed((string) $m->sha1);
                    $written[$fn] = (int) filesize($this->cache->path((string) $m->sha1));
                } else {
                    $got = $this->files->pullJar($server, (string) $m->file_url, $fn, $m->size, (string) $m->sha1, true, $tick);
                    $written[$fn] = $got['size'];
                }
            } catch (\Throwable $e) {
                $jars[$fn]['st'] = 'failed';
                self::writeProgress($server, 'applying', ['step' => 'write', 'message' => $msg, 'jars' => $jars]);
                throw $e;
            }
            $jars[$fn] = ['st' => 'done', 'pct' => 100] + $jars[$fn];
        }
        if ($jars) {
            self::writeProgress($server, 'applying', ['step' => 'write', 'jars' => $jars]);
        }
        if ($toDelete) {
            self::writeProgress($server, 'applying', ['step' => 'delete',
                'message' => __('modboard::apply.progress.deleting', ['count' => count($toDelete)])]);
            $this->files->deleteJars($server, $toDelete);
        }

        // Save what the server has now.
        self::writeProgress($server, 'applying', ['step' => 'save', 'message' => __('modboard::apply.progress.saving')]);
        $newApplied = [];
        foreach ($want as $fn => $m) {
            $fn = (string) $fn;
            $newApplied[$fn] = [
                'key' => $m->key,
                'sha1' => strtolower((string) $m->sha1),
                'size' => $written[$fn] ?? ($scanned[$fn]['size'] ?? $m->size),
                'version' => $m->version,
                'title' => $m->title,
            ];
        }
        $entry = [
            'at' => now()->toIso8601String(),
            'user_id' => $userId,
            'forced' => $forced,
            'added' => array_map(fn ($a) => $a['title'], $plan['added']),
            'changed' => array_map(fn ($c) => ['title' => $c['title'], 'from' => $c['from'], 'to' => $c['to']], $plan['changed']),
            'removed' => array_map(fn ($r) => $r['title'], $plan['removed']),
            'written' => array_keys($written),
            'deleted' => $toDelete,
        ];
        $state = ScanService::state($server);
        $history = array_values($state->history ?? []);
        $history[] = $entry;
        $state->applied = $newApplied;
        $state->remove_on_apply = [];
        $state->applied_at = now();
        $state->history = array_slice($history, -max(1, (int) config('modboard.history_keep', 50)));
        $state->save();

        // The new scan reuses the sha1s just saved, so it costs one listing.
        try {
            ScanService::scan($server);
        } catch (ModboardException) {
            // The apply worked; the next scan fills this in.
        }

        $this->activity->log($server, $userId, 'server:modboard.apply', [
            'added' => count($plan['added']), 'changed' => count($plan['changed']), 'removed' => count($plan['removed']),
            'written' => count($written), 'deleted' => count($toDelete), 'forced' => $forced,
        ]);

        return [
            'written' => array_keys($written), 'deleted' => $toDelete,
            'added' => count($plan['added']), 'changed' => count($plan['changed']), 'removed' => count($plan['removed']),
        ];
    }

    // ================================================================== helpers

    /** Mark a job's failure (worker crash, timeout) unless the run already ended. */
    public static function markFailed(Server $server, \Throwable $e): void
    {
        if (in_array(self::progress($server)['state'], ['done', 'failed', 'cancelled'], true)) {
            return;
        }
        $msg = $e instanceof ModboardException ? $e->getMessage() : (string) __('modboard::apply.errors.job_failed');
        self::writeProgress($server, 'failed', ['step' => 'failed', 'secondsLeft' => null, 'error' => $msg]);
    }

    /** @param array<string, mixed> $fields */
    public static function writeProgress(Server $server, string $state, array $fields = []): void
    {
        $prev = self::progress($server);
        // jars stay until the next apply starts (start* pass jars: []), so a failed or finished run still shows them.
        $keep = array_intersect_key($prev, ['mode' => true, 'jars' => true]);
        if ($state === 'failed') {
            $keep['failedAt'] = $prev['step'];
        }
        $p = array_merge(self::blankProgress(), $keep, $fields, ['state' => $state, 'updatedAt' => now()->toIso8601String()]);
        foreach (['message', 'error'] as $k) {
            if ($p[$k] !== null) {
                $p[$k] = (string) $p[$k];
            }
        }
        Cache::put(self::progressKey($server), $p, self::PROGRESS_TTL);
    }

    /** @return array{state: string, secondsLeft: ?int, step: ?string, message: ?string, error: ?string, mode: ?string, updatedAt: ?string} */
    private static function blankProgress(): array
    {
        return ['state' => 'idle', 'secondsLeft' => null, 'step' => null, 'message' => null, 'error' => null, 'mode' => null, 'updatedAt' => null,
            'jars' => [], 'failedAt' => null];
    }

    private static function refuseUnlessStopped(?\App\Enums\ContainerStatus $status): void
    {
        if ($status === null) {
            throw new ApplyException('state_unknown');
        }
        if ($status->value === 'missing') {
            throw new ApplyException('server_missing');
        }
        if (! ServerStatus::isStopped($status)) {
            throw new ApplyException('server_running', ['state' => $status->value]);
        }
    }

    private function lock(Server $server): ?Lock
    {
        $lock = Cache::lock(self::lockKey($server), self::LOCK_SECONDS);

        return $lock->get() ? $lock : null;
    }

    private function cancelled(Server $server, bool $announced): bool
    {
        if ($announced) {
            $this->power->say($server, (string) __('modboard::apply.say.cancelled'));
        }
        self::writeProgress($server, 'cancelled', ['step' => 'cancelled', 'secondsLeft' => null,
            'message' => __('modboard::apply.progress.cancelled')]);

        return true;
    }

    private function waitForStop(Server $server): void
    {
        $limit = max(10, (int) config('modboard.stop_wait_seconds', 120));
        for ($waited = 0; $waited <= $limit; $waited += 2) {
            if (ServerStatus::canApply($server)) {
                return;
            }
            Sleep::sleep(2);
        }
        throw new ApplyException('stop_timeout', ['seconds' => $limit]);
    }

    /** @param array{written: list<string>, deleted: list<string>} $result */
    private static function summary(array $result): string
    {
        return (string) __('modboard::apply.progress.done', ['written' => count($result['written']), 'deleted' => count($result['deleted'])]);
    }
}
