{{-- Search and filters run in the browser; the rows come from the server. --}}
<section class="mb-card mb-stack" x-data="{ q: '', f: 'all', none: false }"
    x-effect="q; f; $nextTick(() => none = ! [...$refs.list.children].some((li) => li.style.display !== 'none'))">
    <div class="mb-row mb-between">
        <h2>{{ __('modboard::ui.sync.list') }}</h2>
        <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.sync.filter') }}">
            @foreach (array_filter(['all' => 'all', 'changed' => $baseline === null ? null : 'changed', 'out' => 'left_out']) as $id => $label)
                <button type="button" style="min-width:0" x-on:click="f = '{{ $id }}'" x-bind:aria-pressed="f === '{{ $id }}'">{{ __('modboard::ui.sync.'.$label) }}</button>
            @endforeach
        </div>
    </div>
    <div class="mb-searchbox" style="flex:none">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M3 10a7 7 0 1 0 14 0a7 7 0 1 0-14 0M21 21l-6-6"></path></svg>
        <input type="search" x-model="q" aria-label="{{ __('modboard::ui.sync.search') }}" placeholder="{{ __('modboard::ui.sync.search') }}">
    </div>
    <ul class="mb-list" x-ref="list">
        @foreach ($rows as $r)
            <li class="mb-mod {{ $r['out'] ? 'mb-off' : '' }}" data-name="{{ mb_strtolower($r['name']) }}" data-changed="{{ $r['change'] !== '' ? 1 : 0 }}" data-out="{{ $r['out'] ? 1 : 0 }}"
                x-show="$el.dataset.name.includes(q.toLowerCase()) && (f === 'all' || (f === 'out' ? $el.dataset.out === '1' : $el.dataset.changed === '1'))">
                @php $tag = $r['url'] ? 'a' : 'span'; @endphp
                {{-- the name is the link keyboards and screen readers get; the icon is the same link for the mouse --}}
                <{{ $tag }} class="mb-ico {{ $r['url'] ? 'mb-hit-link' : '' }}" aria-hidden="true" @if ($r['url']) href="{{ $r['url'] }}" target="_blank" rel="noopener noreferrer" tabindex="-1" @endif>
                    @if ($r['icon'])
                        <img src="{{ $r['icon'] }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                    @else
                        {{ \Kindaw\Modboard\Filament\Support\Board::initials($r['name']) }}
                    @endif
                </{{ $tag }}>
                <span class="mb-grow">
                    @if ($r['url'])
                        <a class="mb-title mb-hit-link" style="display:block" href="{{ $r['url'] }}" target="_blank" rel="noopener noreferrer">{{ $r['name'] }}</a>
                    @else
                        <span class="mb-title" style="display:block">{{ $r['name'] }}</span>
                    @endif
                    <span class="mb-sub">{{ $r['note'] }}</span>
                </span>
                @if ($r['change'] !== '')
                    <span class="mb-badge {{ ['added' => 'mb-b-ok', 'updated' => 'mb-b-info', 'removed' => 'mb-b-bad'][$r['change']] }}">{{ __('modboard::ui.sync.'.$r['change']) }}</span>
                @endif
                @if ($r['side'] !== '')
                    <span class="mb-badge mb-b-gray">{{ ucfirst($r['side']) }}</span>
                @endif
            </li>
        @endforeach
    </ul>
    <p class="mb-muted" x-show="none" x-cloak>{{ __('modboard::ui.sync.none') }}</p>
</section>
