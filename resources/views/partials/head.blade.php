<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{-- __() нужен для заголовков из #[Title(...)] Livewire: сам Livewire их не переводит. --}}
    {{ filled($title ?? null) ? __($title).' — '.config('app.name') : config('app.name') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

{{-- Только нужное семейство: Manrope грузится лишь на экранах покупателя (layouts::buyer). --}}
@fonts($fonts ?? 'instrument-sans')

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
