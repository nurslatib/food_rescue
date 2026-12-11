{{-- Страница предложения. Телефон: фото во всю ширину с кнопкой «Назад», ниже сплошной лист,
     внизу закреплённая панель брони. Компьютер (lg): две колонки, справа липкая панель.
     Браузер спрашивает геолокацию, чтобы показать расстояние; на сервере координаты не храним. --}}
<div x-data x-init="navigator.geolocation?.getCurrentPosition((position) => $wire.setLocation(position.coords.latitude, position.coords.longitude))">
    @php($partner = $offer->partner)
    @php($reason = $this->blockReason)
    @php($backUrl = route('home', $back))
    @php($pickupNote = $this->pickupNote())
    @php($panelProps = ['reason' => $reason, 'maxQuantity' => $this->maxQuantity(), 'totals' => $this->totalLabels(), 'cancelNote' => $this->cancelNote()])
    @php($reviews = $partner->showsRating() ? '★ '.$partner->ratingLabel().' ('.trans_choice(':count отзыв|:count отзыва|:count отзывов', $partner->rating_count).')' : null)

    <a href="{{ $backUrl }}" wire:navigate class="fr-focus fr-text mb-6 hidden items-center gap-2 rounded text-fr-ink-2 hover:text-fr-ink lg:inline-flex" data-test="back-link">
        <flux:icon name="chevron-left" variant="micro" />
        {{ __('Все предложения') }}
    </a>

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_432px] lg:items-start lg:gap-12">
        <div>
            {{-- Фото: на телефоне во всю ширину экрана, на компьютере — скруглённое. --}}
            <div class="relative -mx-5 lg:mx-0">
                <x-buyer.offer-image :offer="$offer" variant="page" class="aspect-video w-full lg:rounded-3xl lg:overflow-hidden" />

                <a href="{{ $backUrl }}" wire:navigate class="fr-focus absolute start-4 top-[max(1rem,env(safe-area-inset-top))] flex size-11 items-center justify-center rounded-full bg-fr-surface text-fr-ink lg:hidden" aria-label="{{ __('Все предложения') }}">
                    <flux:icon name="chevron-left" variant="mini" />
                </a>
            </div>

            {{-- Телефон: сплошной лист, заезжает на фото на 24px. На компьютере — прозрачный (лежит на видео). --}}
            <div class="relative -mx-5 -mt-6 rounded-t-[24px] bg-fr-surface px-5 pt-6 pb-8 lg:mx-0 lg:mt-8 lg:rounded-none lg:bg-transparent lg:p-0">
                <div class="lg:hidden">
                    <div class="fr-caption flex items-center justify-between gap-3 text-fr-muted">
                        <span class="truncate">{{ $partner->name }} · {{ $partner->type->label() }}</span>
                        @if ($reviews)
                            <span class="shrink-0" data-test="partner-rating">{{ $reviews }}</span>
                        @endif
                    </div>
                    <h1 class="fr-title mt-2 text-fr-ink">{{ $offer->title }}</h1>
                    <x-buyer.price-line :offer="$offer" class="mt-3" />

                    @if ($offer->description)
                        <p class="fr-text mt-4 text-fr-ink-2">{{ $offer->description }}</p>
                    @endif
                    @if ($offer->best_before)
                        <p class="fr-caption mt-2 text-fr-muted">{{ __('Годен до: :date', ['date' => $offer->best_before->translatedFormat('j F')]) }}</p>
                    @endif

                    <x-buyer.offer-facts :offer="$offer" :pickup-note="$pickupNote" :distance="$distanceKm" :route-url="$partner->twoGisRouteUrl()" layout="sheet" class="mt-5" />

                    <p class="fr-text mt-4 flex items-center gap-3 rounded-2xl bg-fr-surface-2 px-4 py-3 text-fr-ink-2">
                        <flux:icon name="banknotes" variant="outline" class="size-5 shrink-0" />
                        {{ __('Оплата при получении в заведении') }}
                    </p>
                </div>

                {{-- Компьютер: описание прямо на видео — только ink и ink-2. --}}
                @if ($offer->description)
                    <div class="hidden lg:block">
                        <h2 class="fr-h2 text-fr-ink">{{ $offer->kind === \App\Enums\OfferKind::SurpriseBox ? __('Что может быть внутри') : __('Описание') }}</h2>
                        <p class="fr-text mt-2 text-fr-ink-2">{{ $offer->description }}</p>
                        @if ($offer->best_before)
                            <p class="fr-caption mt-2 text-fr-ink-2">{{ __('Годен до: :date', ['date' => $offer->best_before->translatedFormat('j F')]) }}</p>
                        @endif
                    </div>
                @endif

                {{-- Карточка заведения с картой. Тексты отзывов покупателям не показываем — только оценку. --}}
                <section class="mt-6 rounded-[20px] border border-fr-line bg-fr-surface p-4 lg:p-5" aria-label="{{ __('Заведение') }}">
                    <div class="flex items-center gap-4">
                        <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl" style="background-color: {{ $partner->type->defaultImageColors()['bg'] }}" aria-hidden="true">
                            <img src="{{ $partner->type->defaultImageUrl() }}" alt="" class="h-full w-full object-contain">
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="fr-card-title truncate text-fr-ink">{{ $partner->name }}</p>
                            <p class="fr-caption text-fr-muted">
                                {{ $partner->type->label() }} · {{ $partner->address }}@if ($reviews) · <span data-test="partner-rating">{{ $reviews }}</span>@endif
                            </p>
                        </div>
                        {{-- 2GIS открывает только приложение — на телефоне; на компьютере — точка на openstreetmap.org. --}}
                        <a href="{{ $partner->osmUrl() }}" target="_blank" rel="noopener" class="fr-focus fr-caption hidden h-11 shrink-0 items-center gap-2 rounded-xl border border-fr-line px-4 text-fr-ink hover:border-fr-muted md:flex">
                            <flux:icon name="paper-airplane" variant="micro" />
                            {{ __('Маршрут') }}
                        </a>
                    </div>

                    <div
                        wire:ignore
                        x-data="pointMap({ lat: @js($partner->lat), lng: @js($partner->lng), zoom: 16 })"
                        class="z-0 mt-4 h-48 w-full overflow-hidden rounded-xl border border-fr-line"
                    ></div>
                </section>
            </div>
        </div>

        {{-- Компьютер: липкая панель брони. --}}
        <aside class="hidden rounded-3xl border border-fr-line bg-fr-surface p-7 lg:sticky lg:top-24 lg:block">
            <p class="fr-caption text-fr-muted">{{ $partner->name }} · {{ $partner->type->label() }}</p>
            <h1 class="fr-title mt-2 text-fr-ink">{{ $offer->title }}</h1>
            <x-buyer.price-line :offer="$offer" class="mt-4" />

            <x-buyer.offer-facts :offer="$offer" :pickup-note="$pickupNote" :distance="$distanceKm" :route-url="$partner->osmUrl()" class="mt-6" />

            <p class="fr-text mt-5 flex items-center gap-3 rounded-2xl bg-fr-surface-2 px-4 py-3 text-fr-ink-2">
                <flux:icon name="banknotes" variant="outline" class="size-5 shrink-0" />
                {{ __('Оплата при получении в заведении') }}
            </p>

            <x-buyer.reserve-panel class="mt-6" :reason="$panelProps['reason']" :max-quantity="$panelProps['maxQuantity']" :totals="$panelProps['totals']" :cancel-note="$panelProps['cancelNote']" />
        </aside>
    </div>

    {{-- Телефон: закреплённая панель брони (нижнего меню на этой странице нет). --}}
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-fr-line bg-fr-surface px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:hidden">
        <x-buyer.reserve-panel :reason="$panelProps['reason']" :max-quantity="$panelProps['maxQuantity']" :totals="$panelProps['totals']" :cancel-note="$panelProps['cancelNote']" />
    </div>
</div>
