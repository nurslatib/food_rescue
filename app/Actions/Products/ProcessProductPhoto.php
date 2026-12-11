<?php

namespace App\Actions\Products;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\ImageException;
use Intervention\Image\ImageManager;

/**
 * Обработка фото товара: поворот по EXIF, уменьшение, WebP, миниатюра.
 *
 * Почему пересохраняем, а не храним как есть:
 * - фото с телефона весит 3–8 МБ, а ленте нужна картинка в десятки килобайт;
 * - в EXIF телефона бывают координаты (GPS) места съёмки — часто это дом
 *   сотрудника. Пересохранение через GD метаданные не переносит, а strip
 *   убирает их и при другом драйвере;
 * - телефон часто сохраняет снимок «боком» и пишет поворот в EXIF. Без EXIF
 *   картинка легла бы боком, поэтому сначала поворачиваем (autoOrientation).
 *
 * Имя файла — случайное: имя от пользователя может содержать что угодно,
 * а угадать путь к чужому фото по имени не должно быть возможно.
 */
class ProcessProductPhoto
{
    /**
     * @return array{image_path: string, thumb_path: string}
     *
     * @throws ValidationException
     */
    public function handle(int $partnerId, UploadedFile $file): array
    {
        $this->ensureNotTooLarge($file);

        $manager = ImageManager::usingDriver(Driver::class, autoOrientation: true, strip: true);

        try {
            $image = $manager->decodePath($file->getRealPath());
        } catch (ImageException) {
            throw ValidationException::withMessages([
                'photo' => __('Не удалось прочитать изображение. Загрузите фото в формате JPG, PNG или WebP.'),
            ]);
        }

        $quality = config('foodrescue.media.webp_quality');
        $folder = "products/{$partnerId}";

        // scaleDown сохраняет пропорции и не растягивает маленькие фото.
        $max = config('foodrescue.media.image_max_side');
        $image->scaleDown(width: $max, height: $max);
        $imagePath = $this->store($folder, (string) $image->encode(new WebpEncoder(quality: $quality)));

        // Миниатюру делаем из уже уменьшенного фото: быстрее, качество то же.
        $thumbMax = config('foodrescue.media.thumb_max_side');
        $image->scaleDown(width: $thumbMax, height: $thumbMax);
        $thumbPath = $this->store($folder, (string) $image->encode(new WebpEncoder(quality: $quality)));

        return ['image_path' => $imagePath, 'thumb_path' => $thumbPath];
    }

    /**
     * Мегапиксели проверяем по заголовку файла, до распаковки: распакованная
     * картинка 20000×20000 заняла бы в памяти больше гигабайта.
     *
     * @throws ValidationException
     */
    private function ensureNotTooLarge(UploadedFile $file): void
    {
        $size = @getimagesize($file->getRealPath());
        $maxMegapixels = config('foodrescue.media.upload_max_megapixels');

        if ($size !== false && $maxMegapixels * 1_000_000 < $size[0] * $size[1]) {
            throw ValidationException::withMessages([
                'photo' => __('Слишком большое разрешение фото: не больше :mp Мп.', ['mp' => $maxMegapixels]),
            ]);
        }
    }

    private function store(string $folder, string $contents): string
    {
        $path = $folder.'/'.Str::random(40).'.webp';

        Storage::disk(config('foodrescue.media.disk'))->put($path, $contents);

        return $path;
    }
}
