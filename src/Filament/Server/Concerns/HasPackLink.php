<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use Kindaw\Modboard\Filament\Support\PackLinks;
use Kindaw\Modboard\Models\ServerSettings;

/** Pack link tab of the Modsync page. A new link needs mods.manage; looking needs mods.view. */
trait HasPackLink
{
    /** The old pack link stops working. */
    public function newPackLink(): void
    {
        $this->allow('mods.manage');
        PackLinks::regenerate((int) $this->server()->id);
        $this->rowCache = null;
        $this->notify(__('modboard::ui.players.new_link_done'));
    }

    /** @return array<string, mixed> */
    protected function playersData(): array
    {
        $row = $this->row();
        $token = (string) ($row instanceof ServerSettings ? $row->makeVisible('pack_token')->pack_token : '');
        $url = PackLinks::packUrl($token);

        return [
            'packUrl' => $url,
            'zipUrl' => PackLinks::zipUrl($token),
            'prism' => PackLinks::prismCommand($url),
            'atlUnix' => PackLinks::atLauncherCommandUnix($url),
            'prismUnix' => PackLinks::prismCommandUnix($url),
            'atl' => PackLinks::atLauncherCommand($url),
        ];
    }
}
