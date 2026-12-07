@php($t = $this->totals)
<div class="mx-auto max-w-5xl">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <flux:heading size="xl" level="1">{{ __('Метрики') }}</flux:heading>
        <div class="flex flex-wrap items-end gap-2">
            <flux:input type="date" wire:model.live="from" :label="__('С')" />
            <flux:input type="date" wire:model.live="to" :label="__('По')" />
        </div>
    </div>

    <flux:text class="mt-2">
        {{ __('Брони и выдачи относятся к дню окна выдачи офера. Активные заведения и повторные покупатели — на конец периода.') }}
    </flux:text>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            ['published', __('Опубликовано'), __(':offers предложений, :units шт.', ['offers' => $t['offers_published'], 'units' => $t['units_published']])],
            ['reserved', __('Забронировано'), __(':count броней, :units шт.', ['count' => $t['reservations'], 'units' => $t['units_reserved']])],
            ['picked-up', __('Выдано'), __(':count броней, :units шт.', ['count' => $t['picked_up'], 'units' => $t['units_picked_up']])],
            ['no-show', __('Не получено'), $t['no_show']],
            ['sell-through', __('Sell-through'), \App\Support\Percent::of($t['units_reserved'], $t['units_published'])],
            ['pickup-rate', __('Pickup rate'), \App\Support\Percent::of($t['picked_up'], $t['reservations'])],
            ['gmv', __('GMV'), \App\Support\Money::format($t['gmv'])],
            ['commission', __('Комиссия (по дню офера)'), \App\Support\Money::format($t['commission'])],
            ['active-partners', __('Активные заведения'), $this->activePartners],
            ['repeat-buyers', __('Повторные покупатели'), $this->repeatBuyers],
        ] as [$key, $label, $value])
            <flux:card class="space-y-1" data-test="metric-{{ $key }}">
                <flux:text class="text-xs">{{ $label }}</flux:text>
                <div class="text-lg font-semibold">{{ $value }}</div>
            </flux:card>
        @endforeach
    </div>

    <flux:callout class="mt-4" icon="information-circle" data-test="commission-note">
        <flux:callout.text>
            {{ __('Комиссия здесь — по дню окна выдачи офера, для аналитики. Для расчётов с заведениями используйте отчёт «Комиссия»: там учётный месяц, и выдачи по спорам относятся к месяцу разбора, поэтому суммы могут не совпадать.') }}
            <flux:link :href="route('admin.commission')" wire:navigate>{{ __('Открыть отчёт «Комиссия»') }}</flux:link>
        </flux:callout.text>
    </flux:callout>

    <flux:text class="mt-2 text-xs">
        {{ __('Sell-through — забронировано штук из опубликованных; отменённые покупателем не в счёт, отменённые заведением — в счёте. Pickup rate — выданные брони из забронированных. Активное заведение публиковало предложения не меньше :days разных дней за :period дней; повторный покупатель — не меньше :pickups выдач за :buyer_period дней.', [
            'days' => config('foodrescue.metrics.active_partner_days'),
            'period' => config('foodrescue.metrics.active_partner_period_days'),
            'pickups' => config('foodrescue.metrics.repeat_buyer_pickups'),
            'buyer_period' => config('foodrescue.metrics.repeat_buyer_period_days'),
        ]) }}
    </flux:text>

    <flux:heading size="lg" class="mt-10">{{ __('Надёжность заведений') }}</flux:heading>
    <flux:text class="mt-1">
        {{ __('Доли от броней заведения за период. Отмены после начала окна — отдельно: заведение могло получить деньги и отменить бронь вместо ввода кода. «Не выдано» — исход спора, в отменах заведением не учитывается.') }}
    </flux:text>

    @if ($this->reliability->isEmpty())
        <flux:callout class="mt-4" icon="chart-bar">
            <flux:callout.text>{{ __('За этот период данных нет.') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-zinc-500">
                    <tr>
                        <th class="py-2 pe-4">{{ __('Заведение') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Броней') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Выдано') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Не получено') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Споры') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Отменило заведение') }}</th>
                        <th class="py-2 pe-4 text-right">{{ __('Из них после начала окна') }}</th>
                        <th class="py-2 text-right">{{ __('Не выдано') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->reliability as $row)
                        @php($total = (int) $row->reservations)
                        <tr wire:key="reliability-{{ $row->partner_id }}" data-test="reliability-{{ $row->partner_id }}">
                            <td class="py-2 pe-4">{{ $row->name }}</td>
                            <td class="py-2 pe-4 text-right">{{ $total }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Percent::of((int) $row->picked_up, $total) }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Percent::of((int) $row->no_show, $total) }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Percent::of((int) $row->disputes_opened, $total) }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Percent::of((int) $row->cancelled_by_partner, $total) }}</td>
                            <td class="py-2 pe-4 text-right">{{ \App\Support\Percent::of((int) $row->cancelled_by_partner_after_start, $total) }}</td>
                            <td class="py-2 text-right">{{ \App\Support\Percent::of((int) $row->not_given, $total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
