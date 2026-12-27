<x-filament-panels::page>
    @include('modboard::partials.styles')
    <style>
        .mb-cols{display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start}
        .mb-cols>.mb-main{flex:1 1 520px;min-width:0}
        .mb-cols>.mb-aside{flex:1 1 340px;min-width:0}
    </style>

    <div class="mb">
        <div class="mb-row mb-between">
            <div class="mb-stack" style="gap:4px">
                <h1>{{ __('modboard::ui.nav_sync') }}</h1>
                <p class="mb-muted">{{ $server->name }}</p>
            </div>
            @if ($perm['sync'])
                <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.nav_sync') }}">
                    @foreach (['link' => 'sync_tab_link', 'github' => 'sync_tab_github'] as $id => $label)
                        <button type="button" aria-pressed="{{ $tab === $id ? 'true' : 'false' }}" wire:click="setTab('{{ $id }}')">{{ __('modboard::ui.'.$label) }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($tab === 'github')
            @include('modboard::partials.github')
        @endif

        <div class="mb-cols">
            <div class="mb-main" wire:key="list-{{ $tab }}">
                @include('modboard::partials.pack-list')
            </div>
            <div class="mb-aside mb-stack" style="gap:20px" wire:key="side-{{ $tab }}">
                @if ($tab === 'github')
                    @include('modboard::partials.push')
                @endif
                @include('modboard::partials.players')
            </div>
        </div>
    </div>
</x-filament-panels::page>
