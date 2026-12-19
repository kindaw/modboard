<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * Import a pasted CSV into a server's list (docs/design.md section 7, security: docs/scope.md section 10).
 *
 * The text is untrusted: size and row limits, valid UTF-8, a whitelisted header, every field validated.
 * It is a merge: new mods are added, a different version becomes a version change, nothing is removed.
 * Only the key and version id are used to find a mod; URLs, file names and titles are always taken
 * from the mod site again. Own jars (local:) are skipped. Server files change only on Apply.
 */
class CsvImporter
{
    public const KEY_REGEX = '/^(mr|cf|local):[A-Za-z0-9_-]+$/';

    private const SOURCE_BY_NAME = ['modrinth' => 'mr', 'curseforge' => 'cf', 'local' => 'local'];

    private const MAX_TITLE = 200;

    private const MAX_VERSION = 100;

    private const MAX_NOTES = 1000;

    public function __construct(
        private readonly ModService $mods,
        private readonly Snapshots $snapshots,
    ) {}

    /**
     * Read and check the text. Whole-file problems throw; problems in single rows are listed in "bad".
     *
     * @return array{loader: ?string, mc: ?string, rows: list<array>, bad: list<array{line: int, reason: string}>, skipped: list<array{line: int, key: string, title: string}>}
     *
     * @throws ModboardException
     */
    public function parse(string $text, ServerSettings $server): array
    {
        $maxBytes = (int) config('modboard.csv.max_bytes', 1024 * 1024);
        $maxRows = (int) config('modboard.csv.max_rows', 500);

        if (strlen($text) > $maxBytes) {
            throw new ModboardException('csv_too_large', ['max' => (int) ($maxBytes / 1024)]);
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new ModboardException('csv_not_utf8');
        }
        // Binary or control characters (tab, CR and LF are fine).
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            throw new ModboardException('csv_binary');
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        $text = ltrim($text, "\r\n");

        // The optional first line: "# modboard v1 loader=… mc=…".
        $loader = $mc = null;
        $line = 1;
        if (str_starts_with($text, '#')) {
            $nl = strpos($text, "\n");
            $first = rtrim($nl === false ? $text : substr($text, 0, $nl), "\r");
            $text = $nl === false ? '' : substr($text, $nl + 1);
            if (! preg_match('/^#\s*modboard\s+v1((?:\s+[a-z_]+=[A-Za-z0-9._+-]*)*)\s*$/', $first, $m)) {
                throw new ModboardException('csv_bad_comment');
            }
            preg_match_all('/([a-z_]+)=([A-Za-z0-9._+-]*)/', $m[1], $pairs, PREG_SET_ORDER);
            foreach ($pairs as [, $k, $v]) {
                if ($k === 'loader') {
                    $loader = $v;
                } elseif ($k === 'mc') {
                    $mc = $v;
                }
            }
            $line = 2;
        }
        $wrongLoader = $loader !== null && $loader !== '' && $loader !== $server->loader;
        $wrongMc = $mc !== null && $mc !== '' && $mc !== $server->mc;
        if ($wrongLoader || $wrongMc) {
            $params = ['file_loader' => (string) $loader, 'loader' => (string) $server->loader,
                'file_mc' => (string) $mc, 'mc' => (string) $server->mc];
            throw new ModboardException($wrongLoader && $wrongMc ? 'csv_wrong_both' : ($wrongLoader ? 'csv_wrong_loader' : 'csv_wrong_mc'), $params);
        }

        $fh = fopen('data://text/plain;base64,'.base64_encode($text), 'rb'); // read-only stream for fgetcsv
        try {
            return ['loader' => $loader, 'mc' => $mc] + $this->readRows($fh, $line, $maxRows);
        } finally {
            fclose($fh);
        }
    }

