<div class="mb-stack">
    <p class="mb-muted">{{ __('modboard::ui.history.intro', ['server' => $server->name]) }}</p>

    <div class="mb-card" style="padding:0;overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:14px">
            <thead>
                <tr class="mb-sub" style="text-align:left">
                    <th style="padding:10px 16px">{{ __('modboard::ui.history.change') }}</th>
                    <th style="padding:10px 16px">{{ __('modboard::ui.history.by') }}</th>
                    <th style="padding:10px 16px">{{ __('modboard::ui.history.when') }}</th>
                    <th style="padding:10px 16px"><span class="sr-only">{{ __('modboard::ui.history.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($snapshots as $i => $s)
                    <tr wire:key="snap-{{ $s->id }}" style="border-top:1px solid var(--mb-line)">
                        <td style="padding:10px 16px">
                            {{ $s->message }}
                            @if ($i === 0)
                                <span class="mb-badge mb-b-ok">{{ __('modboard::ui.history.current') }}</span>
                            @endif
                        </td>
                        <td style="padding:10px 16px" class="mb-muted">{{ $userNames[$s->user_id] ?? __('modboard::ui.history.system') }}</td>
                        <td style="padding:10px 16px" class="mb-muted" title="{{ $s->created_at?->toDateTimeString() }}">{{ $s->created_at?->diffForHumans() }}</td>
                        <td style="padding:10px 16px;text-align:right">
                            @if ($perm['manage'] && $i > 0)
                                <x-filament::button size="xs" color="gray" wire:click="rollback({{ (int) $s->id }})" wire:confirm="{{ __('modboard::ui.history.confirm') }}">
                                    {{ __('modboard::ui.history.roll_back') }}
                                </x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="padding:16px" class="mb-muted">{{ __('modboard::ui.history.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
