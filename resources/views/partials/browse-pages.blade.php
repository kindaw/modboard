{{-- Page arrows; $per adds the "per page" choice (bottom of the cards look). --}}
@php $per = $per ?? false; @endphp
@if ($bPages > 1 || $per)
    <div class="mb-pagebar{{ $per ? ' mb-pagebar-foot' : '' }}">
        @if ($bPages > 1)
            <nav class="mb-pages" aria-label="{{ __('modboard::ui.browse.pages') }}">
                <x-filament::button size="sm" color="gray" wire:click="goToPage({{ $bPage - 1 }})" :disabled="$bPage <= 1" :aria-label="__('modboard::ui.browse.prev_page')">&larr;</x-filament::button>
                <span class="mb-sub">{{ __('modboard::ui.browse.page_of', ['page' => $bPage, 'pages' => $bPages]) }}</span>
                <x-filament::button size="sm" color="gray" wire:click="goToPage({{ $bPage + 1 }})" :disabled="$bPage >= $bPages" :aria-label="__('modboard::ui.browse.next_page')">&rarr;</x-filament::button>
            </nav>
        @endif
        @if ($per)
            <label class="mb-pill mb-perpage">{{ __('modboard::ui.browse.per_page') }}
                <select wire:model.live="bPer">
                    @foreach (\Kindaw\Modboard\Filament\Support\ModSearch::PER_PAGE as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                </select>
            </label>
        @endif
    </div>
@endif
