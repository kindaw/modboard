<?php

namespace Kindaw\Modboard\Filament\Support;

use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Services\SideResolver;

/**
 * Turns a server's mod list into what the board shows: three columns (server, both, client) of cards.
 * Pure: it takes mods and the update check result and returns arrays of plain strings and flags.
 * Everything in a card is text; the Blade views escape it.
 */
class Board
{
    /**
     * @param  iterable<Mod>  $mods
     * @param  array<string, array{versionId: string, version: string, type: string, pinned: bool}>  $updates  from ModService::checkUpdates
     * @param  array{q?: string, notes?: bool, disabled?: bool}  $filter
     * @return array{columns: array<string, list<array>>, total: int, notes: int, disabled: int, updates: int, updatable: int}
     */
    public static function build(iterable $mods, array $updates = [], array $filter = []): array
    {
        $mods = is_array($mods) ? array_values($mods) : iterator_to_array($mods, false);
        $sides = SideResolver::forMods($mods);
        $byKey = [];
        foreach ($mods as $m) {
            $byKey[$m->key] = $m;
        }
        $q = mb_strtolower(trim((string) ($filter['q'] ?? '')));
        $columns = ['server' => [], 'both' => [], 'client' => []];
        $notes = $disabled = 0;
        foreach ($mods as $m) {
            $hasNote = self::depNote($m) !== '' || $m->noteText() !== '';
            $notes += $hasNote ? 1 : 0;
            $disabled += $m->disabled ? 1 : 0;
            if ($q !== '' && ! str_contains(mb_strtolower($m->title.' '.$m->filename), $q)) {
                continue;
            }
            if (! empty($filter['notes']) && ! $hasNote) {
                continue;
            }
            if (! empty($filter['disabled']) && ! $m->disabled) {
                continue;
            }
            [$side, $conflict, $by] = $sides[$m->key] ?? ['both', false, 'default'];
            $missing = [];
            foreach ($m->deps ?? [] as $d) {
                if (! isset($byKey[$d])) {
                    $missing[] = $d;
                }
            }
            $up = $updates[$m->key] ?? null;
            $columns[$side][] = [
                'key' => $m->key,
                'title' => $m->title,
                'initials' => self::initials($m->title),
                'icon' => self::safeIcon($m->icon),
                'version' => $m->version,
                'src' => $m->src,
                'side' => $side,
                'sideBy' => $by,
                'conflict' => $conflict,
                'pinned' => (bool) $m->pinned,
                'disabled' => (bool) $m->disabled,
                'isDep' => (bool) $m->is_dep,
                'local' => $m->src === 'local',
                'update' => $up ? $up['version'] : null,
                'updatePinned' => $up ? (bool) $up['pinned'] : false,
                'depNote' => self::depNote($m),
                'note' => $m->noteText(),
                'noFile' => self::noFile($m),
                'missingDeps' => $missing,
            ];
        }
        foreach ($columns as &$col) {
            usort($col, fn ($a, $b) => strcmp(mb_strtolower($a['title']), mb_strtolower($b['title'])));
        }
        unset($col);
        $updatable = count(array_filter($updates, fn ($u) => ! $u['pinned']));

        return [
            'columns' => $columns, 'total' => count($mods), 'notes' => $notes, 'disabled' => $disabled,
            'updates' => count($updates), 'updatable' => $updatable,
        ];
    }

    /** "No file for this loader" flag set by a loader switch: [loader, mc] or null. */
    public static function noFile(Mod $m): ?array
    {
        $f = ($m->notes ?? [])['nofile'] ?? null;

        return is_array($f) ? ['loader' => (string) ($f['loader'] ?? ''), 'mc' => (string) ($f['mc'] ?? '')] : null;
    }

    /** The ⚠ text after a version change ("added X · no file for Y"), or "". */
    public static function depNote(Mod $m): string
    {
        $dep = ($m->notes ?? [])['dep'] ?? null;
        if (! is_array($dep)) {
            return '';
        }

        return ModService::depChangeText($dep);
    }

    /** A release date for the version list, e.g. "Mar 3, 2024"; empty when the site gave none. */
    public static function shortDate(?string $date): string
    {
        $t = $date === null || $date === '' ? false : strtotime($date);

        return $t === false ? '' : date('M j, Y', $t);
    }

    /** A file size for the version list, e.g. "1.2 MB"; empty when unknown. */
    public static function fileSize(?int $bytes): string
    {
        if ($bytes === null || $bytes <= 0) {
            return '';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = min((int) floor(log($bytes, 1024)), 3);

        return ($i === 0 ? (string) $bytes : number_format($bytes / 1024 ** $i, 1)).' '.$units[$i];
    }

    public static function initials(string $title): string
    {
        $words = preg_split('/[\s_\-]+/u', trim($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $out .= mb_strtoupper(mb_substr($w, 0, 1));
        }

        return $out !== '' ? $out : '?';
    }

    /** Only secure (https) image URLs from the mod sites are used as <img src>. */
    public static function safeIcon(?string $url): ?string
    {
        $url = trim((string) $url);

        return self::isSecureUrl($url) ? $url : null;
    }

    /** A link we are willing to put in an href: the scheme must be https (no javascript:, data: or plain http). */
    public static function isSecureUrl(?string $url): bool
    {
        return strtolower((string) parse_url(trim((string) $url), PHP_URL_SCHEME)) === 'https';
    }
}
