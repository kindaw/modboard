<x-filament-panels::page>
    @include('modboard::partials.styles')

    <div class="mb" style="max-width:760px">
        <p class="mb-muted">{{ __('modboard::ui.admin_servers.intro') }}</p>

        <div class="mb-card mb-stack">
            <div>
                <label class="mb-label" for="mb-srv">{{ __('modboard::ui.admin_servers.server') }}</label>
                <select id="mb-srv" class="mb-input" wire:model.live="serverId">
                    <option value="">{{ __('modboard::ui.admin_servers.pick') }}</option>
                    @foreach ($servers as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        @if ($serverId)
            <div class="mb-card mb-stack">
                <h2>{{ __('modboard::ui.admin_servers.page') }}</h2>
                <div>
                    <label class="mb-label" for="mb-enabled">{{ __('modboard::ui.admin_servers.show') }}</label>
                    <select id="mb-enabled" class="mb-input" wire:model="enabled">
                        <option value="auto">{{ __('modboard::ui.admin_servers.auto') }}</option>
                        <option value="on">{{ __('modboard::ui.admin_servers.on') }}</option>
                        <option value="off">{{ __('modboard::ui.admin_servers.off') }}</option>
                    </select>
                    <p class="mb-sub">
                        @if (($detected['minecraft'] ?? false) && ! ($detected['proxy'] ?? false) && ($detected['loader'] ?? null))
                            {{ __('modboard::ui.admin_servers.auto_yes', ['loader' => $detected['loader'], 'from' => __('modboard::ui.first.from_'.$detected['loaderFrom'])]) }}
                        @else
                            {{ __('modboard::ui.admin_servers.auto_no') }}
                        @endif
                    </p>
                </div>
                <div>
                    <label class="mb-label" for="mb-loader">{{ __('modboard::ui.first.loader') }}</label>
                    <select id="mb-loader" class="mb-input" wire:model="loader">
                        <option value="">{{ __('modboard::ui.admin_servers.unset') }}</option>
                        @foreach ($loaders as $l)
                            <option value="{{ $l }}">{{ ucfirst($l) }}</option>
                        @endforeach
                    </select>
                    @error('loader') <p class="mb-sub" style="color:var(--mb-bad-t)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-label" for="mb-mc">{{ __('modboard::ui.first.mc') }}</label>
                    <input id="mb-mc" type="text" class="mb-input" maxlength="32" wire:model="mc" placeholder="1.21.1">
                    @if ($detected['mcFrom'] ?? null)
                        <p class="mb-sub">{{ __('modboard::ui.first.mc_from', ['variable' => $detected['mcFrom']]) }}</p>
                    @endif
                    @error('mc') <p class="mb-sub" style="color:var(--mb-bad-t)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-filament::button wire:click="save">{{ __('modboard::ui.admin_servers.save') }}</x-filament::button>
                </div>
            </div>

            <div class="mb-card mb-stack">
                <h2>{{ __('modboard::ui.admin_servers.pack') }}</h2>
                <p class="mb-muted">{{ __('modboard::ui.admin_servers.pack_help') }}</p>
                <div>
                    <x-filament::button color="danger" outlined wire:click="newLink" wire:confirm="{{ __('modboard::ui.players.new_link_confirm') }}">
                        {{ __('modboard::ui.admin_servers.new_link') }}
                    </x-filament::button>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
