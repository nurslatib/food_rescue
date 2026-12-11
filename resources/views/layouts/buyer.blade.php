{{-- Layout покупателя: лента, предложение, «Мои брони», «Как это работает».
     Тёмная тема и видео-фон. Слои без отрицательного z-index: видео z-0, контент z-10,
     шапка z-20, нижнее меню и закреплённые панели z-30.
     $immersive: на телефоне без шапки и нижнего меню (страница предложения). --}}
@php($immersive ??= false)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['fonts' => 'manrope'])
    </head>
    <body class="min-h-screen bg-fr-bg font-manrope text-fr-ink antialiased">
        <x-buyer.video-background />

        <x-buyer.nav :immersive="$immersive" />

        <main @class([
            'relative z-10 mx-auto w-full max-w-[1200px] px-5 lg:px-6',
            'pt-6 pb-24 md:pt-10 md:pb-16' => ! $immersive,
            'pb-44 md:pt-10 md:pb-16' => $immersive,
        ])>
            {{ $slot }}
        </main>

        @persist('toast')
            <flux:toast.group class="z-40">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
