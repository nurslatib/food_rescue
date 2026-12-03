<?php

namespace App\Livewire\Partner;

use App\Actions\Offers\PublishOffer;
use App\Enums\OfferKind;
use App\Models\Offer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публикация офера с телефона. Главная метрика — уложиться в минуту,
 * поэтому почти всё заполнено заранее, а окно выдачи выбирается кнопкой.
 */
#[Title('Новое предложение')]
class CreateOffer extends Component
{
    public string $kind = 'surprise_box';

    public string $title = '';

    public string $description = '';

    // Цены вводятся в сомах как текст («150» или «150,50»), в тыйыны их переводит Money::parse.
    public string $original_price = '';

    public string $price = '';

    public int $quantity_total = 3;

    // Окно выдачи: день и время «ЧЧ:ММ». Отдельные поля проще набрать
    // на телефоне, чем выбирать дату и время в одном календаре.
    public string $pickup_day = 'today';

    public string $pickup_from = '';

    public string $pickup_to = '';

    // Только для товара: дата «годен до» в формате ГГГГ-ММ-ДД.
    public string $best_before = '';

    public function mount(): void
    {
        $this->authorize('create', Offer::class);

        $this->title = __('Сюрприз-бокс');

        // По умолчанию: с ближайшего часа через час, на 2 часа.
        $this->setWindowFrom(now()->addHour()->startOfHour(), 2);
    }

    /**
     * При смене типа меняем название по умолчанию, но не трогаем введённое партнёром.
     */
    public function updatedKind(): void
    {
        if ($this->kind === OfferKind::Item->value && $this->title === __('Сюрприз-бокс')) {
            $this->title = '';
            $this->best_before = today()->toDateString();
        }

        if ($this->kind === OfferKind::SurpriseBox->value && $this->title === '') {
            $this->title = __('Сюрприз-бокс');
        }
    }

    /**
     * Кнопки быстрого выбора окна. «soon» — с ближайшего часа на 2 часа,
     * остальные — фиксированное время сегодня.
     */
    public function useWindow(string $preset): void
    {
        if ($preset === 'soon') {
            $this->setWindowFrom(now()->addHour()->startOfHour(), 2);

            return;
        }

        [$from, $to] = explode('-', $preset);

        $this->pickup_day = 'today';
        $this->pickup_from = $from;
        $this->pickup_to = $to;
    }

    /**
     * Готовые окна на сегодня, которые ещё не закончились.
     *
     * @return array<int, string>
     */
    public function windowPresets(): array
    {
        return collect(['18:00-20:00', '20:00-22:00'])
            ->filter(fn (string $preset) => today()->setTimeFromTimeString(explode('-', $preset)[1])->isFuture())
            ->values()
            ->all();
    }

    /**
     * Вчерашние оферы заведения для кнопки «Повторить вчерашний».
     *
     * @return Collection<int, Offer>
     */
    #[Computed]
    public function yesterdayOffers(): Collection
    {
        return Auth::user()->partner->offers()
            ->whereBetween('pickup_start', [today()->subDay(), today()->subDay()->endOfDay()])
            ->orderBy('pickup_start')
            ->get();
    }

    /**
     * Заполняет форму вчерашним офером, сдвигая окно выдачи на сегодня.
     */
    public function repeat(int $offerId): void
    {
        $offer = $this->yesterdayOffers()->firstWhere('id', $offerId);

        abort_if($offer === null, 404);

        $this->kind = $offer->kind->value;
        $this->title = $offer->title;
        $this->description = (string) $offer->description;
        $this->original_price = Money::toInput($offer->original_price);
        $this->price = Money::toInput($offer->price);
        $this->quantity_total = $offer->quantity_total;
        $this->pickup_day = 'today';
        $this->pickup_from = $offer->pickup_start->format('H:i');
        $this->pickup_to = $offer->pickup_end->format('H:i');

        // Срок годности не копируем: вчерашний товар мог уже испортиться,
        // партнёр должен посмотреть на упаковку и ввести дату сам.
        $this->best_before = '';

        $this->resetValidation();
    }

    /**
     * Скидка для подсказки под ценой. null, пока цены не введены.
     */
    public function discountPercent(): ?int
    {
        $original = Money::parse($this->original_price);
        $price = Money::parse($this->price);

        if (! $original || $price === null || $price > $original) {
            return null;
        }

        return intdiv(($original - $price) * 100, $original);
    }

    public function publish(PublishOffer $publishOffer): void
    {
        $this->authorize('create', Offer::class);

        $this->validate([
            'kind' => ['required', Rule::enum(OfferKind::class)],
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'original_price' => ['required', $this->moneyRule()],
            'price' => ['required', $this->moneyRule()],
            'quantity_total' => ['required', 'integer', 'min:1', 'max:'.config('foodrescue.offer.max_quantity')],
            'pickup_day' => ['required', Rule::in(['today', 'tomorrow'])],
            'pickup_from' => ['required', 'date_format:H:i'],
            'pickup_to' => ['required', 'date_format:H:i'],
            'best_before' => ['nullable', 'required_if:kind,item', 'date_format:Y-m-d'],
        ]);

        $day = $this->pickup_day === 'tomorrow' ? today()->addDay() : today();
        $kind = OfferKind::from($this->kind);

        // Бизнес-правила (скидка, окно, срок годности) проверяет PublishOffer.
        $publishOffer->handle(Auth::user()->partner, [
            'kind' => $kind,
            'title' => $this->title,
            'description' => $this->description !== '' ? $this->description : null,
            'original_price' => Money::parse($this->original_price),
            'price' => Money::parse($this->price),
            'quantity_total' => $this->quantity_total,
            'pickup_start' => $day->setTimeFromTimeString($this->pickup_from),
            'pickup_end' => $day->setTimeFromTimeString($this->pickup_to),
            'best_before' => $kind === OfferKind::Item ? CarbonImmutable::parse($this->best_before) : null,
        ]);

        session()->flash('status', __('Предложение опубликовано.'));

        $this->redirectRoute('partner.today', navigate: true);
    }

    /**
     * @return array<string, string>
     */
    public function kinds(): array
    {
        return collect(OfferKind::cases())->mapWithKeys(fn (OfferKind $k) => [$k->value => $k->label()])->all();
    }

    /**
     * Сумма должна разбираться Money::parse и быть больше нуля.
     */
    private function moneyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! Money::parse((string) $value)) {
                $fail(__('Введите сумму в сомах, например 150 или 150,50.'));
            }
        };
    }

    /**
     * Окно на $hours часов с момента $start. Если оно переходит через полночь,
     * обрезаем до 23:59: в форме конец окна — в тот же день, что и начало.
     */
    private function setWindowFrom(CarbonImmutable $start, int $hours): void
    {
        $end = $start->addHours($hours)->min($start->endOfDay());

        $this->pickup_day = $start->isToday() ? 'today' : 'tomorrow';
        $this->pickup_from = $start->format('H:i');
        $this->pickup_to = $end->format('H:i');
    }
}
