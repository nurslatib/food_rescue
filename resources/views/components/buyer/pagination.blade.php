{{-- Пагинация истории в теме покупателя: «Назад» / «Дальше» через методы WithPagination. --}}
@props(['paginator'])

@if ($paginator->hasPages())
    <nav class="mt-4 flex items-center justify-between gap-3" aria-label="{{ __('Страницы истории') }}">
        <button type="button" wire:click="previousPage" @disabled($paginator->onFirstPage()) class="fr-focus fr-caption flex h-11 items-center rounded-xl border border-fr-line px-4 text-fr-ink disabled:text-fr-muted">
            {{ __('Назад') }}
        </button>
        <span class="fr-caption text-fr-muted">{{ __(':page из :last', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        <button type="button" wire:click="nextPage" @disabled(! $paginator->hasMorePages()) class="fr-focus fr-caption flex h-11 items-center rounded-xl border border-fr-line px-4 text-fr-ink disabled:text-fr-muted">
            {{ __('Дальше') }}
        </button>
    </nav>
@endif
