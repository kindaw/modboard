<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Kindaw\Modboard\Filament\Support\ModSearch;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\Snapshot;
use Kindaw\Modboard\Services\DependencyPlanner;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Services\Snapshots;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Browse (two looks, one behaviour) and the Download popup. Browsing needs mods.view;
 * adding or changing a version needs mods.manage.
 */
trait HasBrowse
{
    public string $bSrc = 'mr';

    public string $bQ = '';

    public string $bSort = 'relevance';

    public string $bSide = 'any';

    public string $bCategory = '';

    public bool $bHide = false;

    public int $bPage = 1;

    public int $bPer = 20;

    /** @var list<array> */
    #[Locked]
    public array $bHits = [];

    #[Locked]
    public int $bTotal = 0;

    #[Locked]
    public int $bPages = 1;

    #[Locked]
    public ?string $bError = null;

    /** False until the first search after opening Browse: the view shows the skeleton and starts it with wire:init. */
    #[Locked]
    public bool $bReady = false;

    // Download popup. $dl is the DependencyPlanner result; the user's choices are the other properties.

    /** @var array<string, mixed> */
    #[Locked]
    public array $dl = [];

    #[Locked]
    public string $dlMode = 'add';

    /** Mod being changed in "change version" mode. */
    #[Locked]
    public string $dlKey = '';

    public string $dlVersionId = '';

    public bool $dlPin = false;

    /** Show only release versions in the version list (a beta or alpha already picked stays picked). */
    public bool $dlReleaseOnly = false;

    /** @var list<string> required dependency keys that are still ticked (the unticked ones are skipped) */
    public array $dlRequired = [];

    /** @var list<string> optional dependency keys the user ticked */
    public array $dlOptional = [];

    /**
     * Versions for other Minecraft versions, loaded when the user presses the row at the bottom of the version list.
     *
     * @var list<array<string, mixed>>
     */
    #[Locked]
    public array $dlMore = [];

    #[Locked]
    public bool $dlMoreLoaded = false;

    /** @var array<string, mixed> author, downloads, follows, categories, side of the mod, taken from the search result it was opened from */
    #[Locked]
    public array $dlInfo = [];


    public function openBrowse(): void
    {
        $this->allow('mods.view');
        $this->screen = 'browse';
        $this->bPage = 1;
        $this->bHits = [];
        $this->bReady = false; // open at once with the skeleton; the view runs the first search
    }

    /** Any filter change searches again from page 1. */
    public function updated(string $property): void
    {
        if (in_array($property, ['bSrc', 'bQ', 'bSort', 'bSide', 'bCategory', 'bHide', 'bPer'], true)) {
            $this->bPage = 1;
            $this->runSearch();
        } elseif ($property === 'bPage') {
            $this->runSearch();
        } elseif ($property === 'dlVersionId' && $this->dl) {
            $this->replan($this->dlVersionId);
        } elseif ($property === 'dlPin' && ! $this->dlPin && $this->dlNotForThisMc()) {
            $this->dlPin = true; // a file for another Minecraft version stays pinned
        }
    }

    public function goToPage(int $page): void
    {
        $this->bPage = max(1, min($page, max(1, $this->bPages)));
        $this->runSearch();
    }

    public function runSearch(): void
    {
        $this->allow('mods.view');
        $this->bReady = true;
        if (! $this->configured()) {
            return;
        }
        $this->bError = null;
        if ($this->bSrc === 'cf' && ! app(ModSearch::class)->cfAvailable()) {
            // No key: CurseForge stays selectable, but nothing is searched. The view disables the box and says why.
            [$this->bHits, $this->bTotal, $this->bPages, $this->bPage] = [[], 0, 1, 1];

            return;
        }
        try {
            $r = app(ModSearch::class)->search($this->row(), [
                'src' => $this->bSrc, 'q' => $this->bQ, 'sort' => $this->bSort, 'side' => $this->bSide,
                'category' => $this->bCategory, 'page' => $this->bPage, 'per' => $this->bPer,
            ]);
        } catch (\Kindaw\Modboard\Exceptions\ModboardException $e) {
            $this->bHits = [];
            $this->bTotal = 0;
            $this->bError = $e->getMessage();

            return;
        }
        $have = Mod::query()->where('server_id', $this->server()->id)->pluck('key')->all();
        $have = array_flip($have);
        $hits = [];
        foreach ($r['hits'] as $h) {
            $h['inList'] = isset($have[$h['key']]);
            if ($this->bHide && $h['inList']) {
                continue;
            }
            $hits[] = $h;
        }
        [$this->bHits, $this->bTotal, $this->bPages, $this->bPage] = [$hits, $r['total'], $r['pages'], $r['page']];
    }

    public function openDownload(string $src, string $id): void
    {
        $this->allow('mods.manage');
        if (! in_array($src, ['mr', 'cf'], true)) {
            return;
        }
        $this->dlMode = 'add';
        $this->dlKey = '';
        $this->resetMore();
        $plan = $this->attempt(fn () => app(DependencyPlanner::class)->plan($this->row(), $src, $id));
        if ($plan === null) {
            return;
        }
        $this->fillPlan($plan);
        $this->dlInfo = $this->hitInfo($src.':'.$id);
        $this->openModal('mb-download');
    }

