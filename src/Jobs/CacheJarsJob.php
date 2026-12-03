<?php

namespace Kindaw\Modboard\Jobs;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\JarCache;
use Kindaw\Modboard\Services\JarInspector;
use Kindaw\Modboard\Services\ModService;

/**
 * Download the list's mod site jars into the JarCache (checked by sha1) and read their side from inside
 * the jar (mm_mods.side_jar), like the standalone app's "Checking jars". Mods whose side_jar is already
 * known, own jars and mods without a download URL are skipped. Mods added while it runs are picked up.
 * No snapshot: this only fills in detected data.
 */
class CacheJarsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function __construct(public Server $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server->id;
    }

    public function handle(JarCache $cache, JarInspector $inspector, ModService $mods): void
    {
        $settings = ServerSettings::query()->where('server_id', $this->server->id)->first();
        if ($settings === null || ! $settings->loader) {
            return;
        }
        $tried = [];
        while (true) {
            $todo = Mod::query()->where('server_id', $this->server->id)->whereIn('src', ['mr', 'cf'])
                ->whereNull('side_jar')->whereNotNull('file_url')->orderBy('id')->get()
                ->filter(fn (Mod $m) => ! isset($tried[$m->key.'@'.$m->sha1]));
            if ($todo->isEmpty()) {
                return;
            }
            foreach ($todo as $m) {
                $tried[$m->key.'@'.$m->sha1] = true;
                try {
                    $path = $cache->fetch((string) $m->file_url, (string) $m->sha1, $m->title);
                } catch (ModboardException $e) {
                    report($e);

                    continue; // download problem: left unknown, tried again by the next run
                }
                try {
                    $info = $inspector->inspect($path, (string) $settings->loader);
                    $side = is_array($info['side'] ?? null) ? $info['side'] : ['error' => (string) __('modboard::apply.adopt.no_metadata')];
                } catch (ModboardException $e) {
                    $side = ['error' => $e->getMessage()];
                }
                $mods->locked($settings, function () use ($m, $side) {
                    $now = Mod::query()->whereKey($m->id)->first();
                    if ($now !== null && $now->sha1 === $m->sha1 && $now->side_jar === null) {
                        $now->side_jar = $side;
                        $now->save();
                    }
                });
            }
        }
    }
}
