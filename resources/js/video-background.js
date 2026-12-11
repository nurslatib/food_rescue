/**
 * Видео-фон покупателя (resources/views/components/buyer/video-background.blade.php).
 * Файл выбираем только по ориентации экрана, а не по ширине или User-Agent:
 * планшет и телефон, повёрнутые горизонтально, получают горизонтальный ролик.
 * src ставим из JS, поэтому браузер скачивает ровно один файл.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('videoBackground', (sources) => ({
        init() {
            const video = this.$refs.video;
            const portrait = window.matchMedia('(orientation: portrait)');
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const saveData = navigator.connection?.saveData === true;

            const apply = () => {
                const source = portrait.matches ? sources.portrait : sources.landscape;
                video.poster = source.poster;

                // Движение выключено или экономия трафика: остаётся только постер.
                if (reduceMotion || saveData) {
                    return;
                }

                if (video.getAttribute('src') !== source.src) {
                    video.src = source.src;
                    // Автоплей запрещён браузером — остаётся постер, это не ошибка.
                    video.play().catch(() => {});
                }
            };

            apply();
            // Поворот экрана — другой файл.
            portrait.addEventListener('change', apply);
        },
    }));
});
