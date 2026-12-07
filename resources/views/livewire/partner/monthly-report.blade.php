@php($t = $this->totals)
<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Отчёт за месяц') }}</flux:heading>
            <flux:subheading class="mt-1">{{ $this->partner->name }}</flux:subheading>
        </div>
        <flux:input type="month" wire:model.live="month" :label="__('Месяц')" />
    </div>

    <div class="mt-6 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-zinc-500">
                <tr>
                    <th class="py-2 pe-4"></th>
                    <th class="py-2 pe-4 text-right">{{ __('Выдач') }}</th>
                    <th class="py-2 pe-4 text-right">{{ __('Сумма выдач') }}</th>
                    <th class="py-2 text-right">{{ __('Комиссия') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                {{-- Выдачи по коду — всё, кроме подтверждённых по спору. Сумму выдач по спорам
                     commission_monthly отдельно не считает, поэтому в строках её нет, только в итоге. --}}
                <tr data-test="by-code">
                    <td class="py-2 pe-4">{{ __('Выдано по коду') }}</td>
                    <td class="py-2 pe-4 text-right">{{ $t['pickups'] - $t['pickups_via_dispute'] }}</td>
                    <td class="py-2 pe-4 text-right">—</td>
                    <td class="py-2 text-right">{{ \App\Support\Money::format($t['commission'] - $t['commission_via_dispute']) }}</td>
                </tr>
                <tr data-test="via-dispute">
                    <td class="py-2 pe-4">
                        {{ __('Подтверждено администратором по спору') }}
                        <span class="block text-xs text-zinc-500">{{ __('Покупатель сообщил, что забрал заказ, а код не был введён. Учитывается в месяце разбора спора.') }}</span>
                    </td>
                    <td class="py-2 pe-4 text-right">{{ $t['pickups_via_dispute'] }}</td>
                    <td class="py-2 pe-4 text-right">—</td>
                    <td class="py-2 text-right">{{ \App\Support\Money::format($t['commission_via_dispute']) }}</td>
                </tr>
            </tbody>
            <tfoot class="font-semibold">
                <tr data-test="total">
                    <td class="py-2 pe-4">{{ __('Итого') }}</td>
                    <td class="py-2 pe-4 text-right">{{ $t['pickups'] }}</td>
                    <td class="py-2 pe-4 text-right">{{ \App\Support\Money::format($t['gmv']) }}</td>
                    <td class="py-2 text-right">{{ \App\Support\Money::format($t['commission']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <flux:text class="mt-4">
        {{ __('Комиссия :rate % от суммы выданных заказов. Деньги покупатели платят вам напрямую; комиссию платформе вы оплачиваете по этому отчёту.', ['rate' => \App\Support\Percent::fromBasisPoints($this->partner->commission_rate_bp)]) }}
    </flux:text>
</div>
