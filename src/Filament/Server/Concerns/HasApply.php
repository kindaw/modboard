<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Kindaw\Modboard\Filament\Support\ApplyBridge;
use Livewire\Attributes\Locked;

/**
 * The Apply tab: the diff, Apply, Force apply, Rescan, Adopt, Sync from folder, Cancel.
 * mods.view sees the diff and rescans; mods.manage handles hand-added jars;
 * mods.apply applies; Force apply also needs control.stop and control.start.
 */
trait HasApply
{
    /** warn = chat countdown first, now = stop at once. */
    public string $forceMode = 'warn';

    /** Unix time of the last Rescan click, to show "scanning..." until the scan result is newer. */
    #[Locked]
    public ?int $scanRequestedAt = null;

    public function rescan(): void
    {
        $this->allow('mods.view');
        ApplyBridge::rescan($this->server(), $this->actor());
        $this->scanRequestedAt = now()->timestamp;
        $this->notify(__('modboard::ui.apply.scan_started'));
    }

    public function apply(): void
    {
        $this->allow('mods.apply');
        $server = $this->server();
        if (ApplyBridge::isBusy(ApplyBridge::progress($server))) {
            return;
        }
        if (! ApplyBridge::canApply($server)) {
            $this->notify(__('modboard::ui.apply.not_stopped'), 'danger');

            return;
        }
        if ($this->attempt(fn () => ApplyBridge::apply($server, $this->actor()) ?? true) !== null) {
            $this->notify(__('modboard::ui.apply.started'));
        }
    }

    public function forceApply(): void
    {
        $this->allow('mods.apply', 'control.stop', 'control.start');
        $server = $this->server();
        if (ApplyBridge::isBusy(ApplyBridge::progress($server))) {
            return;
        }
        $mode = $this->forceMode === 'now' ? 'now' : 'warn';
        if ($this->attempt(fn () => ApplyBridge::forceApply($server, $this->actor(), $mode) ?? true) !== null) {
            $this->closeModal('mb-force');
            $this->notify(__('modboard::ui.apply.started'));
        }
    }

    public function cancelApply(): void
    {
        $this->allow('mods.apply');
        if (ApplyBridge::cancel($this->server(), $this->actor())) {
            $this->notify(__('modboard::ui.apply.cancel_asked'), 'warning');
        } else {
            $this->notify(__('modboard::ui.apply.cancel_too_late'), 'danger');
        }
    }

    /** Look the hand-added jar up and put it in the list. */
    public function adopt(string $filename): void
    {
        $this->allow('mods.manage');
        if (! $this->isListedJar($filename)) {
            return;
        }
        ApplyBridge::adopt($this->server(), [$filename], $this->actor());
        $this->notify(__('modboard::ui.apply.adopt_started', ['file' => $filename]));
    }

    public function adoptAll(): void
    {
        $this->allow('mods.manage');
        $names = array_map(fn ($p) => (string) $p['filename'], ApplyBridge::plan($this->server())['purple']);
        if ($names) {
            ApplyBridge::adopt($this->server(), $names, $this->actor());
        }
        $this->notify(__('modboard::ui.apply.adopt_all_started'));
    }

    /** Rescan mods/ and adopt every jar not in the list, so the board matches the folder. */
    public function syncFolder(): void
    {
        $this->allow('mods.manage');
        ApplyBridge::adopt($this->server(), null, $this->actor());
        $this->notify(__('modboard::ui.apply.sync_started'));
    }

    public function removeOnApply(string $filename, bool $on = true): void
    {
        $this->allow('mods.manage');
        if (! $this->isListedJar($filename, true)) {
            return;
        }
        $on ? ApplyBridge::markRemove($this->server(), $filename, $this->actor()) : ApplyBridge::unmarkRemove($this->server(), $filename, $this->actor());
    }

    public function ignoreJar(string $sha1): void
    {
        $this->allow('mods.manage');
        if (preg_match('/^[a-f0-9]{40}$/i', $sha1) === 1) {
            ApplyBridge::ignore($this->server(), $sha1, $this->actor());
        }
    }

    /** Only file names the planner itself listed (hand-added or marked) can be acted on. */
    private function isListedJar(string $filename, bool $orMarked = false): bool
    {
        $plan = ApplyBridge::plan($this->server());
        foreach ($plan['purple'] as $p) {
            if (($p['filename'] ?? null) === $filename) {
                return true;
            }
        }
        if ($orMarked) {
            foreach ($plan['removed'] as $r) {
                if (($r['why'] ?? '') === 'by_hand' && ($r['filename'] ?? null) === $filename) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    protected function applyData(): array
    {
        $server = $this->server();
        $progress = ApplyBridge::progress($server);
        $state = ApplyBridge::state($server);
        $scanning = $this->scanRequestedAt !== null
            && ($state->scanned_at === null || $state->scanned_at->timestamp < $this->scanRequestedAt)
            && now()->timestamp - $this->scanRequestedAt < 180;

        $adopt = ApplyBridge::adoptResult($server);
        // A worker killed mid-batch leaves "running" behind: stop polling once it goes quiet.
        $adopting = $adopt['state'] === 'running' && $adopt['at'] !== null && now()->diffInSeconds($adopt['at'], true) < 180;

        return [
            'adopt' => $adopt,
            'adopting' => $adopting,
            'plan' => ApplyBridge::plan($server),
            'progress' => $progress,
            'stages' => ApplyBridge::stages($progress),
            'busy' => ApplyBridge::isBusy($progress),
            'status' => ApplyBridge::status($server),
            'canApply' => ApplyBridge::canApply($server),
            'scannedAt' => $state->scanned_at,
            'appliedAt' => $state->applied_at,
            'scanning' => $scanning,
            'marked' => $state->remove_on_apply ?? [],
        ];
    }
}
