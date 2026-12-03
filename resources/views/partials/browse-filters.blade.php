{{-- Shared by both Browse styles. $layout is "side" (Modrinth style) or "bar" (cards). --}}
<div class="{{ $layout === 'side' ? 'mb-side' : 'mb-stack' }}">
    <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.browse.source') }}">
        <button type="button" aria-pressed="{{ $bSrc === 'mr' ? 'true' : 'false' }}" wire:click="$set('bSrc', 'mr')">Modrinth</button>
        <button type="button" aria-pressed="{{ $bSrc === 'cf' ? 'true' : 'false' }}" wire:click="$set('bSrc', 'cf')">CurseForge</button>
    </div>

    @if ($layout === 'side')
        <div>
            <h3>{{ __('modboard::ui.browse.game_version') }}</h3>
            <div class="mb-row" style="gap:8px;margin-top:6px">
                <span class="mb-badge mb-b-primary">{{ $row->mc }}</span>
                <span class="mb-sub">{{ __('modboard::ui.browse.from_server') }}</span>
            </div>
        </div>
        <div>
            <h3>{{ __('modboard::ui.browse.loader') }}</h3>
            <div class="mb-row" style="gap:8px;margin-top:6px">
                <span class="mb-badge mb-b-primary">{{ ucfirst((string) $row->loader) }}</span>
                <span class="mb-sub">{{ __('modboard::ui.browse.from_server') }}</span>
            </div>
        </div>
    @endif

    <div>
        @if ($layout === 'side')<h3>{{ __('modboard::ui.browse.runs_on') }}</h3>@endif
        @if ($layout === 'bar')<label class="mb-label" for="mb-side-{{ $layout }}">{{ __('modboard::ui.browse.runs_on') }}</label>@endif
        @if ($layout === 'side')
            <div class="mb-stack" style="gap:6px;margin-top:6px">
                @foreach (['any', 'server', 'both', 'client'] as $s)
                    <label class="mb-check">
                        <input type="radio" name="mb-runs-on" value="{{ $s }}" wire:model.live="bSide" @disabled($bSrc === 'cf')>
                        {{ __('modboard::ui.browse.side_'.$s) }}
                    </label>
                @endforeach
            </div>
        @else
            <select id="mb-side-{{ $layout }}" class="mb-input" wire:model.live="bSide" @disabled($bSrc === 'cf')>
                @foreach (['any', 'server', 'both', 'client'] as $s)
                    <option value="{{ $s }}">{{ __('modboard::ui.browse.side_'.$s) }}</option>
                @endforeach
            </select>
        @endif
    </div>

    @if ($layout === 'side')
        <div>
            <h3>{{ __('modboard::ui.browse.category') }}</h3>
            <p class="mb-sub">{{ __('modboard::ui.browse.category_experiment') }}</p>
            <div class="mb-stack" style="gap:6px;margin-top:6px">
                <label class="mb-check">
                    <input type="radio" name="mb-category" value="" wire:model.live="bCategory" @disabled($bSrc === 'cf')>
                    {{ __('modboard::ui.browse.category_any') }}
                </label>
                @foreach ($categories as $c)
                    <label class="mb-check">
                        <input type="radio" name="mb-category" value="{{ $c }}" wire:model.live="bCategory" @disabled($bSrc === 'cf')>
                        {{ __('modboard::ui.browse.categories.'.$c) }}
                    </label>
                @endforeach
            </div>
        </div>
    @endif

    <label class="mb-check">
        <input type="checkbox" wire:model.live="bHide">
        {{ __('modboard::ui.browse.hide_in_list') }}
    </label>
</div>
