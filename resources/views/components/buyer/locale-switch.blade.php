{{-- RU / KY. Тот же механизм, что и везде: POST /locale/{locale}, выбор хранится в сессии и профиле. --}}
<div {{ $attributes->class('flex items-center gap-1 rounded-xl bg-fr-surface p-1') }} role="group" aria-label="{{ __('Язык интерфейса') }}">
    @foreach (\App\Enums\Locale::cases() as $locale)
        @php($current = app()->getLocale() === $locale->value)
        <form method="POST" action="{{ route('locale.update', $locale) }}">
            @csrf
            <button
                type="submit"
                aria-pressed="{{ $current ? 'true' : 'false' }}"
                title="{{ $locale->label() }}"
                lang="{{ $locale->value }}"
                data-test="locale-{{ $locale->value }}"
                @class([
                    'fr-focus fr-caption flex h-11 min-w-11 items-center justify-center rounded-lg px-3',
                    'bg-fr-surface-2 text-fr-ink' => $current,
                    'text-fr-muted hover:text-fr-ink' => ! $current,
                ])
            >{{ $locale->shortLabel() }}</button>
        </form>
    @endforeach
</div>
