<?php

namespace App\Livewire\Partner;

use App\Actions\Products\ArchiveProduct;
use App\Actions\Products\RestoreProduct;
use App\Models\Product;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «Мои товары» — каталог заведения. Из товаров публикуются оферы-товары.
 * Удаления нет: товар уходит в архив и может вернуться.
 */
#[Title('Мои товары')]
class Products extends Component
{
    // Вкладка «Архив» — в адресе, чтобы после возврата со страницы правки открылась та же.
    #[Url]
    public string $tab = 'active';

    public function mount(): void
    {
        $this->authorize('viewAny', Product::class);
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return Auth::user()->partner->products()
            ->when($this->tab === 'archived', fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->orderBy('name')
            ->get();
    }

    public function archive(int $productId, ArchiveProduct $archiveProduct): void
    {
        $product = Product::findOrFail($productId);
        $this->authorize('archive', $product);

        $archiveProduct->handle($product);

        Flux::toast(text: __('Товар перенесён в архив. Опубликованные предложения остаются как были.'));
    }

    public function restore(int $productId, RestoreProduct $restoreProduct): void
    {
        $product = Product::findOrFail($productId);
        $this->authorize('restore', $product);

        $restoreProduct->handle($product);

        Flux::toast(variant: 'success', text: __('Товар возвращён из архива.'));
    }
}
