<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Kindaw\Modboard\Filament\Support\ApplyBridge;
use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Models\ServerSettings;
use Kindaw\Modboard\Services\Snapshots;

/**
 * First visit on a server with no list: loader and Minecraft version (prefilled from the egg and the
 * variables), then scan the jars, import a CSV, or start empty. Needs mods.manage.
 */
trait HasFirstVisit
{
    public string $fvLoader = '';

    public string $fvMc = '';

    /** @var array{loaderFrom: ?string, mcFrom: ?string} where the prefilled values came from */
    public array $fvSource = ['loaderFrom' => null, 'mcFrom' => null];

    /** Loader and MC version are set: the list exists. */
    protected function configured(): bool
    {
        $row = $this->row();

        return in_array($row->loader, ServerSettings::LOADERS, true) && trim((string) $row->mc) !== '';
    }

    protected function prefillFirstVisit(): void
    {
        $row = $this->row();
        $info = ServerQualifier::detect($this->server());
        $this->fvLoader = in_array($row->loader, ServerSettings::LOADERS, true) ? (string) $row->loader : (string) $info['loader'];
        $this->fvMc = trim((string) $row->mc) !== '' ? (string) $row->mc : (string) $info['mc'];
        $this->fvSource = ['loaderFrom' => $info['loaderFrom'], 'mcFrom' => $info['mcFrom']];
    }

    /** @param  'scan'|'csv'|'empty'  $how */
    public function startList(string $how): void
    {
        $this->allow('mods.manage');
        $this->resetErrorBag();
        $this->validate([
            'fvLoader' => ['required', 'in:'.implode(',', ServerSettings::LOADERS)],
            'fvMc' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9._+-]*$/'],
        ]);
        $row = $this->row();
        $row->loader = $this->fvLoader;
        $row->mc = trim($this->fvMc);
        $row->save();
        $this->rowCache = null;
        $this->screen = 'board';

        if ($how === 'scan') {
            ApplyBridge::rescan($this->server(), $this->actor());
            $this->scanRequestedAt = now()->timestamp;
            $this->tab = 'apply';
            $this->notify(__('modboard::ui.first.scan_started'));
        } elseif ($how === 'csv') {
            $this->openImport();
        } else {
            app(Snapshots::class)->record((int) $this->server()->id, (string) __('modboard::ui.history.start_empty'), $this->userId());
        }
    }
}