    /**
     * Parse, then compare with the list: new mods 🟩 and version changes 🟦. Identical mods are not listed.
     *
     * @return array{loader: ?string, mc: ?string, rows: list<array>, bad: list<array>, skipped: list<array>,
     *     new: list<array>, changed: list<array>, pinnedKept: list<array>}
     */
    public function preview(ServerSettings $server, string $text, bool $keepPinned = true): array
    {
        $p = $this->parse($text, $server);
        $current = Mod::query()->where('server_id', $server->server_id)->get()->keyBy('key');
        $p['new'] = $p['changed'] = $p['pinnedKept'] = [];
        foreach ($p['rows'] as $row) {
            /** @var ?Mod $cur */
            $cur = $current->get($row['key']);
            if ($cur === null) {
                $p['new'][] = $row;
            } elseif ($row['versionId'] !== '' && $row['versionId'] !== $cur->version_id) {
                $item = $row + ['from' => $cur->version];
                if ($cur->pinned && $keepPinned) {
                    $p['pinnedKept'][] = $item;
                } else {
                    $p['changed'][] = $item;
                }
            }
        }

        return $p;
    }

    /**
     * Merge the CSV into the list. Saves a snapshot first, so the import can be rolled back.
     *
     * @return array{added: list<string>, changed: list<string>, warn: list<string>, failed: list<string>,
     *     skipped: list<array>, bad: list<array>, pinnedKept: list<array>}
     */
    public function import(ServerSettings $server, string $text, bool $keepPinned = true, ?int $userId = null): array
    {
        return $this->mods->locked($server, function () use ($server, $text, $keepPinned, $userId) {
            $pv = $this->preview($server, $text, $keepPinned);
            $report = ['added' => [], 'changed' => [], 'warn' => [], 'failed' => [],
                'skipped' => $pv['skipped'], 'bad' => $pv['bad'], 'pinnedKept' => $pv['pinnedKept']];
            if (! $pv['new'] && ! $pv['changed']) {
                return $report;
            }
            $this->snapshots->record((int) $server->server_id, (string) __('modboard::strings.history.before_import'), $userId);
            $list = ModList::load($server);

            foreach ($pv['new'] as $row) {
                $this->safely($list, null, $row, $report, function () use ($list, $row, &$report) {
                    $r = ModService::emptyReport();
                    $seen = [];
                    $key = $this->mods->install($list, $row['src'], $row['id'], $row['versionId'] ?: null, false,
                        $row['pinned'], $seen, $r, [], true);
                    $m = $list->find($key);
                    $m->is_dep = false;
                    $m->disabled = $row['disabled'];
                    if ($row['side'] !== '') {
                        $m->side_override = $row['side'];
                    }
                    if ($row['notes'] !== '') {
                        $m->notes = ['text' => $row['notes']] + ($m->notes ?? []);
                    }
                    $report['added'][] = $m->title;
                    array_push($report['warn'], ...$r['warn']);
                });
            }
            foreach ($pv['changed'] as $row) {
                $m = $list->find($row['key']);
                $this->safely($list, $m, $row, $report, function () use ($list, $row, $m, &$report) {
                    $r = ModService::emptyReport();
                    $seen = [];
                    $isDep = (bool) $m->is_dep;
                    $this->mods->install($list, $m->src, $m->remote_id, $row['versionId'], $isDep,
                        (bool) $m->pinned || $row['pinned'], $seen, $r, [], true);
                    $list->find($row['key'])->is_dep = $isDep;
                    $report['changed'][] = $m->title.': '.$row['from'].' → '.$m->version;
                    array_push($report['warn'], ...$r['warn']);
                });
            }

            $this->mods->commit($list, (string) __('modboard::strings.history.import', [
                'added' => count($report['added']), 'changed' => count($report['changed']),
            ]), $userId);

            return $report;
        });
    }

    /** Run one row; on failure undo what it did to the list and record why. */
    private function safely(ModList $list, ?Mod $existing, array $row, array &$report, callable $fn): void
    {
        $before = $list->mods;
        $attrs = $existing?->getAttributes();
        try {
            $fn();
        } catch (ModboardException $e) {
            $list->mods = $before;
            if ($existing !== null && $attrs !== null) {
                $existing->setRawAttributes($attrs);
            }
            $report['failed'][] = ($row['title'] !== '' ? $row['title'] : $row['key']).': '.$e->getMessage();
        }
    }

