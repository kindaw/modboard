<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * Export a server's mod list as CSV (docs/design.md section 7).
 *
 * First line: "# modboard v1 loader=… mc=…", then the header, one row per mod.
 * Own jars (local:) can't travel in a CSV: they are left out and reported.
 * Cells that a spreadsheet would run as a formula get a leading apostrophe.
 */
class CsvExporter
{
    public const HEADER = ['key', 'source', 'title', 'version_id', 'version', 'side', 'pinned', 'disabled', 'notes'];

    public const SOURCES = ['mr' => 'modrinth', 'cf' => 'curseforge', 'local' => 'local'];

    /** Fixed download name; never built from user input. */
    public const FILENAME = 'modboard.csv';

    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  iterable<Mod>  $mods
     * @return array{csv: string, count: int, skipped: list<string>}
     */
    public function export(ServerSettings $server, iterable $mods): array
    {
        $mods = is_array($mods) ? array_values($mods) : iterator_to_array($mods, false);
        $sides = SideResolver::forMods($mods);
        usort($mods, fn (Mod $a, Mod $b) => [mb_strtolower($a->title), $a->key] <=> [mb_strtolower($b->title), $b->key]);

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, self::comment((string) $server->loader, (string) $server->mc)."\n");
        fputcsv($fh, self::HEADER, ',', '"', '', "\n");
        $skipped = [];
        $count = 0;
        foreach ($mods as $m) {
            if ($m->src === 'local') {
                $skipped[] = $m->title;

                continue;
            }
            $row = [
                $m->key,
                self::SOURCES[$m->src] ?? $m->src,
                $m->title,
                $m->version_id,
                $m->version,
                $sides[$m->key][0] ?? 'both',
                $m->pinned ? 'true' : 'false',
                $m->disabled ? 'true' : 'false',
                $m->noteText(),
            ];
            fputcsv($fh, array_map(self::escapeCell(...), $row), ',', '"', '', "\n");
            $count++;
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        return ['csv' => $csv, 'count' => $count, 'skipped' => $skipped];
    }

    /** "# modboard v1 loader=fabric mc=1.21.1", with only safe characters in the values. */
    public static function comment(string $loader, string $mc): string
    {
        $clean = fn (string $s) => (string) preg_replace('/[^A-Za-z0-9._+-]/', '', $s);

        return '# modboard v1 loader='.$clean($loader).' mc='.$clean($mc);
    }

    /** Prefix a cell that starts like a formula (=, +, -, @, tab, CR) so spreadsheets show it as text. */
    public static function escapeCell(?string $cell): string
    {
        $cell = (string) $cell;
        if ($cell !== '' && in_array($cell[0], self::FORMULA_START, true)) {
            return "'".$cell;
        }

        return $cell;
    }

    /**
     * Headers for the download response (docs/scope.md section 10).
     *
     * @return array<string, string>
     */
    public static function downloadHeaders(): array
    {
        return [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.self::FILENAME.'"',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
