<x-filament-panels::page>
    @include('modboard::partials.styles')

    <div class="mb">
        <div class="mb-stack" style="gap:6px;margin-bottom:16px">
            <h1>{{ __('modboard::ui.nav_sync') }}</h1>
        </div>

        @if ($perm['sync'])
            <div class="mb-tabs" role="tablist" aria-label="{{ __('modboard::ui.nav_sync') }}">
                @foreach (['link' => 'sync_tab_link', 'github' => 'sync_tab_github'] as $id => $label)
                    <button type="button" role="tab" class="mb-tab" aria-selected="{{ $tab === $id ? 'true' : 'false' }}" wire:click="setTab('{{ $id }}')">
                        {{ __('modboard::ui.'.$label) }}
                    </button>
                @endforeach
            </div>
        @endif

        @if ($tab === 'github')
            @include('modboard::partials.github')
        @else
            @include('modboard::partials.players')
        @endif
    </div>
</x-filament-panels::page>
