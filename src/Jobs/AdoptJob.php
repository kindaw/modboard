<?php

namespace Kindaw\Modboard\Jobs;

use Illuminate\Support\Facades\File;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Exceptions\ApplyException;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\ApplyService;
use Kindaw\Modboard\Services\Identifier;
use Kindaw\Modboard\Services\JarCache;
use Kindaw\Modboard\Services\JarInspector;
use Kindaw\Modboard\Services\ModList;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Services\ScanService;
use Kindaw\Modboard\Services\ServerFiles;
use Kindaw\Modboard\Support\Slug;

/**
 * Adopt jars that were added by hand, one after another under one lock (🟪): copy it from the server, look it up by sha1 on Modrinth, then
 * by fingerprint on CurseForge, and add it to the list as a PINNED entry (a Modrinth/CurseForge mod with
 * its required dependencies, or an own "local" jar), so Update all leaves it alone until the user unpins it. The file name on the server is kept, and the file
 * counts as applied, so the next Apply leaves it alone. The jar is kept in the JarCache.
 *
 * The outcome is in AdoptJob::result($server).
 */
class AdoptJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    /** @param ?list<string> $filenames null = rescan mods/ first, then adopt every hand-added jar */
    public function __construct(public Server $server, public ?array $filenames, public int $userId) {}

    public function handle(ServerFiles $files, JarCache $cache, Identifier $identifier, ModService $mods, JarInspector $inspector): void
    {
        $server = $this->server;
        self::putResult($server, ['state' => 'running']);
        $lock = Cache::lock(ApplyService::lockKey($server), 900);
        $locked = false;
        $failed = [];
        $warn = [];
        try {
            $settings = ServerSettings::query()->where('server_id', $server->id)->first();
            if ($settings === null || ! in_array($settings->loader, ServerSettings::LOADERS, true) || ! $settings->mc) {
                throw new ModboardException('server_not_set_up');
            }
            // Not while an apply changes the files and mm_server_state.applied.
            try {
                $locked = (bool) $lock->block(30);
            } catch (LockTimeoutException) {
                throw new ApplyException('busy');
            }
            if ($this->filenames === null) {
                ScanService::scan($server);
            }
            $names = $this->filenames ?? array_column(ScanService::plan($server)['purple'], 'filename');
            foreach (array_values($names) as $i => $filename) {
                self::putResult($server, ['state' => 'running', 'filename' => $filename, 'done' => $i, 'total' => count($names), 'failed' => $failed]);
                try {
                    $warn = array_merge($warn, $this->adoptOne($server, $settings, (string) $filename, $files, $cache, $identifier, $mods, $inspector));
                } catch (ModboardException $e) {
                    $failed[] = ['filename' => $filename, 'error' => $e->getMessage()];
                } catch (\Throwable $e) {
                    // One bad jar must not stop the rest of the batch.
                    report($e);
                    $failed[] = ['filename' => $filename, 'error' => (string) __('modboard::apply.errors.job_failed')];
                }
            }
            self::putResult($server, ['state' => 'done', 'done' => count($names) - count($failed), 'total' => count($names), 'failed' => $failed, 'warn' => $warn]);
        } catch (ModboardException $e) {
            self::putResult($server, ['state' => 'failed', 'failed' => $failed, 'error' => $e->getMessage()]);
        } finally {
            if ($locked) {
                $lock->release();
            }
        }
    }

    /** @return list<string> warnings */
    private function adoptOne(Server $server, ServerSettings $settings, string $filename, ServerFiles $files, JarCache $cache, Identifier $identifier, ModService $mods, JarInspector $inspector): array
    {
        $name = ServerFiles::name($filename);
        $tmp = $files->readJarToTemp($server, $name);
        try {
            $sha1 = (string) sha1_file($tmp);
            $size = (int) filesize($tmp);
            $inspector->inspect($tmp); // throws jar_invalid for anything that is not a jar
            $cache->put($tmp);
        } finally {
            File::delete($tmp);
        }
        $ident = $identifier->identify([['name' => $name, 'sha1' => $sha1, 'path' => $cache->path($sha1)]],
            (string) $settings->loader)[$sha1];

        [$mod, $report] = $mods->locked($settings, function () use ($mods, $ident, $name, $sha1, $size, $settings) {
            $list = ModList::load($settings);
            $report = ModService::emptyReport();
            if (in_array($ident['kind'], ['mr', 'cf'], true)) {
                $v = $ident['version'];
                $seen = [];
                // Adopted mods are pinned (Update all skips them); an entry already in the list keeps the user's choice.
                $pinned = ($list->get($v->src.':'.$v->projectId)?->pinned) ?? true;
                $key = $mods->install($list, $v->src, $v->projectId, $v->versionId, false, (bool) $pinned, $seen, $report);
                $m = $list->find($key);
                $m->filename = $name; // keep the server's file name, so the jar is not written again
                $m->is_dep = false;
                $m->side_jar = self::jarSide($ident['info']);
            } else {
                $m = self::localMod($list, $name, $sha1, $size, $ident['info']);
                $list->put($m);
            }
            if (JarInspector::wrongLoader($ident['info'], $list->loader())) {
                $report['warn'][] = (string) __('modboard::apply.adopt.wrong_loader',
                    ['name' => $name, 'jar' => $ident['info']['loader'], 'loader' => $list->loader()]);
            }
            $mods->commit($list, (string) __('modboard::apply.history.adopt', ['name' => $name]), $this->userId);

            return [$m, $report];
        });

        $state = ScanService::state($server);
        $applied = $state->applied ?? [];
        $applied[$name] = ['key' => $mod->key, 'sha1' => $sha1, 'size' => $size, 'version' => $mod->version, 'title' => $mod->title];
        $state->applied = $applied;
        $state->remove_on_apply = array_values(array_diff($state->remove_on_apply ?? [], [$name]));
        $state->save();

        return $report['warn'];
    }

    public function failed(?\Throwable $e): void
    {
        self::putResult($this->server, ['state' => 'failed',
            'error' => $e instanceof ModboardException ? $e->getMessage() : (string) __('modboard::apply.errors.job_failed')]);
    }

    /**
     * @return array{state: string, filename: ?string, done: int, total: int, failed: list<array{filename: string, error: string}>, warn: list<string>, error: ?string, at: ?string}
     *         state is idle|running|done|failed; filename is the jar being looked up
     */
    public static function result(Server $server): array
    {
        $r = Cache::get('modboard:adopt:'.$server->id);

        return array_merge(self::blank(), is_array($r) ? $r : []);
    }

    /** An own jar as a list entry (key local:<mod id or file name>), like the standalone app. */
    public static function localMod(ModList $list, string $name, string $sha1, int $size, array $info): Mod
    {
        $stem = substr($name, 0, -4);
        $base = ($info['modId'] ?? null) ?: ((string) preg_replace('/[-_ ]?v?\d.*$/', '', $stem) ?: $stem);
        $id = Slug::slugify($base);
        $prev = null;
        foreach ($list->mods as $m) {
            if ($m->src === 'local' && $m->remote_id === $id) {
                $prev = $m;
                break;
            }
        }
        $key = $prev?->key ?? 'local:'.$id;
        $m = $prev ?? $list->get($key) ?? new Mod(['key' => $key]);
        $m->fill([
            'src' => 'local',
            'remote_id' => $id,
            'slug' => $m->slug ?: Slug::unique($base, $list->slugs($key)),
            'title' => mb_substr((string) (($info['name'] ?? null) ?: $base), 0, 200),
            'icon' => null,
            'url' => null,
            'version_id' => strtolower($sha1),
            'version' => mb_substr((string) (($info['version'] ?? null) ?: '?'), 0, 100),
            'filename' => $name,
            'file_url' => null,
            'sha1' => strtolower($sha1),
            'size' => $size,
            'type' => 'release',
            'released_at' => null,
            'manual' => false,
            'deps' => [],
            'opt_deps' => [],
            'is_dep' => false,
            'pinned' => true, // an own jar only changes by uploading another one
            'disabled' => (bool) ($m->disabled ?? false),
            'side_provider' => null,
            'side_jar' => self::jarSide($info),
            'side_override' => $m->side_override,
        ]);

        return $m;
    }

    /** @return array{side?: string, conf?: string, ev?: string, error?: string} */
    private static function jarSide(array $info): array
    {
        return is_array($info['side'] ?? null) ? $info['side'] : ['error' => (string) __('modboard::apply.adopt.no_metadata')];
    }

    private static function blank(): array
    {
        return ['state' => 'idle', 'filename' => null, 'done' => 0, 'total' => 0, 'failed' => [], 'warn' => [], 'error' => null, 'at' => null];
    }

    /** @param array<string, mixed> $r */
    public static function putResult(Server $server, array $r): void
    {
        Cache::put('modboard:adopt:'.$server->id, array_merge(self::blank(), $r, ['at' => now()->toIso8601String()]), 86400);
    }
}
