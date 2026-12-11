{{-- Видео-фон покупателя. Файл выбирает resources/js/video-background.js по ориентации экрана:
     грузится ровно один ролик. При «уменьшить движение» или экономии трафика — только постер.
     Постер тоже ставит JS — по той же ориентации; до этого виден фон body.
     @persist: при переходах wire:navigate видео не перезапускается. --}}
@persist('buyer-video')
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 z-0 overflow-hidden" data-test="buyer-video"
         x-data="videoBackground(@js([
             'portrait' => ['src' => asset('videos/buyer-bg-portrait.mp4'), 'poster' => asset('videos/buyer-bg-portrait.jpg')],
             'landscape' => ['src' => asset('videos/buyer-bg-landscape.mp4'), 'poster' => asset('videos/buyer-bg-landscape.jpg')],
         ]))">
        <video x-ref="video" class="h-full w-full object-cover"
               muted loop playsinline autoplay preload="metadata" disablepictureinpicture></video>
        <div class="absolute inset-0 bg-gradient-to-b from-fr-bg/70 via-fr-bg/80 to-fr-bg/90"></div>
    </div>
@endpersist
