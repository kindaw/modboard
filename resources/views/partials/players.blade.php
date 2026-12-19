<div class="mb-stack">
    <p class="mb-muted">{{ __('modboard::ui.players.intro', ['server' => $server->name]) }}</p>

    <section class="mb-card mb-stack" x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::copyData() }}">
        <h2>{{ __('modboard::ui.players.pack_url') }}</h2>
        <div class="mb-row" style="flex-wrap:nowrap">
            <input type="text" readonly class="mb-input mb-mono" x-ref="src" value="{{ $packUrl }}" aria-label="{{ __('modboard::ui.players.pack_url') }}" x-on:focus="$event.target.select()">
            <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
            @if ($perm['manage'])
                <x-filament::button color="danger" outlined wire:click="newPackLink" wire:confirm="{{ __('modboard::ui.players.new_link_confirm') }}">
                    {{ __('modboard::ui.players.new_link') }}
                </x-filament::button>
            @endif
        </div>
        <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
        <p class="mb-sub">{{ __('modboard::ui.players.new_link_help') }}</p>
    </section>

    <section class="mb-card mb-stack" x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::copyData() }}">
        <div class="mb-row mb-between">
            <h2>{{ __('modboard::ui.players.prism') }}</h2>
            <span class="mb-badge mb-b-ok">{{ __('modboard::ui.players.prism_badge') }}</span>
        </div>
        <ol class="mb-muted" style="margin:0;padding-left:20px">
            <li>{{ __('modboard::ui.players.prism_step1') }}</li>
        </ol>
        <p class="mb-sub">{{ __('modboard::ui.players.prism_win') }}</p>
        <div class="mb-row" style="flex-wrap:nowrap">
            <pre class="mb-pre mb-grow" tabindex="0" x-ref="src">{{ $prism }}</pre>
            <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
        </div>
        <p class="mb-sub">{{ __('modboard::ui.players.prism_unix') }}</p>
        <div class="mb-row" style="flex-wrap:nowrap">
            <pre class="mb-pre mb-grow" tabindex="0" x-ref="src2">{{ $prismUnix }}</pre>
            <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src2)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
        </div>
        <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
    </section>

    <section class="mb-card mb-stack" x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::copyData() }}">
        <div class="mb-row mb-between">
            <h2>{{ __('modboard::ui.players.atl') }}</h2>
            <span class="mb-badge mb-b-gray">{{ __('modboard::ui.players.atl_badge') }}</span>
        </div>
        <p class="mb-muted">{{ __('modboard::ui.players.atl_text') }}</p>
        <p class="mb-sub">{{ __('modboard::ui.players.atl_win') }}</p>
        <div class="mb-row" style="flex-wrap:nowrap">
            <pre class="mb-pre mb-grow" tabindex="0" x-ref="src">{{ $atl }}</pre>
            <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
        </div>
        <p class="mb-sub">{{ __('modboard::ui.players.atl_unix') }}</p>
        <div class="mb-row" style="flex-wrap:nowrap">
            <pre class="mb-pre mb-grow" tabindex="0" x-ref="src2">{{ $atlUnix }}</pre>
            <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src2)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
        </div>
        <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
        <div class="mb-row">
            <x-filament::button color="gray" tag="a" href="{{ \Kindaw\Modboard\Filament\Support\PackLinks::BOOTSTRAP_PAGE }}" target="_blank" rel="noopener noreferrer" icon="tabler-download">{{ __('modboard::ui.players.download') }}</x-filament::button>
            <x-filament::button color="gray" tag="a" href="{{ $zipUrl }}" icon="tabler-download">{{ __('modboard::ui.players.zip') }}</x-filament::button>
        </div>
    </section>
</div>
