<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\Snapshot;

/**
 * History of a server's mod list: a snapshot after each change, and rollback to any of them.
 */
class Snapshots
{
    /** Save the list as it is in the database now. */
    public function record(int $serverId, string $message, ?int $userId = null): Snapshot
    {
        $data = Mod::query()->where('server_id', $serverId)->orderBy('key')->get()
            ->map(fn (Mod $m) => $m->toSnapshot())->values()->all();

        return Snapshot::query()->create([
            'server_id' => $serverId,
            'message' => mb_substr($message, 0, 250),
            'user_id' => $userId,
            'data' => $data,
        ]);
    }

    /** @return Collection<int, Snapshot> newest first, without the list data */
    public function list(int $serverId, int $limit = 100): Collection
    {
        return Snapshot::query()->where('server_id', $serverId)->orderByDesc('id')->limit($limit)
            ->get(['id', 'server_id', 'message', 'user_id', 'created_at']);
    }

    /**
     * Put the list back as it was in one snapshot of the same server, then record that as a new snapshot.
     */
    public function rollback(int $serverId, int $snapshotId, ?int $userId = null): Snapshot
    {
        $snap = Snapshot::query()->where('server_id', $serverId)->whereKey($snapshotId)->first();
        if ($snap === null) {
            throw new ModboardException('snapshot_not_found');
        }

        return DB::transaction(function () use ($serverId, $snap, $userId) {
            Mod::query()->where('server_id', $serverId)->delete();
            foreach ($snap->data as $row) {
                $attrs = array_intersect_key((array) $row, array_flip(Mod::SNAPSHOT_FIELDS));
                $m = new Mod($attrs);
                $m->server_id = $serverId;
                $m->save();
            }

            return $this->record($serverId, (string) __('modboard::strings.history.rollback', ['message' => $snap->message]), $userId);
        });
    }
}
