{{-- Чип фильтра. Выбранный — brand, остальные — сплошная поверхность (лежат на видео). --}}
@props(['pressed' => false])

<button
    type="button"
    aria-pressed="{{ $pressed ? 'true' : 'false' }}"
    {{ $attributes->class([
        'fr-focus fr-text flex h-11 shrink-0 items-center gap-2 rounded-full border px-4 whitespace-nowrap',
        'border-fr-brand bg-fr-brand font-extrabold text-fr-on-brand' => $pressed,
        'border-fr-line bg-fr-surface text-fr-ink hover:border-fr-muted' => ! $pressed,
    ]) }}
>{{ $slot }}</button>
