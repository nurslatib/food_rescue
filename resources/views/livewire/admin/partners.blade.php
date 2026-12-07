<div class="mx-auto max-w-4xl">
    <flux:heading size="xl" level="1">{{ __('Заведения') }}</flux:heading>

    <flux:radio.group wire:model.live="status" variant="segmented" class="mt-6">
        @foreach (\App\Enums\PartnerStatus::cases() as $case)
            <flux:radio :value="$case->value" :label="$case->label().' · '.($this->counts[$case->value] ?? 0)" />
        @endforeach
    </flux:radio.group>

    <flux:error name="partner" class="mt-4" />

    <div class="mt-6 space-y-4">
        @forelse ($this->partners as $partner)
            <flux:card wire:key="partner-{{ $partner->id }}" class="space-y-3" data-test="partner-{{ $partner->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <flux:heading size="lg">{{ $partner->name }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ $partner->type->label() }} · {{ $partner->district->label() }} · {{ $partner->address }}
                        </flux:text>
                    </div>
                    <flux:badge :color="$partner->status->color()" size="sm">{{ $partner->status->label() }}</flux:badge>
                </div>

                @if ($partner->description)
                    <flux:text>{{ $partner->description }}</flux:text>
                @endif

                <dl class="grid gap-1 text-sm sm:grid-cols-2">
                    <div><dt class="inline text-zinc-500">{{ __('Телефон заведения') }}:</dt> <dd class="inline">{{ \App\Support\Phone::format($partner->phone) }}</dd></div>
                    <div><dt class="inline text-zinc-500">{{ __('Заявка подана') }}:</dt> <dd class="inline">{{ $partner->created_at->translatedFormat('j F Y, H:i') }}</dd></div>
                    @if ($partner->rejected_at)
                        <div><dt class="inline text-zinc-500">{{ __('Отклонено') }}:</dt> <dd class="inline">{{ $partner->rejected_at->translatedFormat('j F Y, H:i') }}</dd></div>
                    @endif
                    @if ($partner->approved_at)
                        <div><dt class="inline text-zinc-500">{{ __('Одобрено') }}:</dt> <dd class="inline">{{ $partner->approved_at->translatedFormat('j F Y, H:i') }}</dd></div>
                    @endif
                    @if ($partner->suspended_at)
                        <div><dt class="inline text-zinc-500">{{ __('Последняя приостановка') }}:</dt> <dd class="inline">{{ $partner->suspended_at->translatedFormat('j F Y, H:i') }}</dd></div>
                    @endif
                </dl>

                <div class="space-y-1 text-sm">
                    <flux:text class="font-medium">{{ __('Сотрудники') }}</flux:text>
                    @foreach ($partner->staff as $staff)
                        <div data-test="staff">
                            {{ $staff->name }} · {{ \App\Support\Phone::format($staff->phone) }} · {{ $staff->email ?? __('email не указан') }}
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2">
                    @switch($partner->status)
                        @case(\App\Enums\PartnerStatus::Pending)
                            <flux:button size="sm" variant="primary" wire:click="approve({{ $partner->id }})">{{ __('Одобрить') }}</flux:button>
                            <flux:button size="sm" variant="danger" wire:click="reject({{ $partner->id }})" wire:confirm="{{ __('Отклонить заявку «:name»?', ['name' => $partner->name]) }}">{{ __('Отклонить') }}</flux:button>
                            @break

                        @case(\App\Enums\PartnerStatus::Rejected)
                            <flux:button size="sm" wire:click="approve({{ $partner->id }})" wire:confirm="{{ __('Одобрить ранее отклонённую заявку «:name»?', ['name' => $partner->name]) }}">{{ __('Одобрить') }}</flux:button>
                            @break

                        @case(\App\Enums\PartnerStatus::Active)
                            <flux:button size="sm" variant="danger" wire:click="suspend({{ $partner->id }})" wire:confirm="{{ __('Приостановить «:name»? Его предложения пропадут из ленты, уже сделанные брони останутся в силе.', ['name' => $partner->name]) }}">{{ __('Приостановить') }}</flux:button>
                            @break

                        @case(\App\Enums\PartnerStatus::Suspended)
                            <flux:button size="sm" wire:click="resume({{ $partner->id }})">{{ __('Возобновить') }}</flux:button>
                            @break
                    @endswitch
                </div>
            </flux:card>
        @empty
            <flux:callout icon="building-storefront">
                <flux:callout.text>{{ __('Заведений в этом статусе нет.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</div>
