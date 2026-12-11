{{--
    Видео-фон страниц покупателя и входа. Фон зависит от раздела, а не от роли:
    его подключают layout'ы public и auth, кабинет и админка (layout app) — без него.

    - Постер выбирается через <picture> по ориентации экрана: браузер скачивает один файл.
    - Видео без src в разметке: файл ставит скрипт по matchMedia('(orientation: portrait)'),
      поэтому грузится только один ролик. При повороте экрана источник меняется.
    - prefers-reduced-motion или режим экономии трафика (navigator.connection.saveData) —
      видео не грузится вовсе, остаётся постер.
    - Фон под контентом (-z-10) и не ловит клики (pointer-events-none); сверху тёмный
      слой 55 %, а контент лежит на полупрозрачных панелях — так текст читается
      даже на самых светлых кадрах (расчёт контраста — в README).
    - @persist: при переходах wire:navigate ролик не перезапускается.
--}}
@persist('buyer-background')
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden bg-zinc-950" data-test="buyer-background">
        <picture>
            <source media="(orientation: portrait)" srcset="{{ asset('media/buyer-bg-portrait.jpg') }}">
            <img src="{{ asset('media/buyer-bg-landscape.jpg') }}" alt="" class="absolute inset-0 size-full object-cover">
        </picture>

        <video
            class="absolute inset-0 size-full object-cover"
            autoplay
            muted
            loop
            playsinline
            disablepictureinpicture
            preload="none"
            data-portrait="{{ asset('media/buyer-bg-portrait.mp4') }}"
            data-landscape="{{ asset('media/buyer-bg-landscape.mp4') }}"
            x-data
            x-init="
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                const saveData = navigator.connection?.saveData === true;
                if (reduceMotion || saveData) return;

                const portrait = window.matchMedia('(orientation: portrait)');
                const pick = () => {
                    const src = portrait.matches ? $el.dataset.portrait : $el.dataset.landscape;
                    if ($el.getAttribute('src') === src) return;
                    $el.src = src;
                    $el.play().catch(() => {});
                };
                pick();
                portrait.addEventListener('change', pick);
            "
        ></video>

        <div class="absolute inset-0 bg-black/55"></div>
    </div>
@endpersist
