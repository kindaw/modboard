@php
    $colorFor = ['server' => 'ok', 'both' => 'info', 'client' => 'warn'];
@endphp

<div class="mb-stack" wire:init="checkUpdates" @if (($updatesAskedAt ?? null) && now()->timestamp - $updatesAskedAt < 300) wire:poll.3s="checkUpdates" @endif>
    @if (! empty($switchNotice))
        @include('modboard::partials.switch-notice')
    @endif

    <div class="mb-banner">
        <span>
            {{ __('modboard::ui.board.banner', ['server' => $server->name]) }}
            @if (($waiting ?? 0) > 0)
                {{ __('modboard::ui.board.waiting', ['count' => $waiting]) }}
            @endif
        </span>
        @if (($waiting ?? 0) > 0)
            <x-filament::link tag="button" wire:click="setTab('apply')">{{ __('modboard::ui.board.review') }} &rarr;</x-filament::link>
        @endif
    </div>

    <div class="mb-row">
        <div class="mb-grow" style="max-width:420px">
            <label class="mb-label" for="mb-filter">{{ __('modboard::ui.board.filter') }}</label>
            <input id="mb-filter" type="search" class="mb-input" maxlength="100" wire:model.live.debounce.300ms="filterQ" placeholder="{{ __('modboard::ui.board.filter_placeholder') }}">
        </div>
        <div class="mb-row" style="align-self:flex-end">
            <button type="button" class="mb-chip" aria-pressed="{{ $onlyNotes ? 'true' : 'false' }}" wire:click="$toggle('onlyNotes')">
                {{ __('modboard::ui.board.notes_n', ['count' => $board['notes']]) }}
            </button>
            <button type="button" class="mb-chip" aria-pressed="{{ $onlyDisabled ? 'true' : 'false' }}" wire:click="$toggle('onlyDisabled')">
                {{ __('modboard::ui.board.disabled_n', ['count' => $board['disabled']]) }}
            </button>
        </div>
    </div>

    @if ($perm['manage'])
        <p class="mb-sub">{{ __('modboard::ui.board.drag_hint') }}</p>
    @endif

    <div class="mb-board" x-data="{ drag: null, over: null }">
        @foreach (['server', 'both', 'client'] as $side)
            <section class="mb-col" :class="{ 'mb-over': over === '{{ $side }}' }" aria-label="{{ __('modboard::ui.board.col_'.$side) }}"
                @if ($perm['manage'])
                    x-on:dragover.prevent="over = '{{ $side }}'"
                    x-on:dragleave="over = null"
                    x-on:drop.prevent="if (drag) { $wire.setSide(drag, '{{ $side }}') } drag = null; over = null"
                @endif
            >
                <div class="mb-col-head">
                    <h2>{{ __('modboard::ui.board.col_'.$side) }}</h2>
                    <span class="mb-badge mb-b-{{ $colorFor[$side] }}">{{ count($board['columns'][$side]) }}</span>
                </div>
                <p class="mb-sub">{{ __('modboard::ui.board.hint_'.$side) }}</p>

                <ul class="mb-list">
                    @forelse ($board['columns'][$side] as $m)
                        <li class="mb-mod {{ $m['disabled'] ? 'mb-off' : '' }}" wire:key="mod-{{ $m['key'] }}"
                            @if ($perm['manage'])
                                draggable="true"
                                x-on:dragstart="drag = @js($m['key']); $event.dataTransfer.setData('text/plain', drag); $event.dataTransfer.effectAllowed = 'move'"
                                x-on:dragend="drag = null; over = null"
                            @endif
                        >
                            <div class="mb-ico" aria-hidden="true">
                                @if ($m['icon'])
                                    <img src="{{ $m['icon'] }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                                @else
                                    {{ $m['initials'] }}
                                @endif
                            </div>
                            <div class="mb-grow">
                                <div class="mb-title">{{ $m['title'] }}</div>
                                <div class="mb-sub">{{ $m['version'] }} &middot; {{ __('modboard::strings.source.'.$m['src']) }}</div>
                                <div class="mb-badges">
                                    @if ($m['update'])
                                        <span class="mb-badge mb-b-info">{{ __('modboard::ui.board.update_to', ['version' => $m['update']]) }}</span>
                                    @endif
                                    @if ($m['pinned'])
                                        <span class="mb-badge mb-b-primary">{{ __('modboard::ui.board.pinned') }}</span>
                                    @endif
                                    @if ($m['disabled'])
                                        <span class="mb-badge mb-b-gray">{{ __('modboard::ui.board.disabled') }}</span>
                                    @endif
                                    @if ($m['isDep'])
                                        <span class="mb-badge mb-b-gray">{{ __('modboard::ui.board.dependency') }}</span>
                                    @endif
                                    @if ($m['local'])
                                        <span class="mb-badge mb-b-hand">{{ __('modboard::ui.board.own_jar') }}</span>
                                    @endif
                                    @if ($m['sideBy'] === 'you')
                                        <span class="mb-badge mb-b-gray">{{ __('modboard::ui.board.side_by_you') }}</span>
                                    @endif
                                    @if ($m['conflict'])
                                        <span class="mb-badge mb-b-warn" title="{{ __('modboard::ui.board.conflict_help') }}">&#9888; {{ __('modboard::ui.board.conflict') }}</span>
                                    @endif
                                    @if ($m['noFile'])
                                        <span class="mb-badge mb-b-bad" title="{{ __('modboard::ui.board.no_file_help') }}">{{ __('modboard::ui.board.no_file_for', ['loader' => ucfirst($m['noFile']['loader']), 'mc' => $m['noFile']['mc']]) }}</span>
                                    @endif
                                    @if ($m['depNote'])
                                        <span class="mb-badge mb-b-warn" title="{{ $m['depNote'] }}">&#9888; {{ $m['depNote'] }}</span>
                                    @endif
                                    @foreach ($m['missingDeps'] as $dep)
                                        @php
                                            [$depSrc, $depId] = array_pad(explode(':', $dep, 2), 2, '');
                                        @endphp
                                        @if ($perm['manage'] && in_array($depSrc, ['mr', 'cf'], true))
                                            {{-- Opens the version picker for the missing mod, like Download in Browse --}}
                                            <button type="button" class="mb-badge mb-b-bad" style="cursor:pointer" draggable="false"
                                                title="{{ __('modboard::ui.board.needs_add') }}"
                                                wire:click="openDownload({{ \Illuminate\Support\Js::from($depSrc) }}, {{ \Illuminate\Support\Js::from($depId) }})"
                                                wire:loading.attr="disabled" wire:target="openDownload">{{ __('modboard::ui.board.needs', ['dep' => $dep]) }} &#8599;</button>
                                        @else
                                            <span class="mb-badge mb-b-bad">{{ __('modboard::ui.board.needs', ['dep' => $dep]) }}</span>
                                        @endif
                                    @endforeach
                                    @if ($m['note'])
                                        <span class="mb-badge mb-b-gray" title="{{ $m['note'] }}">{{ __('modboard::ui.board.has_note') }}</span>
                                    @endif
                                </div>
                            </div>
                            <button type="button" class="mb-more" wire:click="openMod(@js($m['key']))" aria-label="{{ __('modboard::ui.board.open_mod', ['title' => $m['title']]) }}">&#8943;</button>
                        </li>
                    @empty
                        <li class="mb-sub">{{ __('modboard::ui.board.empty_col') }}</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    @if ($board['total'] === 0)
        <div class="mb-card mb-stack" style="align-items:flex-start">
            <h2>{{ __('modboard::ui.board.empty_title') }}</h2>
            <p class="mb-muted">{{ __('modboard::ui.board.empty_text') }}</p>
            @if ($perm['manage'])
                <x-filament::button icon="tabler-plus" wire:click="openBrowse" x-on:click="opening = true">{{ __('modboard::ui.board.add') }}</x-filament::button>
            @endif
        </div>
    @endif
</div>
