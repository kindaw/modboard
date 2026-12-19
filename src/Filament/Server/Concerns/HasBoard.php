<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Filament\Support\JarUploader;
use Kindaw\Modboard\Services\LinkFetcher;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Jobs\CheckUpdatesJob;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Services\SideResolver;

/**
 * The Mods tab: board, per-mod changes, update check, own jar upload.
 * Permissions: mods.view looks, mods.manage changes (checked in every method).
 */
trait HasBoard
{
    public string $filterQ = '';

    public bool $onlyNotes = false;

    public bool $onlyDisabled = false;

    /** @var array<string, array{versionId: string, version: string, type: string, pinned: bool}> */
    #[Locked]
    public array $updates = [];

    public bool $updatesChecked = false;

    /** Unix time the background update check was asked for; the board polls until its answer is there. */
    #[Locked]
    public ?int $updatesAskedAt = null;

    /** The mod open in the "mod" dialog. */
    #[Locked]
    public string $modKey = '';

    public string $modNote = '';

    /** Own jar's public download link, for the player pack. */
    public string $modLink = '';

    /** Livewire temporary upload (a jar). */
    public $jarFile = null;

    /** A link to a jar (direct, GitHub, Google Drive). */
    public string $jarLink = '';

    private function updatesCacheKey(): string
    {
        return CheckUpdatesJob::key($this->server()->id);
    }

    /**
     * Shows the newer files found by CheckUpdatesJob. The check itself (20-30 s for a big list) runs on the
     * queue, never in this request, so clicks on the page do not wait for it; the board polls this until it is done.
     */
    public function checkUpdates(bool $fresh = false): void
    {
        $this->allow('mods.view');
        if (! $this->configured()) {
            return;
        }
        if ($fresh) {
            Cache::forget($this->updatesCacheKey());
        }
        $found = Cache::get($this->updatesCacheKey());
        if (! is_array($found)) {
            CheckUpdatesJob::dispatch($this->server()->id); // unique per server: polling does not queue more
            $this->updatesAskedAt ??= now()->timestamp;

            return;
        }
        $this->updates = $found;
        $this->updatesChecked = true;
        $this->updatesAskedAt = null;
    }

    public function updateAll(): void
    {
        $this->allow('mods.manage');
        $r = $this->attempt(fn () => app(ModService::class)->updateAll($this->row(), Cache::get($this->updatesCacheKey()), $this->userId()));
        if ($r === null) {
            return;
        }
        Cache::forget($this->updatesCacheKey());
        $this->updates = [];
        $this->notify(__('modboard::ui.board.updated_n', ['count' => count($r['updated'])]));
        foreach ($r['notes'] as $n) {
            $this->notify($n, 'warning');
        }
        foreach ($r['failed'] as $f) {
            $this->notify($f, 'danger');
        }
        $this->checkUpdates();
    }

    public function updateOne(string $key): void
    {
        $this->allow('mods.manage');
        $r = $this->attempt(fn () => app(ModService::class)->update($this->row(), $key, $this->userId()));
        if ($r !== null) {
            Cache::forget($this->updatesCacheKey());
            unset($this->updates[$key]);
            $this->notify(__('modboard::ui.board.updated_one'));
        }
    }

    /** Move a mod to a column (drag and drop, or the select in the mod dialog). "" = automatic. */
    public function setSide(string $key, string $side): void
    {
        $this->allow('mods.manage');
        if ($side !== '' && ! in_array($side, SideResolver::SIDES, true)) {
            return;
        }
        $this->attempt(function () use ($key, $side) {
            $m = Mod::query()->where('server_id', $this->server()->id)->where('key', $key)->first();
            if ($m !== null && $side !== '' && SideResolver::resolve($m->side_provider, $m->side_jar, null)[0] === $side) {
                $side = ''; // that is what it would be anyway: go back to automatic
            }
            app(ModService::class)->setSide($this->row(), $key, $side, $this->userId());
        });
    }

    public function togglePin(string $key): void
    {
        $this->allow('mods.manage');
        $this->attempt(function () use ($key) {
            $m = $this->ownMod($key);
            app(ModService::class)->setPinned($this->row(), $key, ! $m->pinned, $this->userId());
        });
    }

    public function toggleDisabled(string $key): void
    {
        $this->allow('mods.manage');
        $this->attempt(function () use ($key) {
            $m = $this->ownMod($key);
            app(ModService::class)->setDisabled($this->row(), $key, ! $m->disabled, $this->userId());
        });
    }

