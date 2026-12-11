{{-- «Мои брони». Телефон — одна колонка; lg — билет слева (480px), история справа.
     Заголовки секций лежат на видео — только ink и ink-2; всё остальное на сплошных карточках. --}}
<div>
    @php($savings = $this->savings)

    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <h1 class="fr-h1 text-fr-ink">{{ __('Мои брони') }}</h1>

        @if ($savings['boxes'] >= 1)
            <div class="flex items-center gap-4 rounded-[20px] bg-fr-brand-soft p-4 lg:pe-6" data-test="savings">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-fr-brand text-fr-on-brand" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14Z" /><path d="M5 19 13 11" />
                    </svg>
                </span>
                <div>
                    <p class="fr-card-title text-fr-ink">{{ __('Вы спасли :boxes', ['boxes' => trans_choice(':count бокс|:count бокса|:count боксов', $savings['boxes'])]) }}</p>
                    <p class="fr-caption text-fr-brand-soft-ink">{{ __('и сэкономили :sum', ['sum' => \App\Support\Money::format($savings['saved'])]) }}</p>
                </div>
            </div>
        @endif
    </div>

    @session('status')
        <p class="fr-text mt-6 rounded-[20px] bg-fr-brand-soft px-5 py-4 text-fr-brand-soft-ink" role="status" data-test="status-message">{{ $value }}</p>
    @endsession

    @error('reservation')
        <p class="fr-text mt-6 rounded-[20px] bg-fr-urgent-bg px-5 py-4 text-fr-urgent-ink" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-[480px_minmax(0,1fr)] lg:gap-12">
        <section aria-labelledby="active-heading">
            <h2 id="active-heading" class="fr-h2 text-fr-ink-2">{{ __('Активная') }}</h2>

            <div class="mt-3 space-y-4">
                @forelse ($this->active as $reservation)
                    @php($partner = $reservation->offer->partner)
                    <article wire:key="active-{{ $reservation->id }}" class="rounded-3xl border border-fr-line bg-fr-surface p-5 lg:p-7" data-test="active-reservation">
                        <p class="fr-caption text-fr-muted">{{ $partner->name }} · {{ $partner->type->label() }}</p>
                        <h3 class="fr-card-title lg:fr-h2 mt-1 text-fr-ink">{{ $reservation->offer->title }} × {{ $reservation->quantity }}</h3>

                        {{-- Код: моноширинный, 3+3. aria-label — весь код подряд для читалки экрана. --}}
                        <div class="mt-5 rounded-2xl border-[1.5px] border-dashed border-fr-code-line bg-fr-code-bg px-4 py-5 text-center">
                            <p class="fr-caption text-fr-brand-soft-ink">{{ __('Код выдачи') }}</p>
                            <p class="fr-code mt-1 font-mono tracking-[0.15em] text-fr-ink" aria-label="{{ $reservation->pickup_code }}" data-test="pickup-code">
                                {{ substr($reservation->pickup_code, 0, 3) }}&nbsp;{{ substr($reservation->pickup_code, 3) }}
                            </p>
                            <p class="fr-caption mt-1 text-fr-ink-2">{{ __('Покажите код сотруднику при получении') }}</p>
                        </div>

                        <dl class="fr-text mt-5 space-y-2">
                            <div class="flex justify-between gap-4">
                                <dt class="text-fr-muted">{{ __('Забрать') }}</dt>
                                <dd class="text-end font-bold text-fr-ink">{{ $reservation->offer->pickupWindowLabel() }}</dd>
                            </div>
                            <div class="hidden justify-between gap-4 lg:flex">
                                <dt class="text-fr-muted">{{ __('Адрес') }}</dt>
                                <dd class="text-end font-bold text-fr-ink">{{ $partner->address }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-fr-muted">{{ __('К оплате на месте') }}</dt>
                                <dd class="text-end font-extrabold text-fr-price">{{ \App\Support\Money::format($reservation->total_price) }}</dd>
                            </div>
                        </dl>

                        <div class="mt-5 grid grid-cols-2 gap-3">
                            {{-- 2GIS открывает только приложение — на телефоне; на компьютере — точка на openstreetmap.org. --}}
                            <a href="{{ $partner->twoGisRouteUrl() }}" class="fr-focus fr-text flex h-12 items-center justify-center gap-2 rounded-[14px] bg-fr-brand font-extrabold text-fr-on-brand hover:bg-fr-brand-hover md:hidden">
                                <flux:icon name="paper-airplane" variant="micro" /> {{ __('Маршрут') }}
                            </a>
                            <a href="{{ $partner->osmUrl() }}" target="_blank" rel="noopener" class="fr-focus fr-text hidden h-12 items-center justify-center gap-2 rounded-[14px] bg-fr-brand font-extrabold text-fr-on-brand hover:bg-fr-brand-hover md:flex">
                                <flux:icon name="paper-airplane" variant="micro" /> {{ __('Маршрут') }}
                            </a>

                            @can('cancel', $reservation)
                                <button
                                    type="button"
                                    wire:click="cancel({{ $reservation->id }})"
                                    wire:confirm="{{ __('Отменить бронь?') }}"
                                    class="fr-focus fr-text flex h-12 items-center justify-center rounded-[14px] border border-fr-urgent-line font-extrabold text-fr-urgent-ink hover:bg-fr-urgent-bg"
                                    data-test="cancel-reservation-{{ $reservation->id }}"
                                >{{ __('Отменить бронь') }}</button>
                            @endcan
                        </div>

                        {{-- Срок — из Reservation::cancellableUntil(), та же проверка, что в policy. --}}
                        <p class="fr-caption mt-3 text-center text-fr-muted">
                            @can('cancel', $reservation)
                                {{ __('Отменить можно до :time', ['time' => $reservation->cancellableUntil()?->format('H:i')]) }}
                            @else
                                {{ __('Окно выдачи уже началось, отменить нельзя.') }}
                            @endcan
                        </p>
                    </article>
                @empty
                    <div class="rounded-3xl border border-fr-line bg-fr-surface p-6 text-center">
                        <p class="fr-card-title text-fr-ink">{{ __('Активных броней нет.') }}</p>
                        <a href="{{ route('home') }}" wire:navigate class="fr-focus fr-text mt-4 inline-flex h-11 items-center rounded-xl bg-fr-brand px-5 font-extrabold text-fr-on-brand hover:bg-fr-brand-hover">{{ __('Посмотреть предложения') }}</a>
                    </div>
                @endforelse
            </div>
        </section>

        @if ($this->past->isNotEmpty())
            <section aria-labelledby="history-heading">
                <h2 id="history-heading" class="fr-h2 text-fr-ink-2">{{ __('История') }}</h2>

                <div class="mt-3 rounded-3xl border border-fr-line bg-fr-surface">
                    {{-- Телефон: список. --}}
                    <ul class="divide-y divide-fr-line md:hidden">
                        @foreach ($this->past as $reservation)
                            <li wire:key="past-m-{{ $reservation->id }}" class="flex items-start justify-between gap-3 p-4">
                                <div class="min-w-0">
                                    <p class="fr-text font-bold text-fr-ink">{{ $reservation->offer->partner->name }} · {{ $reservation->offer->title }} × {{ $reservation->quantity }}</p>
                                    <p class="fr-caption mt-1 text-fr-muted">
                                        {{ $reservation->reserved_at->translatedFormat('j M') }} ·
                                        <span @class(['text-fr-ink' => $reservation->status === \App\Enums\ReservationStatus::PickedUp])>{{ \App\Support\Money::format($reservation->total_price) }}</span>
                                    </p>
                                    <div class="fr-caption mt-1 text-fr-muted"><x-buyer.history-notes :reservation="$reservation" /></div>
                                </div>
                                <x-buyer.status-badge :reservation="$reservation" class="shrink-0" />
                            </li>
                        @endforeach
                    </ul>

                    {{-- md и шире: таблица. --}}
                    <table class="hidden w-full md:table">
                        <thead>
                            <tr class="fr-caption border-b border-fr-line text-start text-fr-muted">
                                <th scope="col" class="px-5 py-4 text-start font-semibold lg:px-6">{{ __('Заведение и товар') }}</th>
                                <th scope="col" class="px-3 py-4 text-start font-semibold">{{ __('Дата') }}</th>
                                <th scope="col" class="px-3 py-4 text-end font-semibold">{{ __('Сумма') }}</th>
                                <th scope="col" class="px-5 py-4 text-start font-semibold lg:px-6">{{ __('Статус') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-fr-line">
                            @foreach ($this->past as $reservation)
                                <tr wire:key="past-t-{{ $reservation->id }}" class="align-top">
                                    <td class="px-5 py-4 lg:px-6">
                                        <p class="fr-text font-bold text-fr-ink">{{ $reservation->offer->partner->name }}</p>
                                        <div class="fr-caption mt-1 text-fr-muted">
                                            {{ $reservation->offer->title }} × {{ $reservation->quantity }}
                                            <div><x-buyer.history-notes :reservation="$reservation" /></div>
                                        </div>
                                    </td>
                                    <td class="fr-text px-3 py-4 whitespace-nowrap text-fr-ink-2">{{ $reservation->reserved_at->translatedFormat('j M') }}</td>
                                    <td @class([
                                        'fr-text px-3 py-4 text-end font-bold whitespace-nowrap',
                                        'text-fr-ink' => $reservation->status === \App\Enums\ReservationStatus::PickedUp,
                                        'text-fr-muted' => $reservation->status !== \App\Enums\ReservationStatus::PickedUp,
                                    ])>{{ \App\Support\Money::format($reservation->total_price) }}</td>
                                    <td class="px-5 py-4 lg:px-6"><x-buyer.status-badge :reservation="$reservation" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-buyer.pagination :paginator="$this->past" />
            </section>
        @endif
    </div>

    {{-- Отзыв: оценку видят покупатели (средней), комментарий — только заведение и без вашего имени. --}}
    <flux:modal name="review" class="w-full max-w-md">
        <form wire:submit="submitReview" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Отзыв о заведении') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Комментарий увидит только заведение, без вашего имени.') }}</flux:text>
            </div>

            <flux:error name="rating" />

            <flux:radio.group wire:model="rating" :label="__('Оценка')" variant="segmented">
                @foreach (range(1, 5) as $value)
                    <flux:radio :value="$value" :label="$value.' ★'" />
                @endforeach
            </flux:radio.group>

            <flux:textarea wire:model="comment" :label="__('Комментарий')" rows="3" maxlength="1000" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Не сейчас') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="submit-review">{{ __('Отправить') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
