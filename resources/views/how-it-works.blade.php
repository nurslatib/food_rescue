{{-- «Как это работает»: статическая страница, три шага. --}}
<x-layouts::buyer :title="__('Как это работает')">
    <h1 class="fr-h1 text-fr-ink">{{ __('Как это работает') }}</h1>
    <p class="fr-text mt-2 max-w-2xl text-fr-ink-2">
        {{ __('Пекарни, кофейни и кафе Бишкека продают то, что осталось к концу дня, со скидкой от :percent%.', ['percent' => config('foodrescue.offer.min_discount_percent')]) }}
    </p>

    @php($steps = [
        ['icon' => 'ticket', 'title' => __('Забронируйте'), 'text' => __('Выберите предложение в ленте и нажмите «Забронировать». Платить сейчас не нужно.')],
        ['icon' => 'clock', 'title' => __('Придите в окно выдачи'), 'text' => __('Заведение ждёт вас в указанное время. Адрес и маршрут — в «Моих бронях».')],
        ['icon' => 'banknotes', 'title' => __('Покажите код и оплатите на месте'), 'text' => __('Назовите шестизначный код сотруднику и оплатите наличными или QR заведения.')],
    ])

    <ol class="mt-8 grid gap-3 md:grid-cols-3 md:gap-6">
        @foreach ($steps as $step)
            <li class="rounded-[20px] border border-fr-line bg-fr-surface p-6">
                <span class="flex size-10 items-center justify-center rounded-xl bg-fr-brand-soft text-fr-brand-soft-ink" aria-hidden="true">
                    <flux:icon :name="$step['icon']" variant="outline" class="size-5" />
                </span>
                <p class="fr-caption mt-4 text-fr-muted">{{ __('Шаг :n', ['n' => $loop->iteration]) }}</p>
                <h2 class="fr-card-title mt-1 text-fr-ink">{{ $step['title'] }}</h2>
                <p class="fr-text mt-2 text-fr-ink-2">{{ $step['text'] }}</p>
            </li>
        @endforeach
    </ol>

    <a href="{{ route('home') }}" wire:navigate class="fr-focus fr-text mt-8 inline-flex h-12 items-center rounded-xl bg-fr-brand px-6 font-bold text-fr-on-brand hover:bg-fr-brand-hover">
        {{ __('Смотреть предложения') }}
    </a>
</x-layouts::buyer>
