<?php

namespace App\Livewire\Partner;

use App\Actions\Offers\PublishOffer;
use App\Enums\OfferKind;
use App\Models\Offer;
use App\Models\Product;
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

    // Товар каталога — только для офера-товара. Название и описание офера-товара
    // берутся из товара и в форме не редактируются: их меняют в «Мои товары».
    public ?int $product_id = null;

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
        if ($this->kind === OfferKind::Item->value) {
            $this->title = '';
            $this->description = '';
            $this->best_before = today()->toDateString();
        }

        if ($this->kind === OfferKind::SurpriseBox->value) {
            $this->product_id = null;
            $this->title = __('Сюрприз-бокс');
            $this->description = '';
        }
    }

    /**
     * Выбрали товар — подставляем его название, описание и обычную цену.
     * Обычную цену можно поменять: цены меняются, а в каталоге может быть пусто.
     */
    public function updatedProductId(): void
    {
        $product = $this->productOptions()->firstWhere('id', $this->product_id);

        if ($product === null) {
            $this->product_id = null;
            $this->title = '';
            $this->description = '';

            return;
        }

        $this->fillFromProduct($product);

        if ($product->default_original_price !== null) {
            $this->original_price = Money::toInput($product->default_original_price);
        }
    }

    /**
     * Неархивные товары своего заведения для выбора в форме.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function productOptions(): Collection
    {
        return Auth::user()->partner->products()->notArchived()->orderBy('name')->get();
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
            ->with('product')
            ->whereBetween('pickup_start', [today()->subDay(), today()->subDay()->endOfDay()])
            ->orderBy('pickup_start')
            ->get();
    }

    /**
     * Почему вчерашний офер нельзя повторить, или null, если можно.
     * Офер-товар публикуется только из неархивного товара каталога.
     */
    public function repeatBlockedReason(Offer $offer): ?string
    {
        if ($offer->kind !== OfferKind::Item) {
            return null;
        }

        if ($offer->product === null) {
            return __('Товар без каталога — добавьте его в «Мои товары».');
        }

        if ($offer->product->isArchived()) {
            return __('Товар в архиве.');
        }

        return null;
    }

    /**
     * Заполняет форму вчерашним офером, сдвигая окно выдачи на сегодня.
     * Офер-товар заполняется из текущего состояния товара: новая публикация —
     * новый снимок (название, описание, фото). Цены и количество — вчерашние.
     */
    public function repeat(int $offerId): void
    {
        $offer = $this->yesterdayOffers()->firstWhere('id', $offerId);

        abort_if($offer === null, 404);

        if ($reason = $this->repeatBlockedReason($offer)) {
            $this->addError('product_id', $reason);

            return;
        }

        $this->kind = $offer->kind->value;

        if ($offer->product !== null) {
            $this->fillFromProduct($offer->product);
        } else {
            $this->product_id = null;
            $this->title = $offer->title;
            $this->description = (string) $offer->description;
        }

        // Обычная цена — из товара, если она там задана: её могли поменять
        // со вчера. Цену со скидкой берём из вчерашнего офера; если скидка
        // теперь меньше минимальной, PublishOffer покажет обычную ошибку.
        $this->original_price = Money::toInput($offer->product->default_original_price ?? $offer->original_price);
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
            'product_id' => ['nullable', 'required_if:kind,item', 'integer'],
            'title' => ['required_if:kind,surprise_box', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'original_price' => ['required', $this->moneyRule()],
            'price' => ['required', $this->moneyRule()],
            'quantity_total' => ['required', 'integer', 'min:1', 'max:'.config('foodrescue.offer.max_quantity')],
            'pickup_day' => ['required', Rule::in(['today', 'tomorrow'])],
            'pickup_from' => ['required', 'date_format:H:i'],
            'pickup_to' => ['required', 'date_format:H:i'],
            'best_before' => ['nullable', 'required_if:kind,item', 'date_format:Y-m-d'],
        ], [
            // Одно понятное сообщение вместо общего «поле обязательно, когда вид — item».
            'product_id.required_if' => __('Выберите товар из каталога.'),
            'product_id.integer' => __('Выберите товар из каталога.'),
        ]);

        $day = $this->pickup_day === 'tomorrow' ? today()->addDay() : today();
        $kind = OfferKind::from($this->kind);

        // Чужой или несуществующий товар — 404/403 здесь, архив и прочие
        // бизнес-правила (скидка, окно, срок годности) проверяет PublishOffer.
        $product = null;

        if ($kind === OfferKind::Item) {
            $product = Product::findOrFail($this->product_id);
            $this->authorize('update', $product);
        }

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
        ], $product);

        session()->flash('status', __('Предложение опубликовано.'));

        $this->redirectRoute('partner.today', navigate: true);
    }

    private function fillFromProduct(Product $product): void
    {
        $this->product_id = $product->id;
        $this->title = $product->name;
        $this->description = (string) $product->description;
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
