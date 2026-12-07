<div class="mx-auto max-w-5xl">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Комиссия') }}</flux:heading>
            <flux:subheading class="mt-1">{{ __('Выдачи, подтверждённые по спору, учитываются в месяце разбора.') }}</flux:subheading>
        </div>

        <div class="flex items-end gap-2">
            <flux:input type="month" wire:model.live="month" :label="__('Месяц')" />
            <flux:button icon="arrow-down-tray" :href="route('admin.commission.csv', ['month' => $this->monthStart->format('Y-m')])">CSV</flux:button>
        </div>
    </div>

    @if ($this->rows->isEmpty())
        <flux:callout class="mt-6" icon="document-text">
            <flux:callout.text>{{ __('За этот месяц выдач нет.') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-zinc-500">
                    <tr>
                        <th class="py-2 pe-4">{{ __('Заведение') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Выдач') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Сумма выдач') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Комиссия') }}</th>
                        <th class="py-2 text-right">{{ __('Из них по спорам') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->rows as $row)
                        <tr wire:key="row-{{ $row->partner_id }}" data-test="commission-row">
                            <td class="py-2 pe-4">{{ $row->partner_name }}</td>
                            <td class="py-2 pe-4 text-right">{{ $row->pickups }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Money::format((int) $row->gmv) }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Money::format((int) $row->commission) }}</td>
                            <td class="py-2 text-right">
                                @if ($row->pickups_via_dispute > 0)
                                    {{ $row->pickups_via_dispute }} · {{ \App\Support\Money::format((int) $row->gmv_via_dispute) }} · {{ \App\Support\Money::format((int) $row->commission_via_dispute) }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="font-semibold">
                    <tr>
                        <td class="py-2 pe-4">{{ __('Итого') }}</td>
                        <td class="py-2 pe-4 text-right">{{ $this->rows->sum('pickups') }}</td>
                        <td class="py-2 pe-4 text-right">{{ \App\Support\Money::format((int) $this->rows->sum('gmv')) }}</td>
                        <td class="py-2 pe-4 text-right" data-test="commission-total">{{ \App\Support\Money::format((int) $this->rows->sum('commission')) }}</td>
                        <td class="py-2 text-right">{{ \App\Support\Money::format((int) $this->rows->sum('commission_via_dispute')) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>
