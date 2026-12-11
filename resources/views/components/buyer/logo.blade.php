{{-- Логотип покупателя: зелёный квадрат с листом и название. --}}
{{-- textClass: на планшете название прячем (sr-only), чтобы меню на кыргызском поместилось в строку. --}}
@props(['compact' => false, 'textClass' => ''])

<a href="{{ route('home') }}" wire:navigate {{ $attributes->class('fr-focus flex min-h-11 items-center gap-3 rounded-xl') }}>
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-fr-brand text-fr-on-brand" aria-hidden="true">
        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14Z" />
            <path d="M5 19 13 11" />
        </svg>
    </span>
    <span @class(['fr-card-title whitespace-nowrap text-fr-ink', $textClass])>
        Food Rescue
        @unless ($compact)
            <span class="text-fr-ink-2">KG</span>
        @endunless
    </span>
</a>
