<div class="mx-auto max-w-4xl">
    <flux:heading size="xl" level="1">{{ __('Пользователи') }}</flux:heading>
    <flux:subheading class="mt-1">
        {{ __('Автоматической блокировки нет: no-show зависит от того, ввело ли заведение код. Прежде чем блокировать, посмотрите споры и историю.') }}
    </flux:subheading>

    <div class="mt-6 flex flex-wrap items-end gap-4">
        <flux:input wire:model.live.debounce.400ms="phone" :label="__('Телефон')" placeholder="555 000 001" icon="magnifying-glass" class="max-w-xs" />
        <flux:checkbox wire:model.live="frequentNoShows" :label="__(':count и больше no-show за :days дней', ['count' => config('foodrescue.no_show.threshold'), 'days' => config('foodrescue.no_show.window_days')])" />
    </div>

    <flux:error name="user" class="mt-4" />

    <div class="mt-6 space-y-3">
        @forelse ($this->users as $user)
            <flux:card wire:key="user-{{ $user->id }}" class="flex flex-wrap items-center justify-between gap-3" data-test="user-{{ $user->id }}">
                <div class="space-y-1 text-sm">
                    <div class="font-medium">{{ $user->name }} · {{ \App\Support\Phone::format($user->phone) }}</div>
                    <flux:text>
                        {{ $user->role->label() }}
                        @if ($user->email) · {{ $user->email }} @endif
                        · {{ __('no-show за :days дней: :count', ['days' => config('foodrescue.no_show.window_days'), 'count' => $user->no_shows_count]) }}
                    </flux:text>
                    @if ($user->isBlocked())
                        <flux:badge color="red" size="sm" data-test="blocked">{{ __('Заблокирован до :date', ['date' => $user->blocked_until->translatedFormat('j F, H:i')]) }}</flux:badge>
                    @endif
                </div>

                @unless ($user->hasRole(\App\Enums\UserRole::Admin))
                    <div class="flex flex-wrap gap-2">
                        @if ($user->isBlocked())
                            <flux:button size="sm" wire:click="unblock({{ $user->id }})">{{ __('Разблокировать') }}</flux:button>
                        @else
                            <flux:button size="sm" variant="danger" wire:click="block({{ $user->id }})" wire:confirm="{{ __('Запретить :name бронировать на :days дней?', ['name' => $user->name, 'days' => config('foodrescue.no_show.block_days')]) }}">{{ __('Заблокировать') }}</flux:button>
                        @endif
                        <flux:button size="sm" wire:click="resetPassword({{ $user->id }})" wire:confirm="{{ __('Сбросить пароль :name? Все его сеансы будут завершены.', ['name' => $user->name]) }}">{{ __('Сбросить пароль') }}</flux:button>
                    </div>
                @endunless
            </flux:card>
        @empty
            <flux:callout icon="users">
                <flux:callout.text>{{ __('Никого не нашли.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>

    <flux:modal name="temporary-password" class="w-full max-w-sm" :dismissible="false" :closable="false">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Временный пароль') }}</flux:heading>
            <div class="rounded-lg bg-zinc-100 p-3 text-center font-mono text-2xl tracking-wider dark:bg-zinc-700" data-test="temporary-password">{{ $temporaryPassword }}</div>
            <flux:text>{{ __('Пароль показывается один раз. Передайте его пользователю и попросите сменить в настройках после входа.') }}</flux:text>
            <flux:button variant="primary" class="w-full" wire:click="closePassword">{{ __('Я передал пароль') }}</flux:button>
        </div>
    </flux:modal>
</div>
