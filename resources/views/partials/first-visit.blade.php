@php
    $loaderLabel = fn (string $l) => ['fabric' => 'Fabric', 'quilt' => 'Quilt', 'forge' => 'Forge', 'neoforge' => 'NeoForge'][$l] ?? $l;
@endphp

<div class="mb-stack" style="max-width:760px">
    <div class="mb-stack" style="gap:6px">
        <h1>{{ __('modboard::ui.first.title', ['server' => $server->name]) }}</h1>
        <p class="mb-muted">{{ __('modboard::ui.first.intro') }}</p>
    </div>

    @unless ($perm['manage'])
        <div class="mb-warnbox">{{ __('modboard::ui.first.no_permission') }}</div>
    @endunless

    <div class="mb-card mb-stack">
        <div>
            <label class="mb-label" for="mb-fv-loader">{{ __('modboard::ui.first.loader') }}</label>
            <select id="mb-fv-loader" class="mb-input" wire:model="fvLoader">
                <option value="">{{ __('modboard::ui.first.pick_loader') }}</option>
                @foreach ($loaders as $l)
                    <option value="{{ $l }}">
                        {{ $loaderLabel($l) }}{{ $fvSource['loaderFrom'] && $fvLoader === $l ? ' ('.__('modboard::ui.first.from_'.$fvSource['loaderFrom']).')' : '' }}
                    </option>
                @endforeach
            </select>
            @error('fvLoader') <p class="mb-sub" style="color:var(--mb-bad-t)">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="mb-label" for="mb-fv-mc">{{ __('modboard::ui.first.mc') }}</label>
            <input id="mb-fv-mc" type="text" class="mb-input" maxlength="32" wire:model="fvMc" placeholder="1.21.1">
            @if ($fvSource['mcFrom'])
                <p class="mb-sub">{{ __('modboard::ui.first.mc_from', ['variable' => $fvSource['mcFrom']]) }}</p>
            @endif
            @error('fvMc') <p class="mb-sub" style="color:var(--mb-bad-t)">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="mb-board" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
        @foreach (['scan' => 'tabler-search', 'csv' => 'tabler-upload', 'empty' => 'tabler-plus'] as $how => $icon)
            <section class="mb-card mb-stack" style="justify-content:space-between">
                <div class="mb-stack" style="gap:6px">
                    <h2>{{ __('modboard::ui.first.'.$how.'_title') }}</h2>
                    <p class="mb-muted">{{ __('modboard::ui.first.'.$how.'_text') }}</p>
                </div>
                <div>
                    <x-filament::button :color="$how === 'scan' ? 'primary' : 'gray'" :icon="$icon" wire:click="startList('{{ $how }}')" :disabled="! $perm['manage']">
                        {{ __('modboard::ui.first.'.$how.'_button') }}
                    </x-filament::button>
                </div>
            </section>
        @endforeach
    </div>
</div>
