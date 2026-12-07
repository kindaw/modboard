@if ($bPages > 1)
    <nav class="mb-pages" aria-label="{{ __('modboard::ui.browse.pages') }}">
        <x-filament::button size="sm" color="gray" wire:click="goToPage({{ $bPage - 1 }})" :disabled="$bPage <= 1">&larr;</x-filament::button>
        <span class="mb-sub">{{ __('modboard::ui.browse.page_of', ['page' => $bPage, 'pages' => $bPages]) }}</span>
        <x-filament::button size="sm" color="gray" wire:click="goToPage({{ $bPage + 1 }})" :disabled="$bPage >= $bPages">&rarr;</x-filament::button>
    </nav>
@endif
