{{-- "Send players the setup": pick launcher and system, get one command. Used by both modes. --}}
@php
    $link = $tab === 'link';
    $url = $link ? $packUrl : $ghPackUrl;
    // every combination is rendered; the browser shows the picked one
    $commands = [];
    foreach (['prism-win' => 'prismCommand', 'prism-nix' => 'prismCommandUnix', 'atl-win' => 'atLauncherCommand', 'atl-nix' => 'atLauncherCommandUnix'] as $id => $method) {
        foreach (['keep' => false, 'clean' => true] as $mode => $clean) {
            $commands["$id-$mode"] = $url ? \Kindaw\Modboard\Filament\Support\PackLinks::$method($url, $clean) : '';
        }
    }
    $copyData = \Kindaw\Modboard\Filament\Support\Clipboard::copyData();
@endphp
<section class="mb-card mb-stack" x-data="{ launcher: 'prism', os: 'win', clean: false }">
    <h2>{{ __('modboard::ui.sync.setup') }}</h2>
    @if (! $url)
        <p class="mb-muted">{{ __('modboard::ui.sync.need_repo') }}</p>
    @else
        @if (! $link)
            <p class="mb-sub">{{ __('modboard::ui.github.players_text') }}</p>
        @endif
        <p class="mb-muted">{{ __('modboard::ui.sync.pick') }}</p>
        <div class="mb-row">
            <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.sync.launcher') }}">
                <button type="button" x-on:click="launcher = 'prism'" x-bind:aria-pressed="launcher === 'prism'">Prism</button>
                <button type="button" x-on:click="launcher = 'atl'" x-bind:aria-pressed="launcher === 'atl'">ATLauncher</button>
            </div>
            <div class="mb-seg" role="group" aria-label="{{ __('modboard::ui.sync.system') }}">
                <button type="button" x-on:click="os = 'win'" x-bind:aria-pressed="os === 'win'">Windows</button>
                <button type="button" x-on:click="os = 'nix'" x-bind:aria-pressed="os === 'nix'">{{ __('modboard::ui.players.prism_unix') }}</button>
            </div>
        </div>
        <label class="mb-check">
            <input type="checkbox" role="switch" class="mb-switch" x-model="clean">
            <span>{{ __('modboard::ui.sync.clean') }}<span class="mb-sub" style="display:block">{{ __('modboard::ui.sync.clean_help') }}</span></span>
        </label>
        <p class="mb-muted" x-show="launcher === 'prism'">{{ __('modboard::ui.sync.paste_prism') }}</p>
        <p class="mb-muted" x-show="launcher === 'atl'" x-cloak>{{ __('modboard::ui.sync.paste_atl') }}</p>

        @foreach ($commands as $id => $command)
            @php [$l, $o, $mode] = explode('-', $id); @endphp
            <div class="mb-stack" x-show="launcher === '{{ $l }}' && os === '{{ $o }}' && {{ $mode === 'clean' ? 'clean' : '! clean' }}" @if ($id !== 'prism-win-keep') x-cloak @endif>
                <div class="mb-stack" x-data="{{ $copyData }}">
                    <pre class="mb-pre" tabindex="0" x-ref="src">{{ $command }}</pre>
                    <x-filament::button icon="tabler-copy" x-on:click="copyText($refs.src)">
                        <span x-text="copied ? {{ \Illuminate\Support\Js::from(__('modboard::ui.copied')) }} : {{ \Illuminate\Support\Js::from(__('modboard::ui.sync.copy_command')) }}"></span>
                    </x-filament::button>
                    <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
                </div>
                <div class="mb-stack" x-data="{{ $copyData }}">
                    <textarea readonly rows="4" x-ref="msg" x-bind:class="manual ? 'mb-input' : 'mb-sr'" x-bind:tabindex="manual ? 0 : -1" aria-label="{{ __('modboard::ui.sync.copy_message') }}">{{ __('modboard::ui.sync.message', ['server' => $server->name]) }}
{{ $command }}</textarea>
                    <x-filament::button color="gray" icon="tabler-message" x-on:click="copyText($refs.msg)">
                        <span x-text="copied ? {{ \Illuminate\Support\Js::from(__('modboard::ui.copied')) }} : {{ \Illuminate\Support\Js::from(__('modboard::ui.sync.copy_message')) }}"></span>
                    </x-filament::button>
                    <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
                </div>
            </div>
        @endforeach

        <div class="mb-stack" style="gap:4px" x-data="{{ $copyData }}">
            <span class="mb-sub">{{ __('modboard::ui.players.pack_url') }}</span>
            <div class="mb-row" style="flex-wrap:nowrap">
                <input type="text" readonly class="mb-input mb-mono mb-grow" x-ref="src" value="{{ $url }}" aria-label="{{ __('modboard::ui.players.pack_url') }}" x-on:focus="$event.target.select()">
                <x-filament::button color="gray" icon="tabler-copy" x-on:click="copyText($refs.src)">
                    <span x-text="copied ? {{ \Illuminate\Support\Js::from(__('modboard::ui.copied')) }} : {{ \Illuminate\Support\Js::from(__('modboard::ui.copy')) }}"></span>
                </x-filament::button>
            </div>
            <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
        </div>

        <div class="mb-row">
            <x-filament::button color="gray" tag="a" href="{{ \Kindaw\Modboard\Filament\Support\PackLinks::BOOTSTRAP_PAGE }}" target="_blank" rel="noopener noreferrer" icon="tabler-download">{{ __('modboard::ui.players.download') }}</x-filament::button>
            @if ($link)
                <x-filament::button color="gray" tag="a" href="{{ $zipUrl }}" icon="tabler-download">{{ __('modboard::ui.players.zip') }}</x-filament::button>
                @if ($perm['manage'])
                    <x-filament::button color="danger" outlined wire:click="newPackLink" wire:confirm="{{ __('modboard::ui.players.new_link_confirm') }}">{{ __('modboard::ui.players.new_link') }}</x-filament::button>
                @endif
            @endif
        </div>
        @if ($link)
            <p class="mb-sub">{{ __('modboard::ui.players.new_link_help') }}</p>
        @endif
    @endif
</section>
