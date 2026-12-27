<section class="mb-card mb-stack" x-data="{ confirm: false }">
    <h2>{{ __('modboard::ui.github.push') }}</h2>
    <p class="mb-sub">{{ __('modboard::ui.github.push_help', ['count' => $ghCount]) }}</p>
    @if ($baseline !== null)
        @php $changes = array_count_values(array_filter(array_column($rows, 'change'))); @endphp
        <div class="mb-badges">
            @foreach (['added' => 'mb-b-ok', 'updated' => 'mb-b-info', 'removed' => 'mb-b-bad'] as $kind => $class)
                <span class="mb-badge {{ $class }}">{{ $changes[$kind] ?? 0 }} {{ __('modboard::ui.sync.'.$kind) }}</span>
            @endforeach
        </div>
    @elseif ($ghPushedAt)
        <p class="mb-sub">{{ __('modboard::ui.sync.no_baseline') }}</p>
    @endif
    @if ($ghJars)
        <p class="mb-sub">{{ __('modboard::ui.sync.uploads', ['count' => count($ghJars), 'size' => number_format($ghJarSize / 1048576, 1)]) }}</p>
    @endif
    @if ($ghSkipped && $ghRepoName !== '')
        <p class="mb-sub">{{ __('modboard::ui.github.skipped', ['list' => implode(', ', $ghSkipped)]) }}</p>
    @endif

    <div class="mb-stack" wire:loading.remove wire:target="pushGithub">
        @if ($ghDone !== '')
            <div class="mb-row" style="flex-wrap:nowrap">
                <div class="mb-track"><div class="mb-track-fill mb-ok mb-fill"></div></div>
                <span class="mb-pct">100%</span>
            </div>
            <div class="mb-okbox" role="status">{{ $ghDone }}</div>
        @endif
        @if ($ghJars)
            <x-filament::button icon="tabler-brand-github" x-show="! confirm" x-on:click="confirm = true" :disabled="! $ghHasToken">{{ __('modboard::ui.github.push') }}</x-filament::button>
            <div class="mb-stack" x-show="confirm" x-cloak>
                <div class="mb-warnbox">{{ __('modboard::ui.sync.public_warning', ['list' => implode(', ', $ghJars)]) }}</div>
                <div class="mb-row">
                    <x-filament::button wire:click="pushGithub" x-on:click="confirm = false">{{ __('modboard::ui.sync.upload_push') }}</x-filament::button>
                    <x-filament::button color="gray" x-on:click="confirm = false">{{ __('modboard::ui.cancel') }}</x-filament::button>
                </div>
            </div>
        @else
            <x-filament::button icon="tabler-brand-github" wire:click="pushGithub" :disabled="! $ghHasToken">{{ __('modboard::ui.github.push') }}</x-filament::button>
        @endif
    </div>

    <div class="mb-stack" wire:loading.flex wire:target="pushGithub">
        {{-- one bar that stays on the page, so CSS can glide it; the push streams only the label and the number --}}
        <div class="mb-stack" x-data="{ pct: 0 }" x-init="new MutationObserver(() => pct = Number($refs.pct.textContent) || 0).observe($refs.pct, { childList: true, characterData: true, subtree: true })">
            <span role="status" wire:stream="push-label">{{ __('modboard::ui.github.stage_read') }}</span>
            <div class="mb-row" style="flex-wrap:nowrap">
                <div class="mb-track"><div class="mb-track-fill mb-live mb-glide" x-bind:style="{ width: (pct === 5 ? 35 : pct) + '%', transitionDuration: pct === 5 ? '6s' : '.8s' }" style="width:0"></div></div>
                <span class="mb-pct"><span x-ref="pct" wire:stream="push-pct">0</span>%</span>
            </div>
        </div>
        <p class="mb-sub">{{ __('modboard::ui.sync.keep_open') }}</p>
    </div>
</section>
