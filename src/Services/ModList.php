<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * One server's mod list, loaded into memory, changed, then saved in one go.
 */
class ModList
{
    /** @var array<string, Mod> by key */
    public array $mods = [];

    /** @var array<string, Mod> removed since load, by key */
    private array $deleted = [];

    /** @param iterable<Mod> $mods */
    public function __construct(public readonly ServerSettings $server, iterable $mods = [])
    {
        foreach ($mods as $m) {
            $this->mods[$m->key] = $m;
        }
    }

    public static function load(ServerSettings $server): self
    {
        if (! in_array($server->loader, ServerSettings::LOADERS, true) || ! $server->mc) {
            throw new ModboardException('server_not_set_up');
        }

        return new self($server, Mod::query()->where('server_id', $server->server_id)->orderBy('id')->get());
    }

    public function serverId(): int
    {
        return (int) $this->server->server_id;
    }

    public function loader(): string
    {
        return (string) $this->server->loader;
    }

    public function mc(): string
    {
        return (string) $this->server->mc;
    }

    public function has(string $key): bool
    {
        return isset($this->mods[$key]);
    }

    public function get(string $key): ?Mod
    {
        return $this->mods[$key] ?? null;
    }

    public function find(string $key): Mod
    {
        return $this->mods[$key] ?? throw new ModboardException('not_in_list');
    }

    public function put(Mod $m): void
    {
        $m->server_id = $this->serverId();
        $old = $this->deleted[$m->key] ?? null;
        if ($old !== null) {
            unset($this->deleted[$m->key]);
            if ($old !== $m && $old->exists) {
                // Re-added in the same change: reuse the row.
                $m->id = $old->id;
                $m->exists = true;
            }
        }
        $this->mods[$m->key] = $m;
    }

    public function remove(string $key): void
    {
        if (isset($this->mods[$key])) {
            $this->deleted[$key] = $this->mods[$key];
            unset($this->mods[$key]);
        }
    }

    /**
     * Remove dependencies nothing needs any more. Returns their titles.
     *
     * @return list<string>
     */
    public function dropOrphans(): array
    {
        $gone = [];
        do {
            $changed = false;
            $needed = [];
            foreach ($this->mods as $m) {
                foreach ($m->deps ?? [] as $d) {
                    $needed[$d] = true;
                }
            }
            foreach ($this->mods as $k => $m) {
                if ($m->is_dep && ! isset($needed[$k])) {
                    $gone[] = $m->title;
                    $this->remove($k);
                    $changed = true;
                }
            }
        } while ($changed);

        return $gone;
    }

    /** Write all changes. Call inside a transaction. */
    public function save(): void
    {
        foreach ($this->deleted as $m) {
            if ($m->exists) {
                $m->delete();
            }
        }
        $this->deleted = [];
        foreach ($this->mods as $m) {
            if (! $m->exists || $m->isDirty()) {
                $m->save();
            }
        }
    }

    /** @return list<string> */
    public function slugs(?string $exceptKey = null): array
    {
        $out = [];
        foreach ($this->mods as $k => $m) {
            if ($k !== $exceptKey && $m->slug) {
                $out[] = $m->slug;
            }
        }

        return $out;
    }
}
