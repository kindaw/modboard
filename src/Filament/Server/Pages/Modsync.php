<?php

namespace Kindaw\Modboard\Filament\Server\Pages;

use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Kindaw\Modboard\Filament\Server\Concerns\ChecksAccess;
use Kindaw\Modboard\Filament\Server\Concerns\HasGithub;
use Kindaw\Modboard\Filament\Server\Concerns\HasPackLink;
use Kindaw\Modboard\Filament\Support\ServerQualifier;

/**
 * The Modsync page of a server: get the packwiz pack to players, by a secret link (Pack link tab,
 * mods.view) or by pushing it to a private GitHub repo (GitHub sync tab, mods.sync).
 * Shown on the same servers as Modboard.
 */
class Modsync extends Page
{
    use ChecksAccess;
    use HasGithub;
    use HasPackLink;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-brand-github';

    protected static ?string $slug = 'modsync';

    protected static ?int $navigationSort = 31;

    protected string $view = 'modboard::pages.modsync';

    public const TABS = ['link', 'github'];

    public string $tab = 'link';

    public static function getNavigationLabel(): string
    {
        return (string) __('modboard::ui.nav_sync');
    }

    public function getTitle(): string|Htmlable
    {
        return (string) __('modboard::ui.nav_sync');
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

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->mountGithub();
    }

    public function setTab(string $tab): void
    {
        $this->allow('mods.view');
        if (in_array($tab, self::TABS, true) && ($tab !== 'github' || $this->userCan('mods.sync'))) {
            $this->tab = $tab;
        }
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        $this->allow('mods.view');
        $sync = $this->userCan('mods.sync');
        $data = ['server' => $this->server(), 'tab' => $this->tab, 'perm' => ['manage' => $this->userCan('mods.manage'), 'sync' => $sync]];
        if ($this->tab === 'github' && $sync) {
            $data += $this->githubData();
        } else {
            $this->tab = 'link';
            $data['tab'] = 'link';
            $data += $this->playersData();
        }

        return parent::render()->with($data);
    }
}
