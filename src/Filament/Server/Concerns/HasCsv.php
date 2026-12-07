<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Services\CsvExporter;
use Kindaw\Modboard\Services\CsvImporter;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV (mods.view) and Import CSV (mods.manage). Import is paste only: no file upload.
 * The pasted text is untrusted (docs/scope.md section 10): it is parsed by CsvImporter, never logged here,
 * rate limited, and only ever shown escaped.
 */
trait HasCsv
{
    // Export

    #[Locked]
    public string $exportText = '';

    /** @var array{count: int, skipped: list<string>} */
    #[Locked]
    public array $exportInfo = ['count' => 0, 'skipped' => []];

    // Import: step is paste, preview or done.

    #[Locked]
    public string $importStep = 'paste';

    public string $importText = '';

    /** @var ?array{loader: ?string, mc: ?string, rows: int, bad: int, skipped: int} */
    #[Locked]
    public ?array $importSummary = null;

    #[Locked]
    public ?string $importError = null;

    /** @var ?array the CsvImporter::preview() result, without the rows */
    #[Locked]
    public ?array $importPreview = null;

    /** @var ?array the CsvImporter::import() result */
    #[Locked]
    public ?array $importResult = null;

    public bool $keepPinned = true;

    public function openExport(): void
    {
        $this->allow('mods.view');
        $r = $this->exportNow();
        $this->exportText = $r['csv'];
        $this->exportInfo = ['count' => $r['count'], 'skipped' => $r['skipped']];
        $this->openModal('mb-export');
    }

    /** @return array{csv: string, count: int, skipped: list<string>} */
    private function exportNow(): array
    {
        $mods = Mod::query()->where('server_id', $this->server()->id)->get();

        return app(CsvExporter::class)->export($this->row(), $mods);
    }

    /** The CSV as a file: fixed name and headers (CsvExporter::downloadHeaders). */
    public function downloadExport(): StreamedResponse
    {
        $this->allow('mods.view');
        $csv = $this->exportNow()['csv'];

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, CsvExporter::FILENAME, CsvExporter::downloadHeaders());
    }

    public function openImport(): void
    {
        $this->allow('mods.manage');
        $this->resetImport();
        $this->openModal('mb-import');
    }

    public function resetImport(): void
    {
        $this->importStep = 'paste';
        $this->importText = '';
        $this->importSummary = null;
        $this->importError = null;
        $this->importPreview = null;
        $this->importResult = null;
        $this->keepPinned = true;
    }

    public function closeImport(): void
    {
        $this->resetImport();
        $this->closeModal('mb-import');
    }

    /** Text arrived (Paste button or Ctrl+V): read it and show the file summary. */
    public function updatedImportText(): void
    {
        $this->allow('mods.manage');
        $this->importPreview = null;
        $this->importSummary = null;
        $this->importError = null;
        $this->importStep = 'paste';
        if (trim($this->importText) === '' || ! $this->throttle()) {
            return;
        }
        try {
            $p = app(CsvImporter::class)->parse($this->importText, $this->row());
            $this->importSummary = [
                'loader' => $p['loader'], 'mc' => $p['mc'], 'rows' => count($p['rows']),
                'bad' => count($p['bad']), 'skipped' => count($p['skipped']),
            ];
        } catch (ModboardException $e) {
            $this->importError = $e->getMessage();
        }
    }

    public function updatedKeepPinned(): void
    {
        if ($this->importStep === 'preview') {
            $this->previewImport();
        }
    }

    public function previewImport(): void
    {
        $this->allow('mods.manage');
        $this->importError = null;
        if (! $this->throttle()) {
            return;
        }
        try {
            $p = app(CsvImporter::class)->preview($this->row(), $this->importText, $this->keepPinned);
        } catch (ModboardException $e) {
            $this->importError = $e->getMessage();

            return;
        }
        $same = count($p['rows']) - count($p['new']) - count($p['changed']) - count($p['pinnedKept']);
        $this->importPreview = [
            'loader' => $p['loader'], 'mc' => $p['mc'], 'total' => count($p['rows']), 'same' => max(0, $same),
            'new' => array_map(self::previewRow(...), $p['new']),
            'changed' => array_map(self::previewRow(...), $p['changed']),
            'pinnedKept' => array_map(self::previewRow(...), $p['pinnedKept']),
            'bad' => $p['bad'], 'skipped' => $p['skipped'],
        ];
        $this->importStep = 'preview';
    }

    public function backToPaste(): void
    {
        $this->allow('mods.manage');
        $this->importStep = 'paste';
        $this->importPreview = null;
    }

    public function importNow(): void
    {
        $this->allow('mods.manage');
        if (! $this->throttle()) {
            return;
        }
        try {
            $r = app(CsvImporter::class)->import($this->row(), $this->importText, $this->keepPinned, $this->userId());
        } catch (ModboardException $e) {
            $this->importError = $e->getMessage();

            return;
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $this->importError = __('modboard::ui.errors.busy');

            return;
        }
        Cache::forget('modboard:updates:'.$this->server()->id);
        $this->importResult = $r;
        $this->importStep = 'done';
        $this->importText = '';
    }

    /** At most 30 preview or import steps a minute per user and server. */
    private function throttle(): bool
    {
        $key = 'modboard:csv:'.$this->userId().':'.$this->server()->id;
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->importError = __('modboard::ui.import.too_fast', ['seconds' => RateLimiter::availableIn($key)]);

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * Only what the preview shows (strings), nothing from the CSV that the view could mistake for markup.
     *
     * @return array{key: string, title: string, src: string, side: string, version: string, from: ?string}
     */
    private static function previewRow(array $r): array
    {
        return [
            'key' => (string) $r['key'], 'title' => (string) ($r['title'] ?? ''), 'src' => (string) ($r['src'] ?? ''),
            'side' => (string) ($r['side'] ?? ''), 'version' => (string) ($r['version'] ?? ''), 'from' => isset($r['from']) ? (string) $r['from'] : null,
        ];
    }
}
