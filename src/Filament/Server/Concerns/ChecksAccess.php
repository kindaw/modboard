<?php

namespace Kindaw\Modboard\Filament\Server\Concerns;

use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Kindaw\Modboard\Exceptions\ModboardException;
use Kindaw\Modboard\Filament\Support\PackLinks;
use Kindaw\Modboard\Models\ServerSettings;

/**
 * Every Livewire action starts with allow(): public methods can be called by the browser with any
 * arguments, so the permission is checked here, on the server, for the server of this page
 * (never for an id the browser sends). Owners and admins pass every check (Pelican's User::can()).
 */
trait ChecksAccess
{
    private ?ServerSettings $rowCache = null;

    protected function server(): Server
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server, 404);

        return $server;
    }

    protected function row(): ServerSettings
    {
        return $this->rowCache ??= PackLinks::row((int) $this->server()->id);
    }

    protected function userCan(string $permission): bool
    {
        $user = auth()->user();

        return $user !== null && (bool) $user->can($permission, $this->server());
    }

    /** Stop with 403 unless the user has this permission (mods.view, mods.manage, mods.apply, control.stop, ...). */
    protected function allow(string ...$permissions): void
    {
        abort_unless(static::canAccess(), 403);
        foreach ($permissions as $p) {
            abort_unless($this->userCan($p), 403);
        }
    }

    /** The logged-in user (403 if there is none). */
    protected function actor(): \App\Models\User
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        return $user;
    }

    protected function userId(): int
    {
        return (int) auth()->id();
    }

    protected function notify(string $text, string $kind = 'success'): void
    {
        $n = Notification::make()->title($text);
        match ($kind) {
            'danger' => $n->danger(),
            'warning' => $n->warning(),
            default => $n->success(),
        };
        $n->send();
    }

    /**
     * Run an action; a problem the user should see (ModboardException) becomes a red notice.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T|null
     */
    protected function attempt(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (ModboardException $e) {
            $this->notify($e->getMessage(), 'danger');
        } catch (LockTimeoutException) {
            $this->notify(__('modboard::ui.errors.busy'), 'danger');
        }

        return null;
    }

    protected function openModal(string $id): void
    {
        $this->dispatch('open-modal', id: $id);
    }

    protected function closeModal(string $id): void
    {
        $this->dispatch('close-modal', id: $id);
    }
}
