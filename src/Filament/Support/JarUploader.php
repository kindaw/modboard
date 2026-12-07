<?php

namespace Kindaw\Modboard\Filament\Support;

use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Jar;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\JarInspector;
use Kindaw\Modboard\Services\ModList;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Support\Slug;

/**
 * "Upload jar": put your own jar into the list as a local mod (key local:<sha1>).
 * The jar goes to the local cache (storage/app/modboard/cache/<sha1>.jar); Apply writes it to the
 * server from there (streamed). Only the metadata entries are read from the jar (JarInspector).
 */
class JarUploader
{
    public function __construct(private readonly JarInspector $inspector, private readonly ModService $mods) {}

    /**
     * @return array{title: string, wrongLoader: bool}
     *
     * @throws ModboardException
     */
    public function add(ServerSettings $server, string $tmpPath, string $originalName, ?int $userId = null): array
    {
        $name = self::safeName($originalName);
        $max = (int) config('modboard.jar.max_upload_bytes', 256 * 1024 * 1024);
        $size = (int) @filesize($tmpPath);
        if ($size <= 0 || $size > $max) {
            throw new ModboardException('jar_invalid', ['name' => $name]);
        }
        $info = $this->inspector->inspect($tmpPath, (string) $server->loader); // throws if not a zip
        $sha1 = sha1_file($tmpPath);
        if ($sha1 === false) {
            throw new ModboardException('jar_unreadable', ['name' => $name]);
        }

        return $this->mods->locked($server, function () use ($server, $tmpPath, $name, $info, $sha1, $size, $userId) {
            $list = ModList::load($server);
            $key = 'local:'.$sha1;
            if ($list->has($key)) {
                throw new ModboardException('already_in_list', ['title' => $list->get($key)->title, 'other' => $list->get($key)->title,
                    'where' => __('modboard::strings.source.local')]);
            }
            foreach ($list->mods as $other) {
                if ($other->filename === $name || $other->sha1 === $sha1) {
                    throw new ModboardException('already_in_list', ['title' => $name, 'other' => $other->title,
                        'where' => __('modboard::strings.source.'.$other->src)]);
                }
            }
            $dir = storage_path('app/'.trim((string) config('modboard.cache_path', 'modboard/cache'), '/'));
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new ModboardException('jar_unreadable', ['name' => $name]);
            }
            $dest = $dir.'/'.$sha1.'.jar';
            if (! is_file($dest) && ! copy($tmpPath, $dest)) {
                throw new ModboardException('jar_unreadable', ['name' => $name]);
            }
            Jar::query()->updateOrCreate(['sha1' => $sha1], [
                'size' => $size, 'path' => trim((string) config('modboard.cache_path', 'modboard/cache'), '/').'/'.$sha1.'.jar', 'source_url' => null, 'last_used_at' => now(),
            ]);
            $title = trim((string) ($info['name'] ?? '')) !== '' ? (string) $info['name'] : preg_replace('/\.jar$/i', '', $name);
            $m = new Mod([
                'key' => $key, 'src' => 'local', 'remote_id' => $sha1,
                'slug' => Slug::unique(Slug::slugify($title) ?: 'jar', $list->slugs()),
                'title' => mb_substr($title, 0, 200), 'icon' => null, 'url' => null,
                'version_id' => $sha1, 'version' => mb_substr((string) ($info['version'] ?? '') ?: '?', 0, 100),
                'filename' => $name, 'file_url' => null, 'sha1' => $sha1, 'size' => $size, 'type' => 'release',
                'manual' => true, 'deps' => [], 'opt_deps' => [], 'is_dep' => false, 'pinned' => false, 'disabled' => false,
                'side_provider' => null, 'side_jar' => $info['side'] ?? null, 'side_override' => null,
            ]);
            $list->put($m);
            $this->mods->commit($list, (string) __('modboard::ui.history.upload', ['title' => $title]), $userId);

            return ['title' => $title, 'wrongLoader' => JarInspector::wrongLoader($info, (string) $server->loader)];
        });
    }

    /** A file name that is safe to write to mods/: base name only, letters, digits and . _ + - , ends in .jar. */
    public static function safeName(string $original): string
    {
        $base = basename(str_replace('\\', '/', $original));
        $base = (string) preg_replace('/[^A-Za-z0-9._+\-]/', '_', $base);
        $base = ltrim($base, '.');
        if (! preg_match('/\.jar$/i', $base)) {
            throw new ModboardException('jar_invalid', ['name' => $base !== '' ? $base : 'file']);
        }

        return strlen($base) > 120 ? substr($base, 0, 116).'.jar' : $base;
    }
}
