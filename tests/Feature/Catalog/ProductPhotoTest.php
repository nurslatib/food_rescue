<?php

use App\Actions\Products\ProcessProductPhoto;
use App\Livewire\Partner\ProductForm;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->staff = User::factory()->partner()->create();
    $this->actingAs($this->staff);
});

/**
 * JPEG «как с телефона»: пиксели лежат боком (300×200, слева красное, справа синее),
 * а в EXIF записано Orientation = 6 — «поверни на 90° по часовой» — и GPS-координаты.
 * UploadedFile::fake()->image() EXIF не пишет, поэтому блок APP1 собираем руками
 * по спецификации EXIF (TIFF, порядок байт Intel).
 */
function phoneJpegWithExif(): UploadedFile
{
    $gd = imagecreatetruecolor(300, 200);
    imagefilledrectangle($gd, 0, 0, 149, 199, imagecolorallocate($gd, 255, 0, 0));
    imagefilledrectangle($gd, 150, 0, 299, 199, imagecolorallocate($gd, 0, 0, 255));
    ob_start();
    imagejpeg($gd, null, 90);
    $jpeg = ob_get_clean();

    $entry = fn (int $tag, int $type, int $count, string $value) => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    $rational = fn (int $num, int $den) => pack('VV', $num, $den);

    // IFD0 (смещение 8): Orientation и ссылка на GPS IFD.
    $gpsOffset = 8 + 2 + 2 * 12 + 4;
    $ifd0 = pack('v', 2)
        .$entry(0x0112, 3, 1, pack('v', 6))
        .$entry(0x8825, 4, 1, pack('V', $gpsOffset))
        .pack('V', 0);

    // GPS IFD: широта 42°52' N (Бишкек). Три рациональных числа — после IFD.
    $latOffset = $gpsOffset + 2 + 2 * 12 + 4;
    $gps = pack('v', 2)
        .$entry(0x0001, 2, 2, "N\0")
        .$entry(0x0002, 5, 3, pack('V', $latOffset))
        .pack('V', 0)
        .$rational(42, 1).$rational(52, 1).$rational(0, 1);

    $tiff = "II\x2A\x00".pack('V', 8).$ifd0.$gps;
    $app1 = "Exif\0\0".$tiff;
    $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

    // APP1 сразу после маркера начала JPEG (FFD8).
    $path = tempnam(sys_get_temp_dir(), 'exif').'.jpg';
    file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));

    return new UploadedFile($path, 'IMG_2041 дом.jpg', 'image/jpeg', null, true);
}

/**
 * Есть ли в WebP-файле блоки метаданных (EXIF или XMP).
 */
function webpHasMetadata(string $bytes): bool
{
    return str_contains($bytes, 'EXIF') || str_contains($bytes, 'XMP ') || str_contains($bytes, 'Exif');
}

test('сам тестовый файл действительно содержит поворот и GPS', function () {
    $exif = exif_read_data(phoneJpegWithExif()->getRealPath());

    expect($exif['Orientation'])->toBe(6)
        ->and($exif['GPSLatitudeRef'])->toBe('N');
});

test('фото поворачивается по EXIF, метаданные и GPS удаляются', function () {
    $paths = app(ProcessProductPhoto::class)->handle($this->staff->partner_id, phoneJpegWithExif());

    $disk = Storage::disk('public');
    $bytes = $disk->get($paths['image_path']);
    [$width, $height] = getimagesizefromstring($bytes);

    // Было 300×200 «боком», стало 200×300.
    expect([$width, $height])->toBe([200, 300]);

    // Левая (красная) половина после поворота по часовой оказывается сверху.
    $image = imagecreatefromstring($bytes);
    $top = imagecolorsforindex($image, imagecolorat($image, 100, 20));
    $bottom = imagecolorsforindex($image, imagecolorat($image, 100, 280));
    expect($top['red'])->toBeGreaterThan(200)->and($top['blue'])->toBeLessThan(60)
        ->and($bottom['blue'])->toBeGreaterThan(200)->and($bottom['red'])->toBeLessThan(60);

    expect(webpHasMetadata($bytes))->toBeFalse()
        ->and(webpHasMetadata($disk->get($paths['thumb_path'])))->toBeFalse();
});

