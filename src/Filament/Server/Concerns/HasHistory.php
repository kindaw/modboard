<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Services\Snapshots;

/**
 * History tab (snapshots, rollback). Rollback needs mods.manage; looking needs mods.view.
 */
trait HasHistory
{
    public function rollback(int $snapshotId): void
    {
        $this->allow('mods.manage');
        $snap = $this->attempt(fn () => app(Snapshots::class)->rollback((int) $this->server()->id, $snapshotId, $this->userId()));
        if ($snap !== null) {
            Cache::forget('modboard:updates:'.$this->server()->id);
            $this->updates = [];
            $this->notify(__('modboard::ui.history.rolled_back'));
        }
    }

    /** @return array<string, mixed> */
    protected function historyData(): array
    {
        $rows = app(Snapshots::class)->list((int) $this->server()->id, 100);
        $names = [];
        $ids = $rows->pluck('user_id')->filter()->unique()->values()->all();
        if ($ids) {
            try {
                $names = \App\Models\User::query()->whereIn('id', $ids)->pluck('username', 'id')->all();
            } catch (\Throwable) {
                $names = [];
            }
        }

        return ['snapshots' => $rows, 'userNames' => $names];
    }
}
