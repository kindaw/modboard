<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Jobs\CompatCheckJob;
use Kindaw\Modboard\Services\LoaderSwitch;

/**
 * The saved loader and Minecraft version win over the egg. When they differ, the Mods tab says so
 * (mods.view), counts the mods with and without a file for the egg's values from a cached lookup,
 * and a user with mods.manage can switch. The target is always read from the egg again on the server:
 * nothing the browser sends decides what is saved.
 */
trait HasLoaderSwitch
{
    /** @return ?array{loader: string, mc: string} */
    private function switchTarget(): ?array
    {
        // "latest" is not resolved here (no mod site call on render); a version the egg leaves open does not count as a change.
        return LoaderSwitch::differs(ServerQualifier::detect($this->server(), false), $this->row());
    }

    public function switchLoader(): void
    {
        $this->allow('mods.manage');
        $target = $this->switchTarget();
        if ($target === null) {
            $this->notify(__('modboard::ui.switch.nothing'), 'warning');

            return;
        }
        $r = $this->attempt(fn () => app(LoaderSwitch::class)->switch($this->row(), $target['loader'], $target['mc'], $this->userId()));
        if ($r === null) {
            return;
        }
        $this->rowCache = null;
        Cache::forget(\Kindaw\Modboard\Jobs\CheckUpdatesJob::key($this->server()->id));
        Cache::forget('modboard:badge:'.$this->server()->id);
        $this->updates = [];
        $this->updatesChecked = false;
        $this->notify(__('modboard::ui.switch.done', ['egg' => ucfirst($target['loader']).' '.$target['mc'], 'no' => $r['no']]));
    }

    /**
     * What the notice shows, or null when egg and saved values agree. Never calls a mod site: with no
     * cached answer it queues CompatCheckJob once and shows "checking".
     *
     * @return ?array{loader: string, mc: string, checking: bool, has: int, no: int, unknown: int}
     */
    protected function switchNoticeData(): ?array
    {
        $target = $this->switchTarget();
        if ($target === null) {
            return null;
        }
        $row = $this->row();
        $result = app(LoaderSwitch::class)->cached($row, $target['loader'], $target['mc']);
        if ($result === null) {
            $pending = LoaderSwitch::pendingKey((int) $row->server_id, $target['loader'], $target['mc']);
            if (Cache::add($pending, true, 900)) {
                CompatCheckJob::dispatch((int) $row->server_id, $target['loader'], $target['mc']);
            }

            return $target + ['checking' => true, 'has' => 0, 'no' => 0, 'unknown' => 0];
        }

        return $target + ['checking' => false, 'has' => count($result['has']), 'no' => count($result['no']), 'unknown' => count($result['unknown'])];
    }
}
