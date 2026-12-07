{{-- One row of the version list in the Download dialog. Needs $v (a planner version entry), $dlVersionId, $dl, $row. --}}
@php
    $isSel = $v['versionId'] === $dlVersionId;
    $meta = collect([
        \Kindaw\Modboard\Filament\Support\Board::shortDate($v['date']),
        $v['fits'] ? '' : __('modboard::ui.download.built_for', ['mcs' => implode(', ', array_slice($v['gameVersions'], 0, 4)).(count($v['gameVersions']) > 4 ? ' …' : '')]),
    ])->filter()->implode(' · ');
    $chan = ['release' => 'mb-b-ok', 'beta' => 'mb-b-warn', 'alpha' => 'mb-b-bad'][$v['type']] ?? 'mb-b-gray';
@endphp
<li role="none" wire:key="dl-opt-{{ $v['versionId'] }}">
    <button type="button" role="option" class="mb-opt" aria-selected="{{ $isSel ? 'true' : 'false' }}" data-mb-opt
        x-on:click="open = false; $wire.set('dlVersionId', {{ \Illuminate\Support\Js::from($v['versionId']) }}); $nextTick(() => $refs.trigger.focus())">
        <span class="mb-opt-check" aria-hidden="true">@if ($isSel)&#10003;@endif</span>
        <span class="mb-opt-main">
            <span class="mb-opt-line">
                <span class="mb-mono" style="font-weight:500">{{ $v['version'] }}</span>
                <span class="mb-badge {{ $chan }}">{{ $v['type'] }}</span>
                @if ($v['versionId'] === $dl['defaultVersionId'])<span class="mb-newest">{{ __('modboard::ui.download.newest') }}</span>@endif
                @if (! $v['fits'])<span class="mb-badge mb-b-warn">&#9888; {{ __('modboard::ui.download.not_for', ['mc' => $row->mc]) }}</span>@endif
            </span>
            <span class="mb-sub">{{ $meta }}</span>
        </span>
        <span class="mb-sub" style="white-space:nowrap">{{ \Kindaw\Modboard\Filament\Support\Board::fileSize($v['size']) }}</span>
    </button>
</li>