    /**
     * @param  resource  $fh
     * @return array{rows: list<array>, bad: list<array>, skipped: list<array>}
     */
    private function readRows($fh, int $line, int $maxRows): array
    {
        // Header row: whitelisted names; unknown columns are dropped.
        $header = null;
        while ($header === null) {
            $cells = fgetcsv($fh, null, ',', '"', '');
            if ($cells === false) {
                throw new ModboardException('csv_empty');
            }
            if ($cells === [null]) {
                $line++;

                continue;
            }
            $header = $cells;
        }
        $columns = [];
        foreach ($header as $i => $name) {
            $name = strtolower(trim((string) $name));
            if (! in_array($name, CsvExporter::HEADER, true)) {
                continue;
            }
            if (in_array($name, $columns, true)) {
                throw new ModboardException('csv_bad_header');
            }
            $columns[$i] = $name;
        }
        if (! in_array('key', $columns, true)) {
            throw new ModboardException('csv_bad_header');
        }
        $width = count($header);

        $rows = $bad = $skipped = $seenKeys = [];
        $count = 0;
        while (($cells = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $line++;
            if ($cells === [null]) {
                continue;
            }
            if (++$count > $maxRows) {
                throw new ModboardException('csv_too_many_rows', ['max' => $maxRows]);
            }
            if (count($cells) > $width) {
                $bad[] = ['line' => $line, 'reason' => (string) __('modboard::strings.csv_row.too_many_fields')];

                continue;
            }
            $f = array_fill_keys(CsvExporter::HEADER, '');
            foreach ($columns as $i => $name) {
                $f[$name] = self::unescapeCell((string) ($cells[$i] ?? ''));
            }
            $reason = $this->validate($f);
            if ($reason === null && isset($seenKeys[$f['key']])) {
                $reason = 'duplicate';
            }
            if ($reason !== null) {
                $bad[] = ['line' => $line, 'reason' => (string) __('modboard::strings.csv_row.'.$reason)];

                continue;
            }
            $seenKeys[$f['key']] = true;
            [$src, $id] = explode(':', $f['key'], 2);
            if ($src === 'local') {
                $skipped[] = ['line' => $line, 'key' => $f['key'], 'title' => $f['title']];

                continue;
            }
            $rows[] = [
                'line' => $line, 'key' => $f['key'], 'src' => $src, 'id' => $id, 'title' => $f['title'],
                'versionId' => $f['version_id'], 'version' => $f['version'], 'side' => strtolower($f['side']),
                'pinned' => self::bool($f['pinned']), 'disabled' => self::bool($f['disabled']),
                'notes' => ModService::cleanNote($f['notes']),
            ];
        }

        return ['rows' => $rows, 'bad' => $bad, 'skipped' => $skipped];
    }

    /** @param array<string, string> $f @return ?string the csv_row.* reason, null when fine */
    private function validate(array $f): ?string
    {
        $key = $f['key'];
        if (strlen($key) > 128 || ! preg_match(self::KEY_REGEX, $key)) {
            return 'bad_key';
        }
        [$src, $id] = explode(':', $key, 2);
        if ($src === 'cf' && ! ctype_digit($id)) {
            return 'bad_key';
        }
        if ($f['source'] !== '' && (self::SOURCE_BY_NAME[strtolower($f['source'])] ?? null) !== $src) {
            return 'bad_source';
        }
        $vid = $f['version_id'];
        if ($vid !== '' && (! preg_match('/^[A-Za-z0-9]{1,64}$/', $vid) || ($src === 'cf' && ! ctype_digit($vid)))) {
            return 'bad_version_id';
        }
        if (mb_strlen($f['version']) > self::MAX_VERSION) {
            return 'bad_version';
        }
        if (mb_strlen($f['title']) > self::MAX_TITLE) {
            return 'bad_title';
        }
        if ($f['side'] !== '' && ! in_array(strtolower($f['side']), SideResolver::SIDES, true)) {
            return 'bad_side';
        }
        if (self::bool($f['pinned']) === null || self::bool($f['disabled']) === null) {
            return 'bad_bool';
        }
        if (mb_strlen($f['notes']) > self::MAX_NOTES) {
            return 'bad_notes';
        }

        return null;
    }

    /** true/false/1/0 (any case), empty = false; anything else is null (invalid). */
    private static function bool(string $v): ?bool
    {
        return match (strtolower($v)) {
            'true', '1' => true,
            'false', '0', '' => false,
            default => null,
        };
    }

    /** Undo the export's formula guard: a leading apostrophe before =, +, -, @, tab or CR. Then trim. */
    public static function unescapeCell(string $cell): string
    {
        if (strlen($cell) >= 2 && $cell[0] === "'" && in_array($cell[1], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $cell = substr($cell, 1);
        }

        return trim($cell);
    }
}
