<x-filament-panels::page>
    @include('modboard::partials.styles')

    <div class="mb">
        @if ($screen === 'first')
            @include('modboard::partials.first-visit')
        @elseif ($screen === 'browse')
            @include($browseStyle === 'cards' ? 'modboard::partials.browse-cards' : 'modboard::partials.browse-list')
        @else
            {{-- "Add mod" flips opening at once, so Browse's skeleton shows while the server catches up. --}}
            <div x-data="{ opening: false }" style="display:contents" wire:key="mb-screen-board">
            <div :class="{ 'mb-hide': opening }" style="display:contents">
            <div class="mb-row mb-between" style="align-items:flex-end">
                <div class="mb-stack" style="gap:6px">
                    <h1>{{ __('modboard::ui.title') }}</h1>
                    <p class="mb-muted">
                        {{ __('modboard::ui.subtitle', ['loader' => ucfirst((string) $row->loader), 'mc' => (string) $row->mc, 'count' => $board['total']]) }}
                    </p>
                </div>
                @if ($tab === 'mods')
                    <div class="mb-row">
                        <x-filament::button color="gray" icon="tabler-download" wire:click="openExport">
                            {{ __('modboard::ui.board.export') }}
                        </x-filament::button>
                        @if ($perm['manage'])
                            <x-filament::button color="gray" icon="tabler-upload" wire:click="openImport">
                                {{ __('modboard::ui.board.import') }}
                            </x-filament::button>
                            <x-filament::button color="gray" icon="tabler-upload" x-on:click="$dispatch('open-modal', { id: 'mb-upload' })">
                                {{ __('modboard::ui.board.upload') }}
                            </x-filament::button>
                            @if ($board['updatable'] > 0)
                                <x-filament::button color="warning" icon="tabler-refresh" wire:click="updateAll" wire:loading.attr="disabled">
                                    {{ __('modboard::ui.board.update_all', ['count' => $board['updatable']]) }}
                                </x-filament::button>
                            @endif
                            <x-filament::button icon="tabler-plus" wire:click="openBrowse" x-on:click="opening = true">
                                {{ __('modboard::ui.board.add') }}
                            </x-filament::button>
                        @endif
                    </div>
                @endif
            </div>

            <div class="mb-tabs" role="tablist" aria-label="{{ __('modboard::ui.title') }}">
                @foreach (['mods' => 'tab_mods', 'apply' => 'tab_apply', 'history' => 'tab_history'] as $id => $label)
                    <button type="button" role="tab" class="mb-tab" aria-selected="{{ $tab === $id ? 'true' : 'false' }}" wire:click="setTab('{{ $id }}')">
                        {{ __('modboard::ui.'.$label) }}
                        @if ($id === 'apply' && ($waiting ?? 0) > 0)
                            <span class="mb-badge mb-b-warn">{{ $waiting }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            @if ($tab === 'mods')
                @include('modboard::partials.board')
            @elseif ($tab === 'apply')
                @include('modboard::partials.apply')
            @else
                @include('modboard::partials.history')
            @endif
            </div>
            <div class="mb-stack" style="gap:24px" x-show="opening" x-cloak aria-busy="true">
                <div class="mb-stack" style="gap:6px">
                    <div class="mb-sk" style="width:64px;height:20px"></div>
                    <h1>{{ __('modboard::ui.browse.title') }}</h1>
                    <p class="mb-muted">{{ __('modboard::ui.browse.showing', ['loader' => ucfirst((string) $row->loader), 'mc' => $row->mc]) }}</p>
                </div>
                <div class="mb-results mb-loading">
                    @include('modboard::partials.browse-skeleton', ['layout' => $browseStyle === 'cards' ? 'cards' : 'list'])
                </div>
            </div>
            </div>
        @endif
    </div>

    @if ($configured)
        @include('modboard::partials.modals')
    @endif
</x-filament-panels::page>
