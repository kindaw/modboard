<?php

namespace Kindaw\Modboard\Filament\Admin\Pages;

use App\Models\Server;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Kindaw\Modboard\Filament\Support\PackLinks;
use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Models\ServerSettings;
use Livewire\Attributes\Locked;

/**
 * Admin: per-server Modboard setup. Switch the page on or off for one server, set the loader and
 * Minecraft version by hand when the egg tags are missing or wrong, make a new player pack link.
 * Root admins only; checked again in every action.
 */
class ModboardServers extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'tabler-packages';

    protected static ?string $slug = 'modboard-servers';

    protected static ?int $navigationSort = 90;

    protected string $view = 'modboard::pages.admin-servers';

    public ?int $serverId = null;

    /** auto, on or off */
    public string $enabled = 'auto';

    public string $loader = '';

    public string $mc = '';

    /** @var array<string, mixed> what the egg and the variables say, for the "Automatic:" line */
    #[Locked]
    public array $detected = [];

    public static function getNavigationLabel(): string
    {
        return (string) __('modboard::ui.admin_servers.nav');
    }

    public function getTitle(): string|Htmlable
    {
        return (string) __('modboard::ui.admin_servers.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && method_exists($user, 'isRootAdmin') && $user->isRootAdmin();
    }

    private function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function server(): Server
    {
        $this->guard();

        return Server::query()->findOrFail($this->serverId);
    }

    public function updatedServerId(): void
    {
        $this->guard();
        $this->enabled = 'auto';
        $this->loader = $this->mc = '';
        $this->detected = [];
        if ($this->serverId === null) {
            return;
        }
        $server = $this->server();
        $row = ServerSettings::query()->where('server_id', $server->id)->first();
        $this->enabled = match ($row?->enabled) {
            true => 'on', false => 'off', default => 'auto',
        };
        $this->loader = (string) $row?->loader;
        $this->mc = (string) $row?->mc;
        $this->detected = ServerQualifier::detect($server, false);
    }

    public function save(): void
    {
        $server = $this->server();
        $this->validate([
            'enabled' => ['required', 'in:auto,on,off'],
            'loader' => ['nullable', 'in:'.implode(',', ServerSettings::LOADERS)],
            'mc' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9._+-]*$/'],
        ]);
        $row = PackLinks::row((int) $server->id);
        $row->enabled = match ($this->enabled) {
            'on' => true, 'off' => false, default => null,
        };
        $row->loader = $this->loader !== '' ? $this->loader : null;
        $row->mc = trim($this->mc) !== '' ? trim($this->mc) : null;
        $row->save();
        Notification::make()->title(__('modboard::ui.admin_servers.saved'))->success()->send();
    }

    public function newLink(): void
    {
        $server = $this->server();
        PackLinks::regenerate((int) $server->id);
        Notification::make()->title(__('modboard::ui.players.new_link_done'))->success()->send();
    }

    /** Everything the view needs. Added in render() so it works however the parent page passes data. */
    public function render(): \Illuminate\Contracts\View\View
    {
        return parent::render()->with($this->pageData());
    }

    /** @return array<string, mixed> */
    protected function pageData(): array
    {
        $this->guard();

        return [
            'servers' => Server::query()->orderBy('name')->limit(1000)->pluck('name', 'id')->all(),
            'loaders' => ServerSettings::LOADERS,
        ];
    }
}
