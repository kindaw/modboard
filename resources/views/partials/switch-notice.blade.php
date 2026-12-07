@php
    $egg = ucfirst($switchNotice['loader']).' '.$switchNotice['mc'];
    $saved = ucfirst((string) $row->loader).' '.$row->mc;
@endphp

<div class="mb-banner" role="status" @if ($switchNotice['checking']) wire:poll.5s @endif>
    <div class="mb-stack" style="gap:4px">
        <strong>{{ __('modboard::ui.switch.title', ['egg' => $egg, 'saved' => $saved]) }}</strong>
        <span class="mb-muted">{{ __('modboard::ui.switch.text') }}</span>
        @if ($switchNotice['checking'])
            <span>{{ __('modboard::ui.switch.checking', ['egg' => $egg]) }}</span>
        @else
            <span>
                {{ __('modboard::ui.switch.counts', ['egg' => $egg, 'has' => $switchNotice['has'], 'no' => $switchNotice['no']]) }}
                @if ($switchNotice['unknown'] > 0)
                    {{ __('modboard::ui.switch.unknown', ['count' => $switchNotice['unknown']]) }}
                @endif
            </span>
        @endif
    </div>
    @if ($perm['manage'])
        <x-filament::button color="warning" wire:click="switchLoader" wire:loading.attr="disabled" wire:target="switchLoader">
            {{ __('modboard::ui.switch.button', ['egg' => $egg]) }}
        </x-filament::button>
    @endif
</div>
