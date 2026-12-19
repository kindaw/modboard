<div class="mb-stack">
    <p class="mb-muted">{{ __('modboard::ui.github.intro') }}</p>

    <section class="mb-card mb-stack">
        <div class="mb-row" style="flex-wrap:wrap">
            <label class="mb-grow mb-stack" style="gap:4px">
                <span class="mb-sub">{{ __('modboard::ui.github.repo') }}</span>
                <input type="text" class="mb-input mb-mono" wire:model="ghRepo" maxlength="300" placeholder="owner/name or https://github.com/owner/name" autocomplete="off">
            </label>
            <label class="mb-stack" style="gap:4px">
                <span class="mb-sub">{{ __('modboard::ui.github.branch') }}</span>
                <input type="text" class="mb-input mb-mono" wire:model="ghBranch" maxlength="100" placeholder="main" autocomplete="off">
            </label>
        </div>
        <label class="mb-stack" style="gap:4px">
            <span class="mb-sub">{{ __('modboard::ui.github.token') }} ({{ $ghHasToken ? __('modboard::ui.github.token_set') : __('modboard::ui.github.token_unset') }})</span>
            <input type="password" class="mb-input mb-mono" wire:model="ghToken" maxlength="255" autocomplete="off">
        </label>
        <p class="mb-sub">{{ __('modboard::ui.github.token_help') }}</p>
        <div class="mb-row">
            <x-filament::button wire:click="saveGithub">{{ __('modboard::ui.github.save') }}</x-filament::button>
            @if ($ghHasToken)
                <x-filament::button color="gray" wire:click="testGithub" wire:loading.attr="disabled">{{ __('modboard::ui.github.test') }}</x-filament::button>
                <x-filament::button color="danger" outlined wire:click="clearGithubToken" wire:confirm="{{ __('modboard::ui.github.clear_token') }}?">{{ __('modboard::ui.github.clear_token') }}</x-filament::button>
            @endif
        </div>
    </section>

    <section class="mb-card mb-stack">
        <div class="mb-row mb-between">
            <div class="mb-stack" style="gap:4px">
                <h2>{{ __('modboard::ui.github.push') }}</h2>
                <p class="mb-sub">{{ __('modboard::ui.github.push_help', ['count' => $ghCount]) }}</p>
                @if ($ghJars)
                    <p class="mb-sub">{{ __('modboard::ui.github.jars', ['list' => implode(', ', $ghJars)]) }}</p>
                @endif
                @if ($ghSkipped)
                    <p class="mb-sub">{{ __('modboard::ui.github.skipped', ['list' => implode(', ', $ghSkipped)]) }}</p>
                @endif
                <p class="mb-sub">
                    @if ($ghPushedAt)
                        {{ __('modboard::ui.github.last', ['when' => $ghPushedAt->diffForHumans(), 'sha' => substr((string) $ghPushedSha, 0, 7)]) }}
                    @else
                        {{ __('modboard::ui.github.never') }}
                    @endif
                </p>
            </div>
            @if ($ghJars)
                <x-filament::button icon="tabler-brand-github" wire:click="pushGithub" wire:confirm="{{ __('modboard::ui.github.jars_confirm', ['list' => implode(', ', $ghJars)]) }}" wire:loading.attr="disabled" wire:target="pushGithub" :disabled="! $ghHasToken">
                    {{ __('modboard::ui.github.push') }}
                </x-filament::button>
            @else
                <x-filament::button icon="tabler-brand-github" wire:click="pushGithub" wire:loading.attr="disabled" wire:target="pushGithub" :disabled="! $ghHasToken">
                    {{ __('modboard::ui.github.push') }}
                </x-filament::button>
            @endif
        </div>
    </section>

    @if ($ghPackUrl)
        <section class="mb-card mb-stack">
            <h2>{{ __('modboard::ui.github.players_title') }}</h2>
            <p class="mb-muted">{{ __('modboard::ui.github.players_text') }}</p>
            <ol class="mb-muted" style="margin:0;padding-left:20px">
                <li>{{ __('modboard::ui.players.prism_step1') }}</li>
            </ol>
            <div class="mb-row">
                <x-filament::button color="gray" tag="a" href="{{ \Kindaw\Modboard\Filament\Support\PackLinks::BOOTSTRAP_PAGE }}" target="_blank" rel="noopener noreferrer" icon="tabler-download">{{ __('modboard::ui.players.download') }}</x-filament::button>
            </div>
            @foreach ([['url', 'github.pack_url', $ghPackUrl], ['prism', 'players.prism_win', $ghPrism], ['prismu', 'players.prism_unix', $ghPrismUnix], ['atl', 'players.atl_win', $ghAtl], ['atlu', 'players.atl_unix', $ghAtlUnix]] as [$id, $label, $value])
                <div class="mb-stack" style="gap:4px" x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::copyData() }}">
                    <span class="mb-sub">{{ __('modboard::ui.'.$label) }}</span>
                    <div class="mb-row" style="flex-wrap:nowrap">
                        <pre class="mb-pre mb-grow" tabindex="0" x-ref="src">{{ $value }}</pre>
                        <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src)">
                            <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
                        </x-filament::button>
                    </div>
                    <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
                </div>
            @endforeach
        </section>
    @endif
</div>
