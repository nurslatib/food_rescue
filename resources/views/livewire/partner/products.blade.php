<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Мои товары') }}</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('partner.products.create')" wire:navigate data-test="add-product">
            {{ __('Добавить товар') }}
        </flux:button>
    </div>
    <flux:subheading class="mt-1">
        {{ __('Из товаров каталога публикуются предложения-товары. Изменения товара не меняют уже опубликованные предложения.') }}
    </flux:subheading>

    @session('status')
        <flux:callout class="mt-6" icon="check-circle" color="green" data-test="status-message">
            <flux:callout.text>{{ $value }}</flux:callout.text>
        </flux:callout>
    @endsession

    <flux:radio.group wire:model.live="tab" variant="segmented" class="mt-6 w-fit">
        <flux:radio value="active" :label="__('Активные')" />
        <flux:radio value="archived" :label="__('Архив')" />
    </flux:radio.group>

    <div class="mt-4 space-y-3">
        @forelse ($this->products as $product)
            <flux:card wire:key="product-{{ $product->id }}" class="flex items-center gap-4" data-test="product-{{ $product->id }}">
                {{-- Без фото — иконка типа; у SVG прозрачный фон, его цвет берём из PartnerType. --}}
                <img
                    src="{{ $product->thumbUrl() ?? auth()->user()->partner->type->defaultImageUrl() }}"
                    alt="{{ $product->thumb_path ? $product->name : '' }}"
                    loading="lazy"
                    class="size-16 shrink-0 rounded-lg object-cover"
                    style="background-color: {{ auth()->user()->partner->type->defaultImageColors()['bg'] }}"
                >
                <div class="min-w-0 flex-1">
                    <flux:heading class="truncate">{{ $product->name }}</flux:heading>
                    <flux:text class="text-sm">
                        @if ($product->default_original_price !== null)
                            {{ __('Обычная цена: :price', ['price' => \App\Support\Money::format($product->default_original_price)]) }}
                        @else
                            {{ __('Обычная цена не указана') }}
                        @endif
                    </flux:text>
                </div>
                <div class="flex shrink-0 flex-wrap justify-end gap-2">
                    @if ($product->isArchived())
                        <flux:button size="sm" icon="arrow-uturn-left" wire:click="restore({{ $product->id }})" data-test="restore-{{ $product->id }}">
                            {{ __('Вернуть') }}
                        </flux:button>
                    @else
                        <flux:button size="sm" icon="pencil" :href="route('partner.products.edit', $product)" wire:navigate data-test="edit-{{ $product->id }}">
                            {{ __('Изменить') }}
                        </flux:button>
                        <flux:button size="sm" variant="ghost" icon="archive-box" wire:click="archive({{ $product->id }})" data-test="archive-{{ $product->id }}">
                            {{ __('В архив') }}
                        </flux:button>
                    @endif
                </div>
            </flux:card>
        @empty
            <flux:callout icon="cube">
                <flux:callout.text>{{ $tab === 'archived' ? __('В архиве пусто.') : __('Товаров пока нет. Добавьте то, что часто остаётся к вечеру.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</div>
