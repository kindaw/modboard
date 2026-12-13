{{-- Browse, Modrinth style: filters on the left, results as a list. --}}
<div class="mb-stack" wire:key="mb-screen-browse">
    <div class="mb-row mb-between">
        <div class="mb-stack" style="gap:6px">
            <div><x-filament::link :href="$pageUrl" icon="tabler-arrow-left" wire:navigate>{{ __('modboard::ui.browse.back') }}</x-filament::link></div>
            <h1>{{ __('modboard::ui.browse.title') }}</h1>
            <p class="mb-muted">{{ __('modboard::ui.browse.showing', ['loader' => ucfirst((string) $row->loader), 'mc' => $row->mc]) }}</p>
        </div>
    </div>

    <div class="mb-browse">
        <aside class="mb-card">
            @include('modboard::partials.browse-filters', ['layout' => 'side'])
        </aside>

        <div class="mb-stack">
            <div class="mb-row">
                <div class="mb-grow" style="min-width:220px">
                    <label class="mb-label" for="mb-q">{{ __('modboard::ui.browse.search') }}</label>
                    <input id="mb-q" type="search" class="mb-input" maxlength="100" wire:model.live.debounce.400ms="bQ" placeholder="{{ ($bSrc === 'cf' && ! $cfAvailable) ? __('modboard::ui.browse.cf_key_placeholder') : __('modboard::ui.browse.search_placeholder') }}" @disabled($bSrc === 'cf' && ! $cfAvailable)>
                    @if ($bSrc === 'cf' && ! $cfAvailable)
                        <div class="mb-warnbox" role="status" style="margin-top:8px">{{ __('modboard::ui.browse.cf_key_needed') }}</div>
                    @endif
                </div>
                <div>
                    <label class="mb-label" for="mb-sort">{{ __('modboard::ui.browse.sort') }}</label>
                    <select id="mb-sort" class="mb-input" wire:model.live="bSort">
                        @foreach (['relevance', 'downloads', 'updated'] as $s)
                            <option value="{{ $s }}">{{ __('modboard::ui.browse.sort_'.$s) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-label" for="mb-per">{{ __('modboard::ui.browse.per_page') }}</label>
                    <select id="mb-per" class="mb-input" wire:model.live="bPer">
                        @foreach (\Kindaw\Modboard\Filament\Support\ModSearch::PER_PAGE as $n)
                            <option value="{{ $n }}">{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div wire:loading.delay wire:target="runSearch,bQ,bSrc,bSort,bSide,bCategory,bHide,bPer,goToPage" class="mb-sr" role="status">{{ __('modboard::ui.browse.searching') }}</div>

            @if ($bError)
                <div class="mb-errbox">{{ $bError }}</div>
            @endif

            @include('modboard::partials.browse-pages')

            <div class="mb-results{{ $bReady ? '' : ' mb-loading' }}" wire:loading.class.delay="mb-loading" wire:target="runSearch,bQ,bSrc,bSort,bSide,bCategory,bHide,bPer,goToPage" @if (! $bReady) wire:init="runSearch" @endif>
                @include('modboard::partials.browse-skeleton', ['layout' => 'list'])
                <ul class="mb-list mb-real">
                @forelse ($bHits as $h)
                    <li class="mb-result" wire:key="hit-{{ $h['key'] }}">
                        @include('modboard::partials.browse-hit', ['h' => $h, 'big' => 'mb-lg'])
                    </li>
                @empty
                    @unless ($bError || ($bSrc === 'cf' && ! $cfAvailable))
                        <li class="mb-card mb-muted">{{ __('modboard::ui.browse.none') }}</li>
                    @endunless
                @endforelse
            </ul>
            </div>

            @include('modboard::partials.browse-pages')
        </div>
    </div>
</div>
