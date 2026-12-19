<?php

namespace Kindaw\Modboard\Services;

use Illuminate\Support\Facades\File;
use App\Models\Server;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerState;

/**
 * What is in the server's mods/ folder, with a sha1 for every jar (Wings gives none).
 *
 * Hashing rule (docs/design.md section 4): a file whose name and size match the last apply reuses the
 * stored sha1. So does a file whose name, size and modified time match the previous scan (a hand-added
 * jar is downloaded once, not on every rescan). Any other file is streamed to a temp file and hashed.
 *
 * Call as ScanService::scan($server) / ScanService::plan($server).
 */
class ScanService
{
    public function __construct(private readonly ServerFiles $files) {}

    /**
     * Scan mods/ and store the result in mm_server_state.scan and scanned_at.
     *
     * @return list<array{name: string, size: int, sha1: string, modified: ?string}>
     */
    public static function scan(Server $server): array
    {
        return app(self::class)->runScan($server);
    }

    /**
     * The Apply preview for the current list against the last scan: ChangePlanner groups
     * added (new), changed (version change), removed, missing, purple (added by hand), count,
     * plus scannedAt and appliedAt (ISO 8601 or null).
     *
     * @return array<string, mixed>
     */
    public static function plan(Server $server): array
    {
        return app(self::class)->buildPlan($server);
    }

    public static function state(Server $server): ServerState
    {
        return ServerState::query()->firstOrCreate(['server_id' => $server->id]);
    }

    /** @return list<array{name: string, size: int, sha1: string, modified: ?string}> */
    public function runScan(Server $server): array
    {
        $listed = $this->files->listMods($server);
        $state = self::state($server);
        $applied = $state->applied ?? [];
        $previous = [];
        foreach ($state->scan ?? [] as $f) {
            if (is_array($f) && isset($f['name'])) {
                $previous[$f['name']] = $f;
            }
        }

        $scan = [];
        foreach ($listed as $f) {
            $scan[] = $f + ['sha1' => $this->sha1For($server, $f, $applied[$f['name']] ?? null, $previous[$f['name']] ?? null)];
        }

        // Re-read: an apply may have saved the state while this scan ran.
        $state = self::state($server);
        $state->scan = $scan;
        $state->scanned_at = now();
        $state->save();

        return $scan;
    }

    /** @return array<string, mixed> */
    public function buildPlan(Server $server): array
    {
        $state = self::state($server);
        $mods = Mod::query()->where('server_id', $server->id)->orderBy('id')->get()->all();
        $plan = ChangePlanner::plan(
            $mods,
            $state->applied ?? [],
            $state->scanned_at !== null ? ($state->scan ?? []) : null,
            array_values($state->remove_on_apply ?? []),
            array_values($state->ignored ?? []),
        );
        $plan['scannedAt'] = $state->scanned_at?->toIso8601String();
        $plan['appliedAt'] = $state->applied_at?->toIso8601String();

        return $plan;
    }

    /**
     * @param  array{name: string, size: int, modified: ?string}  $file
     * @param  ?array{sha1?: ?string, size?: ?int}  $applied
     * @param  ?array{sha1?: ?string, size?: ?int, modified?: ?string}  $previous
     */
    private function sha1For(Server $server, array $file, ?array $applied, ?array $previous): string
    {
        if ($applied !== null && self::isSha1($applied['sha1'] ?? null)
            && isset($applied['size']) && (int) $applied['size'] === $file['size']) {
            return strtolower($applied['sha1']);
        }
        if ($previous !== null && self::isSha1($previous['sha1'] ?? null) && $file['modified'] !== null
            && (int) ($previous['size'] ?? -1) === $file['size'] && ($previous['modified'] ?? null) === $file['modified']) {
            return strtolower($previous['sha1']);
        }
        $tmp = $this->files->readJarToTemp($server, $file['name']);
        try {
            return (string) sha1_file($tmp);
        } finally {
            File::delete($tmp);
        }
    }

    private static function isSha1(mixed $s): bool
    {
        return is_string($s) && preg_match('/^[0-9a-fA-F]{40}$/', $s) === 1;
    }
}
