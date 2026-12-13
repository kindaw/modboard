{{-- Dialogs: export, import, upload, mod, download, force apply. Opened with the open-modal event. --}}

{{-- Export CSV --}}
<x-filament::modal id="mb-export" width="3xl" :close-by-clicking-away="true">
    <x-slot name="heading">{{ __('modboard::ui.export.title') }}</x-slot>
    <div class="mb mb-stack" x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::copyData() }}">
        <p class="mb-muted">{{ __('modboard::ui.export.summary', ['server' => $server->name, 'loader' => ucfirst((string) $row->loader), 'mc' => (string) $row->mc, 'count' => $exportInfo['count']]) }}</p>
        <p class="mb-muted">{{ __('modboard::ui.export.help') }}</p>
        <div class="mb-row mb-between">
            <span class="mb-sub mb-mono">{{ \Kindaw\Modboard\Services\CsvExporter::FILENAME }}</span>
            {{-- No @js(...) in <x-...> attributes: Blade leaves it as text there. The text is read from the <pre>. --}}
            <x-filament::button size="sm" color="gray" icon="tabler-copy" x-on:click="copy($refs.src)">
                <span x-text="copied ? @js(__('modboard::ui.copied')) : @js(__('modboard::ui.copy'))"></span>
            </x-filament::button>
        </div>
        <p class="mb-sub" role="status" x-show="manual" x-cloak>{{ __('modboard::ui.copy_manual') }}</p>
        <pre class="mb-pre" tabindex="0" x-ref="src">{{ $exportText }}</pre>
        @if ($exportInfo['skipped'])
            <div class="mb-warnbox">{{ trans_choice('modboard::ui.export.skipped', count($exportInfo['skipped']), ['count' => count($exportInfo['skipped']), 'titles' => implode(', ', $exportInfo['skipped'])]) }}</div>
        @endif
    </div>
    <x-slot name="footer">
        <div class="mb-row" style="justify-content:flex-end">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'mb-export' })">{{ __('modboard::ui.cancel') }}</x-filament::button>
            <x-filament::button icon="tabler-download" wire:click="downloadExport">{{ __('modboard::ui.export.download') }}</x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>

