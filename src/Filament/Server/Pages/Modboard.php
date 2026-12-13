<?php

namespace Kindaw\Modboard\Filament\Server\Pages;

use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Kindaw\Modboard\Filament\Server\Concerns\ChecksAccess;
use Kindaw\Modboard\Filament\Server\Concerns\HasApply;
use Kindaw\Modboard\Filament\Server\Concerns\HasBoard;
use Kindaw\Modboard\Filament\Server\Concerns\HasBrowse;
use Kindaw\Modboard\Filament\Server\Concerns\HasCsv;
use Kindaw\Modboard\Filament\Server\Concerns\HasFirstVisit;
use Kindaw\Modboard\Filament\Server\Concerns\HasHistory;
use Kindaw\Modboard\Filament\Server\Concerns\HasLoaderSwitch;
use Kindaw\Modboard\Filament\Support\ApplyBridge;
use Kindaw\Modboard\Filament\Support\ModSearch;
use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Filament\Support\UiSettings;
use Kindaw\Modboard\Services\PluginSettings;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

/**
 * The Modboard page of a server (label and slug "modboard"; the modpack-manager plugin already uses "mods").
 * Shown when ServerQualifier says so and the user has mods.view. Every action re-checks its permission.
 */
class Modboard extends Page
{
    use ChecksAccess;
    use HasApply;
    use HasBoard;
    use HasBrowse;
    use HasCsv;
    use HasFirstVisit;
    use HasHistory;
    use HasLoaderSwitch;
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-packages';

    protected static ?string $slug = 'modboard';

    protected static ?int $navigationSort = 30;

    protected string $view = 'modboard::pages.modboard';

    public const TABS = ['mods', 'apply', 'history'];

    /** board, browse or first (the first-visit screen). */
    #[Locked]
    public string $screen = 'board';

    public string $tab = 'mods';

    /** This page's own URL, for Browse's Back link: a navigation does not wait behind a running search. */
    #[Locked]
    public string $pageUrl = '';

    public static function getNavigationLabel(): string
    {
        return (string) __('modboard::ui.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return (string) __('modboard::ui.nav');
    }

    public function getHeading(): string|Htmlable
    {
        return '';
    }

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();
        $user = auth()->user();

        return $server instanceof Server
            && $user !== null
            && ServerQualifier::qualifies($server)
            && (bool) $user->can('mods.view', $server);
    }

    /** The number of changes waiting, like the badge in the design. Never breaks the menu. */
    public static function getNavigationBadge(): ?string
    {
        $server = Filament::getTenant();
        if (! $server instanceof Server) {
            return null;
        }
        try {
            $n = Cache::remember('modboard:badge:'.$server->id, 30, fn () => ApplyBridge::plan($server)['count']);
        } catch (\Throwable) {
            return null;
        }

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->pageUrl = request()->url();
        UiSettings::applyToConfig();
        if (! $this->configured()) {
            $this->screen = 'first';
            $this->prefillFirstVisit();
        }
    }

    public function setTab(string $tab): void
    {
        $this->allow('mods.view');
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    /** Everything the view needs. Added in render() so it works however the parent page passes data. */
    public function render(): \Illuminate\Contracts\View\View
    {
        return parent::render()->with($this->modboardData());
    }

    /** @return array<string, mixed> */
    protected function modboardData(): array
    {
        $this->allow('mods.view');
        $server = $this->server();
        $row = $this->row();
        $data = [
            'server' => $server,
            'row' => $row,
            'configured' => $this->configured(),
            'perm' => [
                'manage' => $this->userCan('mods.manage'),
                'apply' => $this->userCan('mods.apply'),
                'force' => $this->userCan('mods.apply') && $this->userCan('control.stop') && $this->userCan('control.start'),
            ],
            'browseStyle' => UiSettings::browseStyle(),
            'cfAvailable' => app(PluginSettings::class)->hasCurseForgeKey(),
            'categories' => ModSearch::CATEGORIES,
            'loaders' => \Kindaw\Modboard\Models\ServerSettings::LOADERS,
        ];
        if (! $data['configured']) {
            return $data;
        }
        $data['board'] = $this->boardData();
        if ($this->screen === 'board') {
            $data['waiting'] = $this->tab === 'mods' ? (int) ApplyBridge::plan($server)['count'] : 0;
            if ($this->tab === 'mods') {
                $data['switchNotice'] = $this->switchNoticeData();
            }
            match ($this->tab) {
                'apply' => $data += $this->applyData(),
                'history' => $data += $this->historyData(),
                default => null,
            };
        }

        return $data;
    }
}
