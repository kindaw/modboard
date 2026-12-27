<x-filament-panels::page>
    @include('modboard::partials.styles')
    <style>
        .mb-cols{display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start}
        .mb-cols>.mb-main{flex:1 1 520px;min-width:0}
        .mb-cols>.mb-aside{flex:1 1 340px;min-width:0}
        /* A CSS animation restarts each time x-show reveals an element, so rows, commands and panels ease in by themselves. */
        @media (prefers-reduced-motion:no-preference){
            .mb-cols>div,.mb-cols .mb-mod,.mb-cols .mb-stack>.mb-stack,.mb-cols .mb-warnbox,.mb>section,.mb>section>.mb-stack{animation:mb-in .28s cubic-bezier(.2,.7,.3,1) backwards}
            .mb-cols .mb-mod:nth-child(2){animation-delay:.02s}.mb-cols .mb-mod:nth-child(3){animation-delay:.04s}.mb-cols .mb-mod:nth-child(4){animation-delay:.06s}
            .mb-cols .mb-mod:nth-child(5){animation-delay:.08s}.mb-cols .mb-mod:nth-child(n+6){animation-delay:.1s}
            .mb-cols{transition:opacity .2s ease}
            .mb .mb-seg button{transition:background-color .2s ease,color .2s ease,box-shadow .2s ease,transform .1s ease}
            .mb .mb-seg button:active{transform:scale(.94)}
            .mb .fi-btn{transition:transform .18s cubic-bezier(.3,1.6,.5,1),box-shadow .18s ease,filter .18s ease,background-color .18s ease}
            .mb .fi-btn:not(:disabled):hover{transform:translateY(-2px);box-shadow:0 8px 18px rgba(0,0,0,.28);filter:brightness(1.08)}
            .mb .fi-btn:not(:disabled):active{transform:translateY(0) scale(.95);box-shadow:0 2px 6px rgba(0,0,0,.25);transition-duration:.08s}
            .mb .fi-btn .fi-icon{transition:transform .25s cubic-bezier(.3,1.6,.5,1)}
            .mb .fi-btn:not(:disabled):hover .fi-icon{transform:scale(1.2) rotate(-8deg)}
            .mb .mb-seg button:hover{transform:translateY(-1px)}
            .mb .mb-mod{transition:box-shadow .15s ease,transform .15s ease}
            .mb .mb-mod:hover{transform:translateX(3px);box-shadow:inset 0 0 0 1px var(--mb-primary)}
        }
        /* still a checkbox underneath, so it keeps keyboard and screen reader support */
        .mb .mb-check input.mb-switch{appearance:none;flex:none;width:40px;height:22px;margin:0;border:0;border-radius:999px;cursor:pointer;background:var(--mb-line) none;box-shadow:inset 0 0 0 1px var(--mb-line);position:relative}
        .mb .mb-switch::after{content:'';position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.4)}
        .mb .mb-check input.mb-switch:checked{background:var(--mb-primary) none}
        .mb .mb-switch:checked::after{transform:translateX(18px)}
        .mb .mb-switch:focus-visible{outline:2px solid var(--mb-primary);outline-offset:2px}
        @media (prefers-reduced-motion:no-preference){.mb .mb-check input.mb-switch{transition:background-color .2s ease}.mb .mb-switch::after{transition:transform .22s cubic-bezier(.3,1.5,.5,1)}}
        .mb .mb-stack>.mb-track{flex:none} /* .mb-track is flex:1 for rows; in a column that squashes it to no height */
        @media (prefers-reduced-motion:no-preference){.mb .mb-track-fill.mb-glide{transition-property:width;transition-timing-function:cubic-bezier(.2,.6,.3,1)}}
        .mb .mb-searchbox:focus-within{outline:2px solid var(--mb-primary)}
        .mb .mb-track-fill.mb-fill{width:100%}
        @media (prefers-reduced-motion:no-preference){.mb .mb-track-fill.mb-fill{animation:mb-fill .9s ease-out}}
        @keyframes mb-fill{from{width:35%}}
        .mb-cols.mb-busy{opacity:.45;pointer-events:none}
        @keyframes mb-in{from{opacity:0;transform:translateY(8px)}}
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

        <div class="mb-cols" wire:loading.class="mb-busy" wire:target="setTab">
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