    public function removeMod(string $key): void
    {
        $this->allow('mods.manage');
        $r = $this->attempt(fn () => app(ModService::class)->remove($this->row(), $key, $this->userId()));
        if ($r !== null) {
            $this->modKey = '';
            Cache::forget($this->updatesCacheKey());
            unset($this->updates[$key]);
            $this->closeModal('mb-mod');
            $this->notify(__('modboard::ui.board.removed', ['title' => $r['removed'][0] ?? $key]));
        }
    }

    public function openMod(string $key): void
    {
        $this->allow('mods.view');
        $m = $this->ownMod($key);
        $this->modKey = $m->key;
        $this->modNote = $m->noteText();
        $this->modLink = (string) $m->file_url;
        $this->openModal('mb-mod');
    }

    /**
     * Own jar: set the public link players' packwiz downloads it from. The link is fetched once
     * (same public-https checks as "add from link") and must give this exact jar, else every sync would fail its hash.
     */
    public function saveLink(): void
    {
        $this->allow('mods.manage');
        $this->validate(['modLink' => ['nullable', 'string', 'max:2000']]);
        $m = $this->ownMod($this->modKey);
        $url = trim($this->modLink) === '' ? '' : LinkFetcher::direct($this->modLink);
        $ok = $this->attempt(function () use ($m, $url) {
            if ($url !== '') {
                $f = app(LinkFetcher::class)->fetch($url);
                try {
                    if (! hash_equals(strtolower((string) $m->sha1), (string) sha1_file($f['path']))) {
                        throw new ModboardException('link_mismatch');
                    }
                } finally {
                    File::delete($f['path']);
                }
            }
            app(ModService::class)->setFileUrl($this->row(), $m->key, $url, $this->userId());

            return true;
        });
        if ($ok !== null) {
            $this->modLink = $url;
            $this->notify(__($url === '' ? 'modboard::ui.board.link_cleared' : 'modboard::ui.board.link_saved'));
        }
    }

    public function saveNote(): void
    {
        $this->allow('mods.manage');
        $this->attempt(fn () => app(ModService::class)->setNote($this->row(), $this->modKey, $this->modNote, $this->userId()));
        $this->notify(__('modboard::ui.board.note_saved'));
    }

    /** Own jar: validated, stored in the jar cache and added as a local mod. Applied to the server on Apply. */
    /** Picking a file adds it as soon as the upload finishes (no extra button), like "add from link". */
    public function updatedJarFile(): void
    {
        $this->uploadJar();
    }

    public function uploadJar(): void
    {
        $this->allow('mods.manage');
        $this->validate(['jarFile' => ['required', 'file', 'max:'.(int) (config('modboard.jar.max_upload_bytes', 256 * 1024 * 1024) / 1024)]]);
        $file = $this->jarFile;
        $r = $this->attempt(fn () => app(JarUploader::class)->add($this->row(), $file->getRealPath(), $file->getClientOriginalName(), $this->userId()));
        $file->delete();
        $this->jarFile = null;
        if ($r !== null) {
            $this->closeModal('mb-upload');
            $this->notify(__('modboard::ui.board.uploaded', ['title' => $r['title']]));
            if ($r['wrongLoader']) {
                $this->notify(__('modboard::ui.board.wrong_loader', ['loader' => (string) $this->row()->loader]), 'warning');
            }
        }
    }

    /** Jar from a link: downloaded to a temp file, then the same path as an upload. */
    public function addFromLink(): void
    {
        $this->allow('mods.manage');
        $this->validate(['jarLink' => ['required', 'string', 'max:2000']]);
        $r = $this->attempt(function () {
            $f = app(LinkFetcher::class)->fetch($this->jarLink);
            try {
                return app(JarUploader::class)->add($this->row(), $f['path'], $f['name'], $this->userId());
            } finally {
                File::delete($f['path']);
            }
        });
        if ($r !== null) {
            $this->jarLink = '';
            $this->closeModal('mb-upload');
            $this->notify(__('modboard::ui.board.uploaded', ['title' => $r['title']]));
            if ($r['wrongLoader']) {
                $this->notify(__('modboard::ui.board.wrong_loader', ['loader' => (string) $this->row()->loader]), 'warning');
            }
        }
    }

    private function ownMod(string $key): Mod
    {
        $m = Mod::query()->where('server_id', $this->server()->id)->where('key', $key)->first();
        abort_if($m === null, 404);

        return $m;
    }

    /** @return array<string, mixed> */
    protected function boardData(): array
    {
        $mods = Mod::query()->where('server_id', $this->server()->id)->get();

        return \Kindaw\Modboard\Filament\Support\Board::build($mods, $this->updates, [
            'q' => $this->filterQ, 'notes' => $this->onlyNotes, 'disabled' => $this->onlyDisabled,
        ]);
    }
}