    /** Pick another version of a mod already in the list (the "Version" button in the mod dialog). */
    public function openChangeVersion(string $key): void
    {
        $this->allow('mods.manage');
        $m = $this->ownMod($key);
        if ($m->src === 'local') {
            $this->notify(__('modboard::strings.errors.local_version'), 'danger');

            return;
        }
        $plan = $this->attempt(fn () => app(DependencyPlanner::class)->plan($this->row(), $m->src, $m->remote_id, $m->version_id));
        if ($plan === null) {
            return;
        }
        $this->dlMode = 'change';
        $this->dlKey = $m->key;
        $this->resetMore();
        $this->fillPlan($plan);
        $this->dlInfo = $this->hitInfo($m->key);
        $this->dlPin = true;
        $this->closeModal('mb-mod');
        $this->openModal('mb-download');
    }

    private function replan(string $versionId): void
    {
        $this->allow('mods.manage');
        $src = (string) ($this->dl['src'] ?? '');
        $id = (string) ($this->dl['id'] ?? '');
        $plan = $this->attempt(fn () => app(DependencyPlanner::class)->plan($this->row(), $src, $id, $versionId));
        if ($plan !== null) {
            $keepPin = $this->dlPin;
            $this->fillPlan($plan);
            $this->dlPin = $keepPin || $plan['versionId'] !== $plan['defaultVersionId'] || $this->dlNotForThisMc();
        }
    }

    /** The row at the bottom of the version list: every file of the mod for this loader on any Minecraft version. One request. */
    public function loadAllVersions(): void
    {
        $this->allow('mods.manage');
        if (! $this->dl || $this->dlMoreLoaded) {
            return;
        }
        $more = $this->attempt(fn () => app(DependencyPlanner::class)->otherVersions($this->row(), (string) $this->dl['src'], (string) $this->dl['id']));
        if ($more !== null) {
            $this->dlMore = $more;
            $this->dlMoreLoaded = true;
        }
    }

    /** Is the picked version one that is not built for this server's Minecraft version? */
    public function dlNotForThisMc(): bool
    {
        foreach ((array) ($this->dl['versions'] ?? []) as $v) {
            if ($v['versionId'] === $this->dlVersionId) {
                return ! $v['fits'];
            }
        }
        foreach ($this->dlMore as $v) {
            if ($v['versionId'] === $this->dlVersionId) {
                return ! $v['fits'];
            }
        }

        return false;
    }

    private function resetMore(): void
    {
        $this->dlMore = [];
        $this->dlMoreLoaded = false;
        $this->dlInfo = [];
    }

    /** @return array<string, mixed> */
    private function hitInfo(string $key): array
    {
        foreach ($this->bHits as $h) {
            if (($h['key'] ?? '') === $key) {
                return array_intersect_key($h, array_flip(['author', 'downloads', 'follows', 'categories', 'side']));
            }
        }

        return [];
    }

    /** @param  array<string, mixed>  $plan */
    private function fillPlan(array $plan): void
    {
        $this->dl = $plan;
        $this->dlVersionId = (string) $plan['versionId'];
        $this->dlPin = false;
        $this->dlRequired = array_column((array) $plan['required'], 'key');
        $this->dlOptional = [];
    }

    /** Add the mod (or change its version) with the dependencies the user kept ticked. */
    public function confirmDownload(): void
    {
        $this->allow('mods.manage');
        if (! $this->dl) {
            return;
        }
        $src = (string) $this->dl['src'];
        $id = (string) $this->dl['id'];
        $versions = array_column((array) $this->dl['versions'], 'versionId');
        if (! in_array($this->dlVersionId, $versions, true)) {
            return;
        }
        if ($this->dlNotForThisMc()) {
            $this->dlPin = true;
        }
        // Only keys the plan listed can be skipped or added.
        $skip = array_values(array_diff(array_column((array) $this->dl['required'], 'key'), $this->dlRequired));
        $optional = array_values(array_intersect($this->dlOptional, array_column((array) $this->dl['optional'], 'key')));
        $service = app(ModService::class);

        if ($this->dlMode === 'change') {
            $key = $this->dlKey;
            $r = $this->attempt(fn () => $service->setVersion($this->row(), $key, $this->dlVersionId, $this->dlPin, $this->userId()));
            if ($r !== null) {
                $this->closeModal('mb-download');
                $this->dl = [];
                $this->notify(__('modboard::ui.board.version_changed'));
                if ($r['added'] || $r['removed'] || $r['nofile']) {
                    $this->notify(ModService::depChangeText($r), 'warning');
                }
            }

            return;
        }

        $before = Snapshot::query()->where('server_id', $this->server()->id)->max('id');
        $r = $this->attempt(fn () => $service->add($this->row(), $src, $id, $this->dlVersionId, $this->dlPin, $skip, $optional, $this->userId()));
        if ($r === null) {
            return;
        }
        $this->closeDownload();
        $n = Notification::make()->success()->title(__('modboard::ui.download.added_to', ['server' => $this->server()->name]))
            ->body(implode(', ', array_values($r['added'])).'. '.__('modboard::ui.download.done_text'));
        if ($before) {
            $n->actions([Action::make('undo')->label(__('modboard::ui.download.undo'))->button()->color('gray')
                ->dispatch('mb-undo-add', ['to' => (int) $before])->close()]);
        }
        $n->send();
        foreach ($r['warn'] as $w) {
            $this->notify($w, 'warning');
        }
        $this->runSearch();
    }

    /** Undo an add (the notification's Undo button): go back to the history entry from before it, like a History rollback. */
    #[On('mb-undo-add')]
    public function undoAdd(int $to): void
    {
        $this->allow('mods.manage');
        if ($this->attempt(fn () => app(Snapshots::class)->rollback((int) $this->server()->id, $to, $this->userId())) !== null) {
            $this->notify(__('modboard::ui.download.undone'));
        }
        $this->runSearch();
    }

    public function closeDownload(): void
    {
        $this->dl = [];
        $this->resetMore();
        $this->closeModal('mb-download');
    }
}
