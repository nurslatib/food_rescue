{{-- Переключатель языка: POST-форма, потому что выбор сохраняется (в сессии и профиле). --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-1 text-sm']) }}>
    @foreach (\App\Enums\Locale::cases() as $locale)
        <form method="POST" action="{{ route('locale.update', $locale) }}">
            @csrf
            <button
                type="submit"
                @class([
                    'rounded px-2 py-1',
                    'font-semibold text-zinc-900 dark:text-white' => app()->getLocale() === $locale->value,
                    'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => app()->getLocale() !== $locale->value,
                ])
                aria-pressed="{{ app()->getLocale() === $locale->value ? 'true' : 'false' }}"
                lang="{{ $locale->value }}"
                data-test="locale-{{ $locale->value }}"
            >
                {{ $locale->label() }}
            </button>
        </form>
    @endforeach
</div>
