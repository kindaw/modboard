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
use Kindaw\Modboard\Filament\Support\Board;
use Kindaw\Modboard\Filament\Support\ServerQualifier;
use Kindaw\Modboard\Models\Mod;
use Kindaw\Modboard\Services\PackwizExporter;
use Kindaw\Modboard\Services\SideResolver;

/**
 * The Modsync page of a server: get the packwiz pack to players, by a secret URL (Pack link tab,
 * mods.view) or by pushing it to a private GitHub repo (GitHub sync tab, mods.sync).
 * Shown on the same servers as Modboard.
 */
class Modsync extends Page
{
    use ChecksAccess;
    use HasGithub;
    use HasPackLink;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-refresh';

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

    /**
     * Every mod of the list and whether players get it; with a baseline (the last push) also what a push would change.
     *
     * @param  array<string, string>  $inPack  key => hash
     * @param  ?array<string, array{0: string, 1: string}>  $baseline
     * @return list<array{name: string, icon: ?string, url: ?string, note: string, side: string, change: string, out: bool}>
     */
    private function packRows(array $inPack, ?array $baseline, string $tab): array
    {
        $mods = Mod::query()->where('server_id', $this->server()->id)->orderBy('title')->get();
        $sides = SideResolver::forMods($mods->all());
        $rows = [];
        foreach ($mods as $m) {
            $side = $sides[$m->key][0] ?? 'both';
            $out = ! isset($inPack[$m->key]);
            $old = $baseline[$m->key] ?? null;
            $change = match (true) {
                $baseline === null => '',
                $out => $old ? 'removed' : '',
                $old === null => 'added',
                $old[1] !== $inPack[$m->key] => 'updated',
                default => '',
            };
            $note = match (true) {
                $m->disabled => __('modboard::ui.sync.note_off'),
                $side === 'server' => __('modboard::ui.sync.note_server'),
                $out => __('modboard::ui.sync.note_own_'.($tab === 'github' && ! $this->row()->github_repo ? 'norepo' : $tab)),
                $m->src === 'local' => __('modboard::ui.sync.note_own'),
                default => ($m->src === 'mr' ? 'Modrinth' : 'CurseForge').' · '.$m->version,
            };
            $rows[] = ['name' => $m->title, 'icon' => Board::safeIcon($m->icon), 'url' => Board::isSecureUrl($m->url) ? $m->url : null, 'note' => (string) $note, 'side' => $side, 'change' => $change, 'out' => $out];
        }
        // Mods deleted from the list since the last push.
        foreach (array_diff_key($baseline ?? [], $mods->keyBy('key')->all()) as [$title]) {
            $rows[] = ['name' => $title, 'icon' => null, 'url' => null, 'note' => (string) __('modboard::ui.sync.note_gone'), 'side' => '', 'change' => 'removed', 'out' => true];
        }

        return $rows;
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
            $list = $this->row()->replicate();
            $list->loader = null; // only the mod list is needed: skip the loader version lookup (network)
            $data['packMods'] = app(PackwizExporter::class)->build($list, (string) $this->server()->name,
                Mod::query()->where('server_id', $this->server()->id)->get(), clientOnly: true)['mods'];
            $data['baseline'] = null;
        }
        $data['rows'] = $this->packRows($data['packMods'], $data['baseline'], $this->tab);

        return parent::render()->with($data);
    }
}
