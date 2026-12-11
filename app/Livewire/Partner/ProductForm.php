<?php

namespace App\Livewire\Partner;

use App\Actions\Products\SaveProduct;
use App\Models\Product;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Создание и правка товара каталога. Опубликованные оферы правка не меняет:
 * у них свой снимок названия, описания и фото.
 */
class ProductForm extends Component
{
    use WithFileUploads;

    // id правимого товара; null — новый. #[Locked]: клиент не может подставить чужой id.
    #[Locked]
    public ?int $productId = null;

    public string $name = '';

    public string $description = '';

    // Обычная цена в сомах как текст («150» или «150,50»); можно оставить пустой.
    public string $default_original_price = '';

    // Фото необязательно. Livewire сначала кладёт файл во временную папку,
    // а в products/ попадает уже обработанная копия (ProcessProductPhoto).
    public ?TemporaryUploadedFile $photo = null;

    // Текущая миниатюра товара — показываем при правке.
    #[Locked]
    public ?string $currentThumbUrl = null;

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            $this->authorize('update', $product);

            $this->productId = $product->id;
            $this->name = $product->name;
            $this->description = (string) $product->description;
            $this->default_original_price = $product->default_original_price !== null
                ? Money::toInput($product->default_original_price)
                : '';
            $this->currentThumbUrl = $product->thumbUrl();

            return;
        }

        $this->authorize('create', Product::class);
    }

    public function save(SaveProduct $saveProduct): void
    {
        $product = $this->productId !== null ? Product::findOrFail($this->productId) : null;

        $product !== null
            ? $this->authorize('update', $product)
            : $this->authorize('create', Product::class);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'default_original_price' => ['nullable', $this->moneyRule()],
            // mimes проверяет содержимое файла, а не только расширение:
            // текст, переименованный в .jpg, не пройдёт.
            'photo' => [
                'nullable',
                'file',
                'mimes:'.implode(',', config('foodrescue.media.upload_mimes')),
                'max:'.config('foodrescue.media.upload_max_kb'),
            ],
        ]);

        $saveProduct->handle(Auth::user()->partner, [
            'name' => $this->name,
            'description' => $this->description !== '' ? $this->description : null,
            'default_original_price' => $this->default_original_price !== '' ? Money::parse($this->default_original_price) : null,
        ], $product, $this->photo);

        session()->flash('status', __('Товар сохранён.'));

        $this->redirectRoute('partner.products', navigate: true);
    }

    private function moneyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! Money::parse((string) $value)) {
                $fail(__('Введите сумму в сомах, например 150 или 150,50.'));
            }
        };
    }

    public function render(): View
    {
        return view('livewire.partner.product-form')
            ->title($this->productId !== null ? __('Товар') : __('Новый товар'));
    }
}
