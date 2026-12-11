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

        <flux:button variant="primary" type="submit" class="w-full" data-test="save-product">
            {{ __('Сохранить') }}
        </flux:button>
    </form>
</div>
