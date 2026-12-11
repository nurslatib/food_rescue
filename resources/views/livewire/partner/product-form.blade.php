<div class="mx-auto max-w-xl">
    <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('partner.products')" wire:navigate>{{ __('Мои товары') }}</flux:button>

    <flux:heading size="xl" level="1" class="mt-2">{{ $productId !== null ? __('Товар') : __('Новый товар') }}</flux:heading>

    <form wire:submit="save" class="mt-6 space-y-6">
        <flux:input wire:model="name" :label="__('Название')" :placeholder="__('Например: торт «Медовик», 1 кг')" required />

        <flux:textarea wire:model="description" :label="__('Описание')" rows="3" />

        <flux:input
            wire:model="default_original_price"
            :label="__('Обычная цена, сом')"
            :description="__('Подставится в форму предложения, там её можно поменять.')"
            inputmode="decimal"
        />

        <div class="space-y-3">
            @if ($currentThumbUrl)
                <img src="{{ $currentThumbUrl }}" alt="{{ $name }}" class="size-24 rounded-lg object-cover" data-test="current-photo">
            @endif

            <flux:input
                type="file"
                wire:model="photo"
                accept="image/jpeg,image/png,image/webp"
                :label="$currentThumbUrl ? __('Заменить фото') : __('Фото (необязательно)')"
                :description="__('JPG, PNG или WebP до :mb МБ. Уменьшим и уберём данные о месте съёмки. Уже опубликованные предложения сохранят старое фото.', ['mb' => intdiv(config('foodrescue.media.upload_max_kb'), 1024)])"
            />

            <div wire:loading wire:target="photo">
                <flux:text class="text-sm">{{ __('Загружаем фото…') }}</flux:text>
            </div>
        </div>

        <flux:button variant="primary" type="submit" class="w-full" wire:loading.attr="disabled" wire:target="photo,save" data-test="save-product">
            {{ __('Сохранить') }}
        </flux:button>
    </form>
</div>
