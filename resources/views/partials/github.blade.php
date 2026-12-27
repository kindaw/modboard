{{-- The repo connection: one status line, the form behind "Edit connection" (open until a repo and token are saved). --}}
<section class="mb-card mb-stack" x-data="{ edit: {{ $ghRepoName !== '' && $ghHasToken ? 'false' : 'true' }} }">
    <div class="mb-row mb-between">
        <div class="mb-stack" style="gap:2px">
            @if ($ghRepoName !== '')
                <div class="mb-title">{{ $ghRepoName }} <span class="mb-sub">· {{ $ghBranchName }}</span></div>
            @endif
            <p class="mb-sub">
                {{ $ghHasToken ? __('modboard::ui.sync.connected') : __('modboard::ui.github.token_unset') }} ·
                @if ($ghPushedAt)
                    {{ __('modboard::ui.github.last', ['when' => $ghPushedAt->diffForHumans(), 'sha' => substr((string) $ghPushedSha, 0, 7)]) }}
                @else
                    {{ __('modboard::ui.github.never') }}
                @endif
            </p>
        </div>
        <x-filament::button color="gray" x-on:click="edit = ! edit" x-bind:aria-expanded="edit">{{ __('modboard::ui.sync.edit') }}</x-filament::button>
    </div>

    <div class="mb-stack" x-show="edit" x-cloak>
        <p class="mb-muted">{{ __('modboard::ui.github.intro') }}</p>
        <div class="mb-row">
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
    </div>
</section>
