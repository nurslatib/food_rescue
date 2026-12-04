<x-layouts::auth :title="__('Регистрация')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Регистрация')" :description="__('Заполните данные, чтобы создать аккаунт')" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="name"
                :label="__('Имя')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Как к вам обращаться')"
            />

            <flux:input
                name="phone"
                :label="__('Телефон')"
                :value="old('phone')"
                type="tel"
                inputmode="tel"
                required
                autocomplete="tel"
                placeholder="0555 12-34-56"
            />

            <flux:input
                name="email"
                :label="__('Email (необязательно)')"
                :description="__('Без email забытый пароль восстановить не получится: SMS пока нет.')"
                :value="old('email')"
                type="email"
                autocomplete="email"
                placeholder="email@example.com"
            />

            <flux:input
                name="password"
                :label="__('Пароль')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Пароль')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <flux:input
                name="password_confirmation"
                :label="__('Повторите пароль')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Повторите пароль')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ __('Создать аккаунт') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Уже есть аккаунт?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Войти') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
