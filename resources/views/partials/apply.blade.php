@php
    $groups = [
        ['id' => 'added', 'color' => 'ok', 'items' => $plan['added']],
        ['id' => 'changed', 'color' => 'info', 'items' => $plan['changed']],
        ['id' => 'removed', 'color' => 'bad', 'items' => $plan['removed']],
        ['id' => 'missing', 'color' => 'warn', 'items' => $plan['missing']],
        ['id' => 'purple', 'color' => 'hand', 'items' => $plan['purple']],
    ];
    $state = $progress['state'];
    $showProgress = $busy || in_array($state, ['done', 'failed', 'cancelled'], true);
    // Per-jar progress of the running (or last) apply, shown as a fill on each row it writes.
    $jars = $showProgress ? ($progress['jars'] ?? []) : [];
@endphp

<div class="mb-stack" @if ($busy) wire:poll.1s @elseif ($scanning || $adopting) wire:poll.2s @endif>
    <div class="mb-row mb-between">
        <div class="mb-stack" style="gap:6px">
            <h2>{{ __('modboard::ui.apply.title', ['server' => $server->name]) }}</h2>
            <div class="mb-row" style="gap:8px">
                @if ($status === null)
                    <span class="mb-badge mb-b-warn">{{ __('modboard::ui.apply.status_unknown') }}</span>
                @else
                    <span class="mb-badge {{ $status === 'running' ? 'mb-b-ok' : 'mb-b-gray' }}">{{ __('modboard::ui.apply.status', ['status' => $status]) }}</span>
                @endif
                <span class="mb-sub">
                    @if ($scanning)
                        {{ __('modboard::ui.apply.scanning') }}
                    @elseif ($scannedAt)
                        {{ __('modboard::ui.apply.scanned', ['when' => $scannedAt->diffForHumans()]) }}
                    @else
                        {{ __('modboard::ui.apply.never_scanned') }}
                    @endif
                    @if ($appliedAt)
                        &middot; {{ __('modboard::ui.apply.applied', ['when' => $appliedAt->diffForHumans()]) }}
                    @endif
                </span>
            </div>
        </div>
        <div class="mb-row" style="gap:8px">
            @if ($perm['manage'])
                <x-filament::button color="gray" icon="tabler-folder-search" wire:click="syncFolder" :disabled="$scanning || $adopting"
                    :tooltip="__('modboard::ui.apply.sync_help')">
                    {{ __('modboard::ui.apply.sync') }}
                </x-filament::button>
            @endif
            <x-filament::button color="gray" icon="tabler-refresh" wire:click="rescan" :disabled="$scanning || $adopting">
                {{ __('modboard::ui.apply.rescan') }}
            </x-filament::button>
        </div>
    </div>

    @if ($adopting || ($adopt['state'] !== 'idle' && ($adopt['failed'] || $adopt['error'])))
        <div class="mb-card mb-stack" role="status" aria-live="polite">
            @if ($adopting)
                <p>{{ $adopt['total'] ? __('modboard::ui.apply.adopting', ['done' => $adopt['done'], 'total' => $adopt['total'], 'file' => $adopt['filename']]) : __('modboard::ui.apply.adopt_waiting') }}</p>
            @endif
            @if ($adopt['error'])
                <div class="mb-errbox">{{ $adopt['error'] }}</div>
            @endif
            @foreach ($adopt['failed'] as $f)
                <div class="mb-errbox">{{ __('modboard::ui.apply.adopt_failed', ['file' => $f['filename'], 'error' => $f['error']]) }}</div>
            @endforeach
        </div>
    @endif

    @if ($showProgress)
        <div class="mb-card mb-stack">
            <div class="mb-row mb-between">
                <h3>{{ __('modboard::ui.apply.progress_title') }}</h3>
                <span class="mb-badge {{ $state === 'failed' ? 'mb-b-bad' : ($state === 'done' ? 'mb-b-ok' : 'mb-b-warn') }}">
                    {{ __('modboard::ui.apply.state_'.$state) }}
                    @if ($state === 'warning' && $progress['secondsLeft'] !== null)
                        &middot; {{ __('modboard::ui.apply.seconds_left', ['seconds' => (int) $progress['secondsLeft']]) }}
                    @endif
                </span>
            </div>
            <ol class="mb-steps" aria-label="{{ __('modboard::ui.apply.stages') }}">
                @foreach ($stages['steps'] as $k => $s)
                    @if ($k)
                        <li class="mb-steps-ln {{ $s['state'] !== 'todo' ? 'mb-on' : '' }}" aria-hidden="true"></li>
                    @endif
                    <li class="mb-step-{{ $s['state'] }}" @if ($s['state'] === 'current') aria-current="step" @endif>
                        <span class="mb-step-dot" aria-hidden="true">@if ($s['state'] === 'done')&#10003;@elseif ($s['state'] === 'failed')!@else{{ $k + 1 }}@endif</span>
                        <span class="mb-step-lbl">{{ __('modboard::ui.apply.stage_'.$s['id']) }}</span>
                    </li>
                @endforeach
            </ol>
            <div class="mb-row" style="flex-wrap:nowrap;gap:10px">
                <div class="mb-track" role="progressbar" aria-label="{{ __('modboard::ui.apply.progress_title') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $stages['pct'] }}">
                    <div class="mb-track-fill {{ $state === 'failed' ? 'mb-bad' : ($state === 'done' ? 'mb-ok' : ($busy ? 'mb-live' : '')) }}" style="width:{{ $stages['pct'] }}%"></div>
                </div>
                <span class="mb-pct">{{ $stages['pct'] }}%</span>
            </div>
            @if ($progress['message'])
                <p class="mb-muted" role="status" aria-live="polite">{{ $progress['message'] }}</p>
            @endif
            @if ($progress['error'])
                <div class="mb-errbox">{{ $progress['error'] }}</div>
            @endif
            @if ($busy && $perm['apply'])
                <div>
                    <x-filament::button color="danger" wire:click="cancelApply">{{ __('modboard::ui.apply.cancel') }}</x-filament::button>
                </div>
            @endif
        </div>
    @endif

    @if ($plan['count'] === 0 && ! $plan['purple'])
        <div class="mb-card">
            <h3>{{ __('modboard::ui.apply.nothing_title') }}</h3>
            <p class="mb-muted">{{ __('modboard::ui.apply.nothing_text') }}</p>
        </div>
    @endif

    @foreach ($groups as $g)
        @continue(! $g['items'])
        <section class="mb-group" style="--c: var(--mb-{{ $g['color'] }})">
            <div class="mb-ghead">
                <span class="mb-dot" aria-hidden="true"></span>
                <h2>{{ __('modboard::ui.apply.group_'.$g['id']) }}</h2>
                <span class="mb-badge mb-b-{{ $g['color'] }}">{{ count($g['items']) }}</span>
                @if ($g['id'] === 'purple' && $perm['manage'])
                    <x-filament::button size="sm" color="gray" wire:click="adoptAll" :disabled="$adopting">{{ __('modboard::ui.apply.adopt_all') }}</x-filament::button>
                @endif
            </div>
            <p class="mb-sub">{{ __('modboard::ui.apply.hint_'.$g['id']) }}</p>
            <ul class="mb-list">
                @foreach ($g['items'] as $i => $it)
                    @php
                        $jar = $jars[$it['filename'] ?? ''] ?? null;
                        $fill = $jar === null ? null : match ($jar['st'] ?? '') {
                            'done' => ['var(--mb-ok)', 10, 100], 'failed' => ['var(--mb-bad)', 16, max(4, (int) $jar['pct'])],
                            'busy' => ['var(--mb-primary)', 16, (int) $jar['pct']], default => null };
                    @endphp
                    <li class="mb-item {{ ($jar['st'] ?? '') === 'queued' ? 'mb-queued' : '' }}" wire:key="plan-{{ $g['id'] }}-{{ $i }}"
                        @if ($fill) style="background:linear-gradient(90deg,color-mix(in srgb,{{ $fill[0] }} {{ $fill[1] }}%,var(--mb-card)) {{ $fill[2] }}%,var(--mb-card) {{ $fill[2] }}%)" @endif>
                        <div class="mb-grow">
                            <div class="mb-title">{{ $it['title'] ?? $it['filename'] }}</div>
                            <div class="mb-sub mb-mono">mods/{{ $it['filename'] }}</div>
                        </div>
                        <div class="mb-sub">
                            @switch($g['id'])
                                @case('added') {{ $it['version'] ?? '' }} @break
                                @case('changed') {{ $it['from'] ?? '' }} &rarr; {{ $it['to'] ?? '' }} @break
                                @case('removed') {{ __('modboard::ui.apply.why_'.($it['why'] ?? 'removed')) }} @break
                                @case('missing') {{ __('modboard::ui.apply.why_missing') }} @break
                                @case('purple')
                                    @if (! empty($it['known'])) {{ __('modboard::ui.apply.known_as', ['title' => $it['known']]) }} @endif
                                    @if (! empty($it['size'])) {{ \Illuminate\Support\Number::fileSize((int) $it['size']) }} @endif
                                @break
                            @endswitch
                        </div>
                        @if ($jar && ($jar['st'] ?? '') !== 'queued')
                            <span class="mb-pct {{ $jar['st'] === 'done' ? 'mb-ok-t' : ($jar['st'] === 'failed' ? 'mb-bad-t' : '') }}">
                                @if ($jar['st'] === 'done') &#10003;
                                @elseif ($jar['st'] === 'failed') {{ __('modboard::ui.apply.state_failed') }}
                                @else {{ ! empty($jar['est']) ? '~' : '' }}{{ (int) $jar['pct'] }}%
                                @endif
                            </span>
                        @endif
                        @if ($perm['manage'])
                            @if ($g['id'] === 'purple')
                                <x-filament::button size="xs" color="gray" wire:click="adopt({{ \Illuminate\Support\Js::from($it['filename']) }})">{{ __('modboard::ui.apply.adopt') }}</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="removeOnApply({{ \Illuminate\Support\Js::from($it['filename']) }})">{{ __('modboard::ui.apply.remove_on_apply') }}</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="ignoreJar({{ \Illuminate\Support\Js::from($it['sha1']) }})">{{ __('modboard::ui.apply.ignore') }}</x-filament::button>
                            @elseif ($g['id'] === 'removed' && ($it['why'] ?? '') === 'by_hand')
                                <x-filament::button size="xs" color="gray" wire:click="removeOnApply({{ \Illuminate\Support\Js::from($it['filename']) }}, false)">{{ __('modboard::ui.apply.keep') }}</x-filament::button>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    @if ($plan['count'] > 0)
        <div class="mb-card mb-stack">
            <h2>{{ __('modboard::ui.apply.changes_n', ['count' => $plan['count']]) }}</h2>
            <p class="mb-muted">{{ __('modboard::ui.apply.writes_only') }}</p>
            @if (! $canApply)
                <div class="mb-warnbox">{{ $status === null ? __('modboard::ui.apply.status_unknown_help') : __('modboard::ui.apply.not_stopped') }}</div>
            @endif
            @if (! $perm['apply'])
                <p class="mb-sub">{{ __('modboard::ui.apply.no_permission') }}</p>
            @else
                <div class="mb-row">
                    <x-filament::button wire:click="apply" :disabled="! $canApply || $busy" wire:loading.attr="disabled">
                        {{ __('modboard::ui.apply.apply') }}
                    </x-filament::button>
                    @if ($perm['force'])
                        <x-filament::button color="danger" outlined x-on:click="$dispatch('open-modal', { id: 'mb-force' })" :disabled="$busy">
                            {{ __('modboard::ui.apply.force') }}
                        </x-filament::button>
                    @else
                        <span class="mb-sub">{{ __('modboard::ui.apply.force_needs_power') }}</span>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
