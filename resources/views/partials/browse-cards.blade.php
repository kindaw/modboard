{{-- Browse, card grid. Follows the BrowseV1 design: title and source switch on top, one search row, category chips, a card grid. Same filters and behaviour as the list style. --}}
@php
    $cfBlocked = $bSrc === 'cf' && ! $cfAvailable;
@endphp
<div class="mb-stack" style="gap:24px" wire:key="mb-screen-browse">
    <div class="mb-bhead">
        <div class="mb-stack" style="gap:6px">
            <div><x-filament::link :href="$pageUrl" icon="tabler-arrow-left" wire:navigate>{{ __('modboard::ui.browse.back') }}</x-filament::link></div>
            <h1>{{ __('modboard::ui.browse.title') }}</h1>
            <p class="mb-muted">{{ __('modboard::ui.browse.showing', ['loader' => ucfirst((string) $row->loader), 'mc' => $row->mc]) }}</p>
        </div>
        <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.browse.source') }}">
            <button type="button" aria-pressed="{{ $bSrc === 'mr' ? 'true' : 'false' }}" wire:click="$set('bSrc', 'mr')">Modrinth</button>
            <button type="button" aria-pressed="{{ $bSrc === 'cf' ? 'true' : 'false' }}" wire:click="$set('bSrc', 'cf')">CurseForge</button>
        </div>
    </div>

    <div class="mb-bar">
        <div class="mb-searchbox">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M3 10a7 7 0 1 0 14 0a7 7 0 1 0-14 0M21 21l-6-6"></path></svg>
            <label for="mb-q" class="mb-sr">{{ __('modboard::ui.browse.search') }}</label>
            <input id="mb-q" type="search" maxlength="100" wire:model.live.debounce.400ms="bQ" placeholder="{{ $cfBlocked ? __('modboard::ui.browse.cf_key_placeholder') : __('modboard::ui.browse.search_placeholder') }}" @disabled($cfBlocked)>
        </div>
        <label class="mb-pill">{{ __('modboard::ui.browse.runs_on') }}
            <select wire:model.live="bSide" @disabled($bSrc === 'cf')>
                @foreach (['any', 'server', 'both', 'client'] as $s)
                    <option value="{{ $s }}">{{ __('modboard::ui.browse.side_'.$s) }}</option>
                @endforeach
            </select>
        </label>
        <label class="mb-pill">{{ __('modboard::ui.browse.sort') }}
            <select wire:model.live="bSort">
                @foreach (['relevance', 'downloads', 'updated'] as $s)
                    <option value="{{ $s }}">{{ __('modboard::ui.browse.sort_'.$s) }}</option>
                @endforeach
            </select>
        </label>
        <label class="mb-check" style="min-height:44px">
            <input type="checkbox" wire:model.live="bHide">
            {{ __('modboard::ui.browse.hide_in_list') }}
        </label>
    </div>
    @if ($cfBlocked)
        <div class="mb-warnbox" role="status">{{ __('modboard::ui.browse.cf_key_needed') }}</div>
    @endif

    <div class="mb-row" style="gap:8px" role="group" aria-label="{{ __('modboard::ui.browse.category') }}">
        <button type="button" class="mb-chip" aria-pressed="{{ $bCategory === '' ? 'true' : 'false' }}" wire:click="$set('bCategory', '')" @disabled($bSrc === 'cf')>{{ __('modboard::ui.browse.category_any') }}</button>
        @foreach ($categories as $c)
            <button type="button" class="mb-chip" aria-pressed="{{ $bCategory === $c ? 'true' : 'false' }}" wire:click="$set('bCategory', '{{ $c }}')" @disabled($bSrc === 'cf')>{{ __('modboard::ui.browse.categories.'.$c) }}</button>
        @endforeach
        <div style="margin-left:auto">@include('modboard::partials.browse-pages')</div>
    </div>

    <div wire:loading.delay wire:target="runSearch,bQ,bSrc,bSort,bSide,bCategory,bHide,bPer,goToPage" class="mb-sr" role="status">{{ __('modboard::ui.browse.searching') }}</div>

    @if ($bError)
        <div class="mb-errbox">{{ $bError }}</div>
    @endif

    <div class="mb-results{{ $bReady ? '' : ' mb-loading' }}" wire:loading.class.delay="mb-loading" wire:target="runSearch,bQ,bSrc,bSort,bSide,bCategory,bHide,bPer,goToPage" @if (! $bReady) wire:init="runSearch" @endif>
        @include('modboard::partials.browse-skeleton', ['layout' => 'cards'])
        <ul class="mb-bgrid mb-real">
        @forelse ($bHits as $h)
            @php
                $icon = \Kindaw\Modboard\Filament\Support\Board::safeIcon($h['icon']);
                $page = \Kindaw\Modboard\Filament\Support\Board::isSecureUrl($h['url']) ? $h['url'] : null;
                $updated = null;
                if ($h['updated'] !== '') {
                    try { $updated = \Illuminate\Support\Carbon::parse($h['updated'])->diffForHumans(); } catch (\Throwable) { $updated = null; }
                }
            @endphp
            <li class="mb-bcard" wire:key="hit-{{ $h['key'] }}">
                <div class="mb-row" style="gap:14px;flex-wrap:nowrap">
                    @if ($page)
                        <a class="mb-ico mb-lg mb-hit-link" href="{{ $page }}" target="_blank" rel="noopener noreferrer" tabindex="-1" aria-hidden="true">
                    @else
                        <div class="mb-ico mb-lg" aria-hidden="true">
                    @endif
                        @if ($icon)
                            <img src="{{ $icon }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                        @else
                            {{ \Kindaw\Modboard\Filament\Support\Board::initials($h['title']) }}
                        @endif
                    @if ($page) </a> @else </div> @endif
                    <div class="mb-stack" style="gap:0;min-width:0">
                        @if ($page)
                            <a class="mb-title mb-hit-link" href="{{ $page }}" target="_blank" rel="noopener noreferrer" title="{{ __('modboard::ui.browse.mod_page') }}">{{ $h['title'] }}</a>
                        @else
                            <span class="mb-title">{{ $h['title'] }}</span>
                        @endif
                        @if ($h['author'] !== '')
                            <span class="mb-sub">{{ __('modboard::ui.browse.by', ['author' => $h['author']]) }}</span>
                        @endif
                    </div>
                </div>
                <p class="mb-clamp mb-grow">{{ $h['desc'] }}</p>
                <div class="mb-badges">
                    @if ($h['side'])
                        <span class="mb-badge mb-b-gray">{{ __('modboard::ui.browse.runs_'.$h['side']) }}</span>
                    @endif
                    @foreach (array_slice($h['categories'], 0, 3) as $c)
                        <span class="mb-badge mb-b-gray">{{ $c }}</span>
                    @endforeach
                </div>
                <div class="mb-bfoot">
                    <span class="mb-stack mb-sub mb-grow" style="gap:0">
                        <span>{{ __('modboard::ui.browse.downloads', ['n' => \Illuminate\Support\Number::abbreviate($h['downloads'], maxPrecision: 1)]) }}</span>
                        @if ($updated)<span>{{ __('modboard::ui.browse.updated', ['when' => $updated]) }}</span>@endif
                    </span>
                    @if ($h['inList'])
                        <span class="mb-badge mb-b-ok">&#10003; {{ __('modboard::ui.browse.in_list') }}</span>
                    @elseif ($perm['manage'])
                        <x-filament::button size="sm" icon="tabler-download" wire:click="openDownload({{ \Illuminate\Support\Js::from($h['src']) }}, {{ \Illuminate\Support\Js::from($h['id']) }})" wire:loading.attr="disabled" wire:target="openDownload({{ \Illuminate\Support\Js::from($h['src']) }}, {{ \Illuminate\Support\Js::from($h['id']) }})">
                            {{ __('modboard::ui.browse.download') }}
                        </x-filament::button>
                    @endif
                </div>
            </li>
        @empty
            @unless ($bError || $cfBlocked)
                <li class="mb-card mb-muted" style="grid-column:1/-1;list-style:none">{{ __('modboard::ui.browse.none') }}</li>
            @endunless
        @endforelse
    </ul>
    </div>

    @include('modboard::partials.browse-pages', ['per' => true])
</div>