test('большое фото уменьшается до 1200 px, миниатюра — до 400 px, обе в WebP', function () {
    $paths = app(ProcessProductPhoto::class)->handle($this->staff->partner_id, UploadedFile::fake()->image('cake.jpg', 3000, 2000));

    $disk = Storage::disk('public');
    $image = getimagesizefromstring($disk->get($paths['image_path']));
    $thumb = getimagesizefromstring($disk->get($paths['thumb_path']));

    expect([$image[0], $image[1]])->toBe([1200, 800])
        ->and($image['mime'])->toBe('image/webp')
        ->and($thumb[0])->toBe(400)
        ->and($thumb[1])->toBeIn([266, 267])
        ->and($thumb['mime'])->toBe('image/webp');
});

test('маленькое фото не растягивается', function () {
    $paths = app(ProcessProductPhoto::class)->handle($this->staff->partner_id, UploadedFile::fake()->image('small.png', 300, 200));

    $image = getimagesizefromstring(Storage::disk('public')->get($paths['image_path']));

    expect([$image[0], $image[1]])->toBe([300, 200]);
});

test('имя файла случайное, папка — заведения; имя от пользователя не используется', function () {
    $paths = app(ProcessProductPhoto::class)->handle($this->staff->partner_id, phoneJpegWithExif());

    expect($paths['image_path'])->toMatch('#^products/'.$this->staff->partner_id.'/[A-Za-z0-9]{40}\.webp$#')
        ->and($paths['thumb_path'])->toMatch('#^products/'.$this->staff->partner_id.'/[A-Za-z0-9]{40}\.webp$#')
        ->and($paths['image_path'])->not->toBe($paths['thumb_path'])
        ->and($paths['image_path'])->not->toContain('IMG_2041');
});

test('фото загружается через форму товара', function () {
    Livewire::test(ProductForm::class)
        ->set('name', 'Торт')
        ->set('photo', UploadedFile::fake()->image('cake.jpg', 1600, 1200))
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::sole();

    expect($product->image_path)->not->toBeNull()
        ->and($product->thumb_path)->not->toBeNull();
    Storage::disk('public')->assertExists([$product->image_path, $product->thumb_path]);
});

test('не изображение не принимается', function () {
    Livewire::test(ProductForm::class)
        ->set('name', 'Торт')
        ->set('photo', UploadedFile::fake()->create('cake.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['photo' => 'mimes']);

    // Текст, переименованный в .jpg. В настоящем запросе его отсеет mimes (смотрит
    // на содержимое), а в тестах Livewire берёт тип по расширению — тогда файл
    // отклоняет второй рубеж: декодер в ProcessProductPhoto.
    Livewire::test(ProductForm::class)
        ->set('name', 'Торт')
        ->set('photo', UploadedFile::fake()->createWithContent('cake.jpg', 'это не картинка'))
        ->call('save')
        ->assertHasErrors(['photo']);

    expect(Product::count())->toBe(0);
});

test('файл больше 8 МБ не принимается', function () {
    Livewire::test(ProductForm::class)
        ->set('name', 'Торт')
        ->set('photo', UploadedFile::fake()->image('huge.jpg', 100, 100)->size(8 * 1024 + 1))
        ->call('save')
        ->assertHasErrors(['photo' => 'max']);
});

test('слишком большое разрешение отклоняется до распаковки', function () {
    config(['foodrescue.media.upload_max_megapixels' => 1]);

    expectValidationError(
        fn () => app(ProcessProductPhoto::class)->handle($this->staff->partner_id, UploadedFile::fake()->image('wide.jpg', 1500, 1000)),
        'photo',
    );
    Storage::disk('public')->assertDirectoryEmpty('products');
});

test('битый файл с расширением картинки — понятная ошибка, а не 500', function () {
    $broken = UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF".str_repeat('x', 100));

    expectValidationError(fn () => app(ProcessProductPhoto::class)->handle($this->staff->partner_id, $broken), 'photo');
});

test('при замене фото старый файл остаётся: на него ссылаются старые оферы', function () {
    $product = Product::factory()->for($this->staff->partner)->create();

    Livewire::test(ProductForm::class, ['product' => $product])
        ->set('photo', UploadedFile::fake()->image('v1.jpg', 800, 600))
        ->call('save');
    $first = $product->fresh();
    $offer = Offer::factory()->fromProduct($first)->create();

    Livewire::test(ProductForm::class, ['product' => $product])
        ->set('photo', UploadedFile::fake()->image('v2.jpg', 800, 600))
        ->call('save');

    expect($product->fresh()->image_path)->not->toBe($first->image_path)
        ->and($offer->fresh()->image_path)->toBe($first->image_path);
    Storage::disk('public')->assertExists([$first->image_path, $first->thumb_path]);
});
