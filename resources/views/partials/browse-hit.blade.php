{{-- One search result. Needs $h, $row, $perm, and $big (icon size class). Everything is escaped; the icon only if it is https. --}}
@php
    $icon = \Kindaw\Modboard\Filament\Support\Board::safeIcon($h['icon']);
    $updated = null;
    if ($h['updated'] !== '') {
        try { $updated = \Illuminate\Support\Carbon::parse($h['updated'])->diffForHumans(); } catch (\Throwable) { $updated = null; }
    }
    $page = \Kindaw\Modboard\Filament\Support\Board::isSecureUrl($h['url']) ? $h['url'] : null;
@endphp

@if ($page)
    <a class="mb-ico {{ $big }} mb-hit-link" href="{{ $page }}" target="_blank" rel="noopener noreferrer" tabindex="-1" aria-hidden="true">
@else
    <div class="mb-ico {{ $big }}" aria-hidden="true">
@endif
    @if ($icon)
        <img src="{{ $icon }}" alt="" loading="lazy" referrerpolicy="no-referrer">
    @else
        {{ \Kindaw\Modboard\Filament\Support\Board::initials($h['title']) }}
    @endif
@if ($page)
    </a>
@else
    </div>
@endif
<div class="mb-grow mb-stack" style="gap:6px">
    <div>
        @if ($page)
            <a class="mb-title mb-hit-link" style="display:inline" href="{{ $page }}" target="_blank" rel="noopener noreferrer" title="{{ __('modboard::ui.browse.mod_page') }}">{{ $h['title'] }}</a>
        @else
            <span class="mb-title" style="display:inline">{{ $h['title'] }}</span>
        @endif
        @if ($h['author'] !== '')
            <span class="mb-sub">{{ __('modboard::ui.browse.by', ['author' => $h['author']]) }}</span>
        @endif
    </div>
    <p class="mb-clamp">{{ $h['desc'] }}</p>
    <div class="mb-badges">
        <span class="mb-badge mb-b-ok" title="{{ __('modboard::ui.browse.fits_help') }}">&#10003; {{ __('modboard::ui.browse.fits', ['loader' => ucfirst((string) $row->loader), 'mc' => $row->mc]) }}</span>
        @if ($h['side'])
            <span class="mb-badge mb-b-gray">{{ __('modboard::ui.browse.runs_'.$h['side']) }}</span>
        @endif
        @foreach (array_slice($h['categories'], 0, 3) as $c)
            <span class="mb-badge mb-b-gray">{{ $c }}</span>
        @endforeach
        <span class="mb-sub">{{ __('modboard::ui.browse.downloads', ['n' => \Illuminate\Support\Number::abbreviate($h['downloads'], maxPrecision: 1)]) }}</span>
        @if ($updated)
            <span class="mb-sub">{{ __('modboard::ui.browse.updated', ['when' => $updated]) }}</span>
        @endif
    </div>
</div>
<div style="align-self:center">
    @if ($h['inList'])
        <span class="mb-badge mb-b-gray">{{ __('modboard::ui.browse.in_list') }}</span>
    @elseif ($perm['manage'])
        <x-filament::button size="sm" icon="tabler-download" wire:click="openDownload({{ \Illuminate\Support\Js::from($h['src']) }}, {{ \Illuminate\Support\Js::from($h['id']) }})" wire:loading.attr="disabled" wire:target="openDownload({{ \Illuminate\Support\Js::from($h['src']) }}, {{ \Illuminate\Support\Js::from($h['id']) }})">
            {{ __('modboard::ui.browse.download') }}
        </x-filament::button>
    @endif
</div>