{{-- Import CSV: paste only, no file upload --}}
<x-filament::modal id="mb-import" width="4xl" :close-by-clicking-away="false">
    <x-slot name="heading">
        {{ $importStep === 'paste' ? __('modboard::ui.import.title_paste', ['server' => $server->name]) : __('modboard::ui.import.title_preview', ['server' => $server->name]) }}
    </x-slot>

    <div class="mb mb-stack">
        {{-- While the preview or the import runs (one site lookup per mod), this replaces the dialog body. --}}
        <div wire:loading.flex wire:target="previewImport,importNow" class="mb-wait" role="status" aria-live="polite">
            <div class="mb-row" style="gap:10px;flex-wrap:nowrap">
                <span class="mb-spin" aria-hidden="true"></span>
                <strong wire:loading wire:target="previewImport">{{ __('modboard::ui.import.checking', ['count' => $importSummary['rows'] ?? 0]) }}</strong>
                <strong wire:loading wire:target="importNow">{{ __('modboard::ui.import.adding', ['count' => $importPreview ? count($importPreview['new']) + count($importPreview['changed']) : 0]) }}</strong>
            </div>
            <div class="mb-track" aria-hidden="true"><div class="mb-track-fill mb-indet"></div></div>
            <p class="mb-sub">{{ __('modboard::ui.import.wait_help') }}</p>
            <ul class="mb-list" aria-hidden="true">
                @for ($i = 0; $i < 5; $i++)
                    <li class="mb-item" style="gap:12px">
                        <div class="mb-stack mb-grow" style="gap:6px">
                            <div class="mb-sk" style="width:{{ [45, 60, 38, 52, 41][$i] }}%;height:14px"></div>
                            <div class="mb-sk" style="width:{{ [25, 30, 22, 28, 20][$i] }}%;height:10px"></div>
                        </div>
                        <div class="mb-sk" style="width:70px;height:12px"></div>
                    </li>
                @endfor
            </ul>
        </div>
        <div class="mb-stack" wire:loading.remove wire:target="previewImport,importNow">
        @if ($importStep === 'paste')
            <p class="mb-muted">{{ __('modboard::ui.import.paste_help') }}</p>
            <div x-data="{{ \Kindaw\Modboard\Filament\Support\Clipboard::pasteData() }}" class="mb-stack">
                <div class="mb-row mb-between">
                    <label class="mb-label" style="margin:0" for="mb-import-box">{{ __('modboard::ui.import.preview_label') }}</label>
                    <x-filament::button size="sm" color="gray" icon="tabler-copy" x-on:click="paste()">{{ __('modboard::ui.import.paste') }}</x-filament::button>
                </div>
                <p class="mb-warnbox" role="status" x-show="hint" x-cloak>{{ __('modboard::ui.import.paste_manual') }}</p>
                {{-- Editable so Ctrl+V works in every browser (a readonly box does not reliably get the paste); the text goes to the server after a short pause. --}}
                <textarea id="mb-import-box" x-ref="box" rows="10" class="mb-input mb-mono" wire:key="import-box" spellcheck="false"
                    wire:model.live.debounce.600ms="importText" x-on:input="hint = false"
                    placeholder="{{ __('modboard::ui.import.placeholder', ['max' => \Kindaw\Modboard\Filament\Support\UiSettings::csvMaxRows()]) }}"></textarea>
            </div>

            @if ($importError)
                <div class="mb-errbox" role="alert">{{ $importError }}</div>
            @endif

            @if ($importSummary)
                <div class="mb-card mb-stack" style="gap:6px">
                    <h3>{{ __('modboard::ui.import.file') }}</h3>
                    <div class="mb-row" style="gap:8px">
                        <span class="mb-badge mb-b-ok">{{ __('modboard::ui.import.read_ok') }}</span>
                        <span class="mb-sub">
                            {{ __('modboard::ui.import.loader') }}:
                            {{ $importSummary['loader'] ? ucfirst($importSummary['loader']).' ('.__('modboard::ui.import.matches', ['server' => $server->name]).')' : __('modboard::ui.import.not_given') }}
                        </span>
                        <span class="mb-sub">
                            {{ __('modboard::ui.import.mc') }}:
                            {{ $importSummary['mc'] ? $importSummary['mc'].' ('.__('modboard::ui.import.matches', ['server' => $server->name]).')' : __('modboard::ui.import.not_given') }}
                        </span>
                    </div>
                    <p class="mb-sub">
                        {{ __('modboard::ui.import.rows', ['count' => $importSummary['rows']]) }}
                        &middot; {{ __('modboard::ui.import.bad', ['count' => $importSummary['bad']]) }}
                        @if ($importSummary['skipped'] > 0)
                            &middot; {{ __('modboard::ui.import.local_skipped', ['count' => $importSummary['skipped']]) }}
                        @endif
                    </p>
                </div>
            @endif
        @elseif ($importStep === 'preview' && $importPreview)
            <p class="mb-muted">{{ __('modboard::ui.import.merge_help') }}</p>

            @if ($importError)
                <div class="mb-errbox" role="alert">{{ $importError }}</div>
            @endif

            @foreach ([['new', 'ok'], ['changed', 'info']] as [$id, $color])
                @if ($importPreview[$id])
                    <section class="mb-group" style="--c: var(--mb-{{ $color }})">
                        <div class="mb-ghead">
                            <span class="mb-dot" aria-hidden="true"></span>
                            <h2>{{ __('modboard::ui.import.group_'.$id) }}</h2>
                            <span class="mb-badge mb-b-{{ $color }}">{{ count($importPreview[$id]) }}</span>
                        </div>
                        <ul class="mb-list">
                            @foreach ($importPreview[$id] as $r)
                                <li class="mb-item">
                                    <div class="mb-grow">
                                        <div class="mb-title">{{ $r['title'] !== '' ? $r['title'] : $r['key'] }}</div>
                                        <div class="mb-sub">{{ $r['key'] }}@if ($r['side'] !== '') &middot; {{ __('modboard::ui.board.col_'.$r['side']) }}@endif</div>
                                    </div>
                                    <div class="mb-sub">
                                        @if ($id === 'changed') {{ $r['from'] }} &rarr; {{ $r['version'] }} @else {{ $r['version'] }} @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach

            @if ($importPreview['pinnedKept'])
                <div class="mb-sub">{{ __('modboard::ui.import.pinned_kept', ['count' => count($importPreview['pinnedKept'])]) }}</div>
            @endif
            <p class="mb-sub">{{ __('modboard::ui.import.same', ['count' => $importPreview['same']]) }}</p>
            @if ($importPreview['skipped'])
                <div class="mb-warnbox">{{ __('modboard::ui.import.local_skipped', ['count' => count($importPreview['skipped'])]) }}</div>
            @endif
            @if ($importPreview['bad'])
                <div class="mb-warnbox">
                    {{ __('modboard::ui.import.bad', ['count' => count($importPreview['bad'])]) }}
                    <ul style="margin:6px 0 0;padding-left:18px">
                        @foreach (array_slice($importPreview['bad'], 0, 10) as $b)
                            <li>{{ __('modboard::ui.import.bad_row', ['line' => $b['line'], 'reason' => $b['reason']]) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @php
                $changes = count($importPreview['new']) + count($importPreview['changed']);
            @endphp
            <div class="mb-card mb-stack">
                <h2>{{ __('modboard::ui.import.changes_n', ['count' => $changes]) }}</h2>
                <p class="mb-muted">{{ __('modboard::ui.import.import_help') }}</p>
                <label class="mb-check">
                    <input type="checkbox" wire:model.live="keepPinned">
                    <span>{{ __('modboard::ui.import.keep_pinned') }}<br><span class="mb-sub">{{ __('modboard::ui.import.keep_pinned_help') }}</span></span>
                </label>
            </div>
        @elseif ($importStep === 'done' && $importResult)
            <div class="mb-okbox">{{ __('modboard::ui.import.done', ['added' => count($importResult['added']), 'changed' => count($importResult['changed'])]) }}</div>
            @foreach (['added' => 'ok', 'changed' => 'info'] as $id => $color)
                @if ($importResult[$id])
                    <section class="mb-group" style="--c: var(--mb-{{ $color }})">
                        <h3>{{ __('modboard::ui.import.group_'.$id) }}</h3>
                        <ul class="mb-list">
                            @foreach ($importResult[$id] as $line)
                                <li class="mb-item">{{ $line }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
            @foreach (['failed' => 'mb-errbox', 'warn' => 'mb-warnbox'] as $id => $cls)
                @if ($importResult[$id])
                    <div class="{{ $cls }}">
                        @foreach ($importResult[$id] as $line)
                            <div>{{ $line }}</div>
                        @endforeach
                    </div>
                @endif
            @endforeach
            <p class="mb-sub">{{ __('modboard::ui.import.then_apply') }}</p>
        @endif
        </div>
    </div>

    <x-slot name="footer">
        <div class="mb-row" style="justify-content:flex-end">
            @if ($importStep === 'done')
                <x-filament::button wire:click="closeImport">{{ __('modboard::ui.close') }}</x-filament::button>
            @else
                <x-filament::button color="gray" wire:click="closeImport">{{ __('modboard::ui.cancel') }}</x-filament::button>
                @if ($importStep === 'paste')
                    <x-filament::button wire:click="previewImport" wire:loading.attr="disabled" wire:target="previewImport" :disabled="! $importSummary || $importError">{{ __('modboard::ui.import.preview') }}</x-filament::button>
                @elseif ($importStep === 'preview' && $importPreview)
                    <x-filament::button color="gray" wire:click="backToPaste">{{ __('modboard::ui.import.paste_again') }}</x-filament::button>
                    <x-filament::button wire:click="importNow" wire:loading.attr="disabled" wire:target="importNow" :disabled="! ($importPreview['new'] || $importPreview['changed'])">
                        {{ __('modboard::ui.import.import_n', ['count' => count($importPreview['new']) + count($importPreview['changed'])]) }}
                    </x-filament::button>
                @endif
            @endif
        </div>
    </x-slot>
</x-filament::modal>

{{-- Upload jar --}}
<x-filament::modal id="mb-upload" width="lg">
    <x-slot name="heading">{{ __('modboard::ui.upload.title') }}</x-slot>
    <div class="mb mb-stack">
        <p class="mb-muted">{{ __('modboard::ui.upload.help') }}</p>
        <input type="file" accept=".jar,application/java-archive" wire:model="jarFile" class="mb-input" aria-label="{{ __('modboard::ui.upload.file') }}">
        @error('jarFile') <div class="mb-errbox">{{ $message }}</div> @enderror
        <div wire:loading wire:target="jarFile" class="mb-sub mb-pulse">{{ __('modboard::ui.upload.uploading') }}</div>
        <h3 style="margin:8px 0 0">{{ __('modboard::ui.upload.link_title') }}</h3>
        <p class="mb-sub">{{ __('modboard::ui.upload.link_help') }}</p>
        <div class="mb-row" style="flex-wrap:nowrap">
            <input type="url" wire:model="jarLink" wire:keydown.enter="addFromLink" class="mb-input mb-grow" placeholder="https://" aria-label="{{ __('modboard::ui.upload.link_title') }}">
            <x-filament::button style="white-space:nowrap;flex-shrink:0" wire:click="addFromLink" wire:loading.attr="disabled" wire:target="addFromLink">{{ __('modboard::ui.upload.link_add') }}</x-filament::button>
        </div>
        @error('jarLink') <div class="mb-errbox">{{ $message }}</div> @enderror
        <div wire:loading wire:target="addFromLink" class="mb-sub mb-pulse">{{ __('modboard::ui.upload.link_loading') }}</div>
    </div>
    <x-slot name="footer">
        <div class="mb-row" style="justify-content:flex-end">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'mb-upload' })">{{ __('modboard::ui.cancel') }}</x-filament::button>
            <x-filament::button wire:click="uploadJar" wire:loading.attr="disabled" wire:target="uploadJar,jarFile" :disabled="! $jarFile">{{ __('modboard::ui.upload.add') }}</x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>

{{-- One mod --}}
@php
    $openMod = $modKey !== '' ? \Kindaw\Modboard\Models\Mod::query()->where('server_id', $server->id)->where('key', $modKey)->first() : null;
@endphp
<x-filament::modal id="mb-mod" width="xl">
    <x-slot name="heading">{{ $openMod?->title ?? '' }}</x-slot>
    @if ($openMod)
        @php
            $card = collect($board['columns'])->flatten(1)->firstWhere('key', $openMod->key);
            $autoSide = \Kindaw\Modboard\Services\SideResolver::resolve($openMod->side_provider, $openMod->side_jar, null);
            $ev = ($openMod->side_jar['ev'] ?? null) ?: ($openMod->side_provider['ev'] ?? null);
        @endphp
        <div class="mb mb-stack">
            <p class="mb-muted">{{ $openMod->version }} &middot; {{ __('modboard::strings.source.'.$openMod->src) }} &middot; <span class="mb-mono">{{ $openMod->filename }}</span></p>
            @if ($card && $card['depNote'])
                <div class="mb-warnbox">&#9888; {{ $card['depNote'] }}</div>
            @endif
            <div>
                <label class="mb-label" for="mb-mod-side">{{ __('modboard::ui.mod.side') }}</label>
                <select id="mb-mod-side" class="mb-input" @disabled(! $perm['manage'])
                    x-on:change="$wire.setSide(@js($openMod->key), $event.target.value)">
                    <option value="" @selected($openMod->side_override === null)>{{ __('modboard::ui.mod.side_auto', ['side' => __('modboard::ui.board.col_'.$autoSide[0])]) }}</option>
                    @foreach (['server', 'both', 'client'] as $s)
                        <option value="{{ $s }}" @selected($openMod->side_override === $s)>{{ __('modboard::ui.board.col_'.$s) }}</option>
                    @endforeach
                </select>
                @if ($ev)
                    <p class="mb-sub">{{ __('modboard::ui.mod.why_side', ['why' => $ev]) }}</p>
                @endif
            </div>
            <div>
                <label class="mb-label" for="mb-mod-note">{{ __('modboard::ui.mod.note') }}</label>
                <textarea id="mb-mod-note" class="mb-input" rows="3" maxlength="1000" wire:model="modNote" @disabled(! $perm['manage'])></textarea>
            </div>
            @if ($openMod->src === 'local')
                <div>
                    <label class="mb-label" for="mb-mod-link">{{ __('modboard::ui.mod.link') }}</label>
                    <div class="mb-row">
                        <input id="mb-mod-link" type="url" class="mb-input" maxlength="2000" placeholder="https://github.com/…/releases/download/…/mymod.jar"
                            wire:model="modLink" @disabled(! $perm['manage'])>
                        @if ($perm['manage'])
                            <x-filament::button size="sm" color="gray" wire:click="saveLink" wire:target="saveLink">{{ __('modboard::ui.mod.save_link') }}</x-filament::button>
                        @endif
                    </div>
                    <p class="mb-sub">{{ __('modboard::ui.mod.link_help') }}</p>
                </div>
            @endif
            @if (\Kindaw\Modboard\Filament\Support\Board::isSecureUrl($openMod->url))
                <a class="mb-sub" href="{{ $openMod->url }}" target="_blank" rel="noopener noreferrer">{{ __('modboard::ui.browse.mod_page') }} &#8599;</a>
            @endif
        </div>
        <x-slot name="footer">
            @if ($perm['manage'])
                <div class="mb-row">
                    <x-filament::button size="sm" color="gray" wire:click="togglePin({{ \Illuminate\Support\Js::from($openMod->key) }})">{{ $openMod->pinned ? __('modboard::ui.mod.unpin') : __('modboard::ui.mod.pin') }}</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="toggleDisabled({{ \Illuminate\Support\Js::from($openMod->key) }})">{{ $openMod->disabled ? __('modboard::ui.mod.enable') : __('modboard::ui.mod.disable') }}</x-filament::button>
                    @if ($openMod->src !== 'local')
                        <x-filament::button size="sm" color="gray" wire:click="openChangeVersion({{ \Illuminate\Support\Js::from($openMod->key) }})">{{ __('modboard::ui.mod.version') }}</x-filament::button>
                    @endif
                    @if (isset($updates[$openMod->key]))
                        <x-filament::button size="sm" color="warning" wire:click="updateOne({{ \Illuminate\Support\Js::from($openMod->key) }})">{{ __('modboard::ui.mod.update_to', ['version' => $updates[$openMod->key]['version']]) }}</x-filament::button>
                    @endif
                    <x-filament::button size="sm" color="gray" wire:click="saveNote">{{ __('modboard::ui.mod.save_note') }}</x-filament::button>
                    <x-filament::button size="sm" color="danger" wire:click="removeMod({{ \Illuminate\Support\Js::from($openMod->key) }})" wire:confirm="{{ __('modboard::ui.mod.remove_confirm', ['title' => $openMod->title]) }}">{{ __('modboard::ui.mod.remove') }}</x-filament::button>
                </div>
            @endif
        </x-slot>
    @endif
</x-filament::modal>

{{-- Download popup: version and dependencies --}}
<x-filament::modal id="mb-download" width="2xl" :close-by-clicking-away="false">
    <x-slot name="heading">{{ $dl ? $dl['title'] : '' }}@if ($dl && ! empty($dlInfo['author'])) <span class="mb-sub" style="font-weight:400">{{ __('modboard::ui.browse.by', ['author' => $dlInfo['author']]) }}</span>@endif</x-slot>
    @if ($dl)
        @php
            $dlIcon = \Kindaw\Modboard\Filament\Support\Board::safeIcon($dl['icon']);
            $fitRows = array_values(array_filter($dl['versions'], fn ($x) => $x['fits']));
            $otherRows = array_filter($dl['versions'], fn ($x) => ! $x['fits']);
            foreach ($dlMore as $x) {
                $otherRows[] = $x;
            }
            $seenIds = [];
            $otherRows = array_values(array_filter($otherRows, function ($x) use (&$seenIds) {
                if (isset($seenIds[$x['versionId']])) {
                    return false;
                }

                return $seenIds[$x['versionId']] = true;
            }));
            usort($otherRows, fn ($x, $y) => strtotime($y['date'] ?: '@0') <=> strtotime($x['date'] ?: '@0'));
            $cur = null;
            foreach ([...$fitRows, ...$otherRows] as $x) {
                if ($x['versionId'] === $dlVersionId) {
                    $cur = $x;
                }
            }
            $notFit = $cur !== null && ! $cur['fits'];
            if ($dlReleaseOnly) {
                $fitRows = array_values(array_filter($fitRows, fn ($x) => $x['type'] === 'release'));
                $otherRows = array_values(array_filter($otherRows, fn ($x) => $x['type'] === 'release'));
            }
            $curChan = ['release' => 'mb-b-ok', 'beta' => 'mb-b-warn', 'alpha' => 'mb-b-bad'][$cur['type'] ?? ''] ?? 'mb-b-gray';
            $loaderName = ucfirst((string) $row->loader);
            $side = $dlInfo['side'] ?? null;
            $depCount = count($dlRequired) + count($dlOptional);
        @endphp
        <div class="mb mb-stack" style="gap:20px">
            <div class="mb-row" style="gap:16px;flex-wrap:nowrap;align-items:flex-start">
                <div class="mb-ico mb-xxl" aria-hidden="true">
                    @if ($dlIcon)<img src="{{ $dlIcon }}" alt="" referrerpolicy="no-referrer">@else{{ \Kindaw\Modboard\Filament\Support\Board::initials($dl['title']) }}@endif
                </div>
                <div class="mb-stack mb-grow" style="gap:6px">
                    <p class="mb-muted" style="margin:0">{{ $dl['desc'] }}</p>
                    <div class="mb-stats">
                        @if (! empty($dlInfo['downloads']))<span>{{ __('modboard::ui.browse.downloads', ['n' => \Illuminate\Support\Number::abbreviate((int) $dlInfo['downloads'], maxPrecision: 1)]) }}</span>@endif
                        @if (! empty($dlInfo['follows']))<span>{{ __('modboard::ui.download.followers', ['n' => \Illuminate\Support\Number::abbreviate((int) $dlInfo['follows'], maxPrecision: 1)]) }}</span>@endif
                        <span>{{ __('modboard::strings.source.'.$dl['src']) }}</span>
                        @if (\Kindaw\Modboard\Filament\Support\Board::isSecureUrl($dl['url']))
                            <a href="{{ $dl['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('modboard::ui.browse.mod_page') }} &#8599;</a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="mb-row" style="gap:8px">
                @if (in_array($side, ['client', 'server', 'both'], true))
                    <span class="mb-tag mb-t-primary">{{ __('modboard::ui.download.side_'.$side) }}</span>
                @endif
                @foreach (array_slice((array) ($dlInfo['categories'] ?? []), 0, 4) as $c)
                    <span class="mb-tag">{{ $c }}</span>
                @endforeach
                <span class="mb-tag">{{ $loaderName }} &middot; {{ $row->mc }}</span>
            </div>

            <div class="mb-stack" style="gap:8px">
                <div class="mb-row" style="gap:16px;align-items:center">
                    <span id="mb-dl-version-label" style="font-weight:600;font-size:15px">{{ __('modboard::ui.download.version') }}</span>
                    <label class="mb-check" style="align-items:center">
                        <input type="checkbox" wire:model.live="dlReleaseOnly" style="margin-top:0">
                        {{ __('modboard::ui.download.release_only') }}
                    </label>
                </div>
                <div class="mb-dd" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="if (open) { open = false; $refs.trigger.focus() }"
                    x-on:keydown.arrow-down.prevent="if (! open) { open = true } else { let o = [...$refs.list.querySelectorAll('[data-mb-opt]')]; o[Math.min(o.indexOf(document.activeElement) + 1, o.length - 1)]?.focus() }"
                    x-on:keydown.arrow-up.prevent="if (open) { let o = [...$refs.list.querySelectorAll('[data-mb-opt]')]; o[Math.max(o.indexOf(document.activeElement) - 1, 0)]?.focus() }">
                    <button type="button" class="mb-dd-btn" x-ref="trigger" aria-haspopup="listbox" aria-labelledby="mb-dl-version-label" x-bind:aria-expanded="open ? 'true' : 'false'"
                        x-on:click="open = ! open; if (open) $nextTick(() => ($refs.list.querySelector('[aria-selected=true]') || $refs.list.querySelector('[data-mb-opt]'))?.focus())">
                        <span class="mb-opt-main">
                            <span class="mb-opt-line">
                                <span class="mb-mono" style="font-weight:500">{{ $cur['version'] ?? $dl['version'] }}</span>
                                @if ($cur)<span class="mb-badge {{ $curChan }}">{{ $cur['type'] }}</span>@endif
                                @if ($dlVersionId === $dl['defaultVersionId'])<span class="mb-newest">{{ __('modboard::ui.download.newest') }}</span>@endif
                                @if ($dlPin)<span class="mb-badge mb-b-gray">{{ __('modboard::ui.download.pinned') }}</span>@endif
                                @if ($notFit)<span class="mb-badge mb-b-warn">&#9888; {{ __('modboard::ui.download.not_for', ['mc' => $row->mc]) }}</span>@endif
                            </span>
                            @if ($cur)
                                <span class="mb-sub">{{ collect([\Kindaw\Modboard\Filament\Support\Board::shortDate($cur['date']), \Kindaw\Modboard\Filament\Support\Board::fileSize($cur['size'])])->filter()->implode(' · ') }}</span>
                            @endif
                        </span>
                        <span class="mb-dd-chev" aria-hidden="true">&#9662;</span>
                    </button>
                    <ul class="mb-dd-list" role="listbox" aria-labelledby="mb-dl-version-label" x-ref="list" x-show="open" x-cloak>
                        <li role="presentation" class="mb-dd-head">{{ __('modboard::ui.download.versions_for', ['loader' => $loaderName, 'mc' => $row->mc]) }}</li>
                        @forelse ($fitRows as $v)
                            @include('modboard::partials.download-option')
                        @empty
                            <li role="presentation" class="mb-dd-head">{{ $dlReleaseOnly ? __('modboard::ui.download.no_release', ['loader' => $loaderName, 'mc' => $row->mc]) : '' }}</li>
                        @endforelse
                        @if ($otherRows)
                            <li role="presentation" class="mb-dd-sep">{{ __('modboard::ui.download.other_heading') }}</li>
                            @foreach ($otherRows as $v)
                                @include('modboard::partials.download-option')
                            @endforeach
                        @endif
                        @if ($dlMoreLoaded)
                            @if (! $otherRows)
                                <li role="presentation" class="mb-dd-sep">{{ __('modboard::ui.download.no_other', ['loader' => $loaderName]) }}</li>
                            @endif
                        @else
                            <li role="presentation">
                                <button type="button" class="mb-more-row" wire:click="loadAllVersions" wire:loading.attr="disabled" wire:target="loadAllVersions">
                                    <span wire:loading.remove wire:target="loadAllVersions">{{ __('modboard::ui.download.show_other') }}</span>
                                    <span wire:loading wire:target="loadAllVersions">{{ __('modboard::ui.download.loading_other') }}</span>
                                </button>
                            </li>
                        @endif
                    </ul>
                </div>
                @if ($notFit)
                    <div class="mb-warnbox" role="alert">&#9888; {{ __('modboard::ui.download.wrong_mc', ['mc' => $row->mc]) }}</div>
                @endif
                <div class="mb-row" style="justify-content:space-between;gap:8px">
                    <label class="mb-check" style="align-items:center;font-size:13px">
                        <input type="checkbox" wire:model="dlPin" @disabled($notFit) @checked($notFit)>
                        {{ __('modboard::ui.download.pin') }}
                    </label>
                    @if ($dl['filePage'] !== '' && \Kindaw\Modboard\Filament\Support\Board::isSecureUrl($dl['filePage']))
                        <a class="mb-sub" style="font-size:13px;font-weight:500;color:var(--mb-primary)" href="{{ $dl['filePage'] }}" target="_blank" rel="noopener noreferrer">{{ __('modboard::ui.download.changelog') }} &#8599;</a>
                    @endif
                </div>
                @if ($dl['newer'])
                    <p class="mb-sub" style="margin:0">{{ __('modboard::ui.download.newer', ['version' => $dl['newer']['version'], 'type' => $dl['newer']['type']]) }}</p>
                @endif
            </div>

            @if ($dl['required'] || $dl['have'] || $dl['nofile'] || $dl['optional'])
                <section class="mb-stack" style="gap:8px">
                    <div class="mb-row" style="gap:8px;align-items:baseline">
                        <h3 style="font-size:15px">{{ __('modboard::ui.download.deps') }}</h3>
                        <span class="mb-sub">{{ __('modboard::ui.download.deps_help', ['version' => $dl['version']]) }}</span>
                    </div>
                    <ul class="mb-deps">
                        @foreach ($dl['required'] as $d)
                            @php
                                $ticked = in_array($d['key'], $dlRequired, true);
                                $dIcon = \Kindaw\Modboard\Filament\Support\Board::safeIcon($d['icon']);
                            @endphp
                            <li wire:key="dep-{{ $d['key'] }}">
                                <input type="checkbox" id="mb-dep-{{ $loop->index }}" value="{{ $d['key'] }}" wire:model.live="dlRequired">
                                <span class="mb-ico mb-sm" aria-hidden="true">@if ($dIcon)<img src="{{ $dIcon }}" alt="" referrerpolicy="no-referrer">@else{{ \Kindaw\Modboard\Filament\Support\Board::initials($d['title']) }}@endif</span>
                                <label class="mb-grow" for="mb-dep-{{ $loop->index }}">
                                    <span style="font-weight:500">{{ $d['title'] }} <span class="mb-sub mb-mono">{{ $d['version'] }}</span></span>
                                    <span class="mb-sub">{{ __('modboard::ui.download.why_direct', ['title' => $d['via'] ?: $dl['title']]) }}</span>
                                </label>
                                <span class="mb-badge mb-b-primary">{{ __('modboard::ui.download.required') }}</span>
                                <span class="mb-badge {{ $ticked ? 'mb-b-ok' : 'mb-b-gray' }}">{{ $ticked ? __('modboard::ui.download.will_add') : __('modboard::ui.download.skipped') }}</span>
                            </li>
                        @endforeach
                        @foreach ($dl['optional'] as $d)
                            @php
                                $ticked = in_array($d['key'], $dlOptional, true);
                                $dIcon = \Kindaw\Modboard\Filament\Support\Board::safeIcon($d['icon']);
                            @endphp
                            <li wire:key="optdep-{{ $d['key'] }}">
                                <input type="checkbox" id="mb-optdep-{{ $loop->index }}" value="{{ $d['key'] }}" wire:model.live="dlOptional">
                                <span class="mb-ico mb-sm" aria-hidden="true">@if ($dIcon)<img src="{{ $dIcon }}" alt="" referrerpolicy="no-referrer">@else{{ \Kindaw\Modboard\Filament\Support\Board::initials($d['title']) }}@endif</span>
                                <label class="mb-grow" for="mb-optdep-{{ $loop->index }}">
                                    <span style="font-weight:500">{{ $d['title'] }} <span class="mb-sub mb-mono">{{ $d['version'] }}</span></span>
                                    <span class="mb-sub">{{ __('modboard::ui.download.why_optional', ['title' => $dl['title']]) }}</span>
                                </label>
                                <span class="mb-badge mb-b-info">{{ __('modboard::ui.download.optional') }}</span>
                                <span class="mb-badge {{ $ticked ? 'mb-b-ok' : 'mb-b-gray' }}">{{ $ticked ? __('modboard::ui.download.will_add') : __('modboard::ui.download.not_added') }}</span>
                            </li>
                        @endforeach
                        @foreach ($dl['have'] as $t)
                            <li>
                                <input type="checkbox" checked disabled aria-label="{{ $t }}">
                                <span class="mb-ico mb-sm" aria-hidden="true">{{ \Kindaw\Modboard\Filament\Support\Board::initials($t) }}</span>
                                <span class="mb-grow"><span style="font-weight:500">{{ $t }}</span></span>
                                <span class="mb-badge mb-b-primary">{{ __('modboard::ui.download.required') }}</span>
                                <span class="mb-badge mb-b-gray">{{ __('modboard::ui.download.have') }}</span>
                            </li>
                        @endforeach
                        @foreach ($dl['nofile'] as $d)
                            <li>
                                <input type="checkbox" disabled aria-label="{{ $d['title'] }}">
                                <span class="mb-ico mb-sm" aria-hidden="true">{{ \Kindaw\Modboard\Filament\Support\Board::initials($d['title']) }}</span>
                                <span class="mb-grow">
                                    <span style="font-weight:500">{{ $d['title'] }}</span><br>
                                    <span class="mb-sub">{{ __('modboard::ui.download.needed_by', ['title' => $d['via']]) }}</span>
                                </span>
                                <span class="mb-badge mb-b-primary">{{ __('modboard::ui.download.required') }}</span>
                                <span class="mb-badge mb-b-warn">&#9888; {{ __('modboard::ui.download.nofile') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($dl['inList'] && $dlMode === 'add')
                <div class="mb-warnbox">{{ __('modboard::ui.download.already') }}</div>
            @endif
        </div>
        <x-slot name="footer">
            <div class="mb-row" style="width:100%">
                <span class="mb-sub mb-grow" style="font-size:14px;flex-basis:220px">
                    {{ $dlMode === 'change'
                        ? __('modboard::ui.download.summary_change', ['title' => $dl['title'], 'version' => $cur['version'] ?? $dl['version']])
                        : trans_choice('modboard::ui.download.summary_add', $depCount, ['title' => $dl['title'], 'count' => $depCount]) }}
                    {{ __('modboard::ui.download.footer') }}
                </span>
                <x-filament::button color="gray" wire:click="closeDownload" x-on:click="$dispatch('close-modal', { id: 'mb-download' })">{{ __('modboard::ui.cancel') }}</x-filament::button>
                {{-- Closes at once; the server adds in the background and shows "Added" (or the error) as a notification. --}}
                <x-filament::button icon="tabler-download" wire:click="confirmDownload" x-on:click="$dispatch('close-modal', { id: 'mb-download' })" wire:loading.attr="disabled" wire:target="confirmDownload,dlVersionId" :disabled="$dl['inList'] && $dlMode === 'add'">
                    {{ $dlMode === 'change' ? __('modboard::ui.download.use_version') : __('modboard::ui.download.add', ['count' => $depCount + 1]) }}
                </x-filament::button>
            </div>
        </x-slot>
    @endif
</x-filament::modal>

{{-- Force apply --}}
<x-filament::modal id="mb-force" width="lg">
    <x-slot name="heading">{{ __('modboard::ui.force.title') }}</x-slot>
    <div class="mb mb-stack">
        <label class="mb-check">
            <input type="radio" name="mb-force-mode" value="warn" wire:model="forceMode">
            <span>{{ __('modboard::ui.force.warn') }}<br><span class="mb-sub">{{ __('modboard::ui.force.warn_help', ['seconds' => \Kindaw\Modboard\Filament\Support\UiSettings::countdown()]) }}</span></span>
        </label>
        <label class="mb-check">
            <input type="radio" name="mb-force-mode" value="now" wire:model="forceMode">
            <span>{{ __('modboard::ui.force.now') }}<br><span class="mb-sub">{{ __('modboard::ui.force.now_help') }}</span></span>
        </label>
    </div>
    <x-slot name="footer">
        <div class="mb-row" style="justify-content:flex-end">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'mb-force' })">{{ __('modboard::ui.cancel') }}</x-filament::button>
            <x-filament::button color="danger" wire:click="forceApply" wire:loading.attr="disabled">{{ __('modboard::ui.force.go') }}</x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>
