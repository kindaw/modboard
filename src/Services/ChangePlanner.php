<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Models\Mod;

/**
 * The Apply preview: compares what the list wants on the server with what was applied last time
 * and what a scan of mods/ found. Pure: no database, no Wings.
 *
 * Groups (docs/scope.md section 6): added 🟩, changed 🟦, removed 🟥, purple 🟪 (added by hand),
 * plus missing (applied before but gone or altered on the server).
 */
class ChangePlanner
{
    /**
     * Files the server should have: enabled mods whose side is server or both.
     *
     * @param  iterable<Mod>  $mods
     * @return array<string, Mod> by filename
     */
    public static function desired(iterable $mods): array
    {
        $mods = is_array($mods) ? $mods : iterator_to_array($mods, false);
        $sides = SideResolver::forMods($mods);
        $out = [];
        foreach ($mods as $m) {
            if ($m->disabled) {
                continue;
            }
            if (in_array($sides[$m->key][0] ?? 'both', ['server', 'both'], true)) {
                $out[$m->filename] = $m;
            }
        }

        return $out;
    }

    /**
     * @param  iterable<Mod>  $mods  the whole list (also disabled and client-only mods, to explain removals)
     * @param  array<string, array{key: ?string, sha1: string, size?: ?int, version?: ?string, title?: ?string}>  $applied  by filename
     * @param  ?list<array{name: string, size: ?int, sha1: string}>  $scan  null when the server was never scanned
     * @param  list<string>  $removeOnApply  hand-added files the user chose to remove
     * @param  list<string>  $ignored  sha1s of hand-added files the user chose to keep quietly
     * @return array{added: list<array>, changed: list<array>, removed: list<array>, missing: list<array>, purple: list<array>, count: int}
     */
    public static function plan(iterable $mods, array $applied, ?array $scan, array $removeOnApply = [], array $ignored = []): array
    {
        $mods = is_array($mods) ? array_values($mods) : iterator_to_array($mods, false);
        $byKey = [];
        foreach ($mods as $m) {
            $byKey[$m->key] = $m;
        }
        $want = self::desired($mods);
        $scanned = null;
        if ($scan !== null) {
            $scanned = [];
            foreach ($scan as $f) {
                $scanned[$f['name']] = $f;
            }
        }
        $appliedByKey = [];
        foreach ($applied as $fn => $a) {
            $appliedByKey[$a['key'] ?? ''][] = (string) $fn;
        }

        $added = $changed = $removed = $missing = $purple = [];
        $matchedOld = [];
        foreach ($want as $fn => $m) {
            $fn = (string) $fn;
            $a = $applied[$fn] ?? null;
            if ($a !== null && self::same($a['sha1'] ?? null, $m->sha1)) {
                $matchedOld[$fn] = true;
                if ($scanned !== null && (! isset($scanned[$fn]) || ! self::same($scanned[$fn]['sha1'] ?? null, $m->sha1))) {
                    $missing[] = ['key' => $m->key, 'title' => $m->title, 'filename' => $fn];
                }

                continue;
            }
            $olds = array_values(array_filter($appliedByKey[$m->key] ?? [], fn ($o) => ! isset($want[$o])));
            if (! $olds && $a !== null) {
                $olds = [$fn];
            }
            if ($olds) {
                $o = $applied[$olds[0]];
                foreach ($olds as $x) {
                    $matchedOld[$x] = true;
                }
                $changed[] = ['key' => $m->key, 'title' => $m->title, 'from' => $o['version'] ?? $olds[0],
                    'to' => $m->version, 'filename' => $fn, 'oldFiles' => $olds];
            } else {
                $added[] = ['key' => $m->key, 'title' => $m->title, 'version' => $m->version, 'filename' => $fn];
            }
        }

        foreach ($applied as $fn => $a) {
            $fn = (string) $fn;
            if (isset($matchedOld[$fn]) || isset($want[$fn])) {
                continue;
            }
            $m = $byKey[$a['key'] ?? ''] ?? null;
            $why = $m === null ? 'removed' : ($m->disabled ? 'disabled' : 'client_only');
            $removed[] = ['key' => $a['key'] ?? null, 'title' => $a['title'] ?? $fn, 'filename' => $fn, 'why' => $why];
        }
        foreach ($removeOnApply as $fn) {
            if ($scanned === null || isset($scanned[$fn])) {
                $removed[] = ['key' => null, 'title' => $fn, 'filename' => $fn, 'why' => 'by_hand'];
            }
        }

        if ($scanned !== null) {
            $ignoredSet = array_flip(array_map('strtolower', $ignored));
            foreach ($scanned as $fn => $f) {
                $fn = (string) $fn;
                $sha1 = strtolower((string) ($f['sha1'] ?? ''));
                if (isset($applied[$fn]) || in_array($fn, $removeOnApply, true) || isset($ignoredSet[$sha1])) {
                    continue;
                }
                if (isset($want[$fn]) && self::same($sha1, $want[$fn]->sha1)) {
                    continue;
                }
                $known = null;
                foreach ($mods as $m) {
                    if (self::same($m->sha1, $sha1)) {
                        $known = $m->title;
                        break;
                    }
                }
                $purple[] = ['filename' => $fn, 'sha1' => $sha1, 'size' => $f['size'] ?? null, 'known' => $known];
            }
        }

        return [
            'added' => $added, 'changed' => $changed, 'removed' => $removed, 'missing' => $missing, 'purple' => $purple,
            'count' => count($added) + count($changed) + count($removed) + count($missing),
        ];
    }

    private static function same(?string $a, ?string $b): bool
    {
        return $a !== null && $a !== '' && strtolower($a) === strtolower((string) $b);
    }
}
