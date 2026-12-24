<?php

declare(strict_types=1);

namespace Exora\Tests\Image;

use Exora\Http\Message\UploadedFile;
use Exora\Image\Image;
use Exora\Image\ImageException;
use Exora\Storage\LocalDisk;
use PHPUnit\Framework\TestCase;

class ImageTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        if (!Image::available()) {
            $this->markTestSkipped('ext-gd is not enabled.');
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
    }

    public function test_fit_keeps_proportions_and_never_enlarges(): void
    {
        $path = $this->picture(400, 200, 'png');

        $this->assertSame([100, 50], $this->dimensions(Image::from($path)->fit(100, 100)->contents()));
        $this->assertSame([400, 200], $this->dimensions(Image::from($path)->fit(1000, 1000)->contents()));
    }

    public function test_cover_fills_the_box_from_the_centre(): void
    {
        $path = $this->picture(400, 200, 'jpg');

        $this->assertSame([100, 100], $this->dimensions(Image::from($path)->cover(100, 100)->contents()));
        $this->assertSame([200, 200], $this->dimensions(Image::from($path)->cover(512, 512)->contents()));
    }

    public function test_a_camera_turned_photo_is_set_upright_and_its_hidden_data_dropped(): void
    {
        // Red on the left; "orientation 6" means: turn a quarter clockwise.
        $plain = (string) file_get_contents($this->picture(40, 20, 'jpg'));
        $tiff = "MM\0*\0\0\0\x08" . "\0\x01" . "\x01\x12\0\x03\0\0\0\x01\0\x06\0\0" . "\0\0\0\0" . 'SECRET-GPS';
        $segment = "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
        $path = $this->temporary(substr($plain, 0, 2) . $segment . substr($plain, 2));

        $result = Image::from($path)->contents();

        $this->assertSame([20, 40], $this->dimensions($result));
        $this->assertStringNotContainsString('SECRET-GPS', $result);
        $image = imagecreatefromstring($result);
        $this->assertNotFalse($image);
        $this->assertGreaterThan(200, (imagecolorat($image, 10, 5) >> 16) & 0xFF, 'the red half is now on top');
        $this->assertLessThan(60, (imagecolorat($image, 10, 35) >> 16) & 0xFF);
    }

    public function test_transparency_survives_in_png_and_turns_white_in_jpg(): void
    {
        $image = imagecreatetruecolor(10, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $path = $this->temporary((string) ob_get_clean());

        $png = imagecreatefromstring(Image::from($path)->fit(5, 5)->contents());
        $jpg = imagecreatefromstring(Image::from($path)->format('jpg')->contents());

        $this->assertNotFalse($png);
        $this->assertNotFalse($jpg);
        $this->assertSame(127, imagecolorat($png, 2, 2) >> 24);
        $this->assertSame(0xFFFFFF, imagecolorat($jpg, 2, 2));
    }

    public function test_store_uses_a_random_name_and_can_keep_the_original(): void
    {
        $root = sys_get_temp_dir() . '/exora-image-' . uniqid();
        $disk = new LocalDisk($root);
        $path = $this->picture(100, 100, 'png');
        $upload = new UploadedFile($path, '../../evil.php', 'text/x-php', (int) filesize($path));

        $stored = Image::from($upload)->fit(50, 50)->format('webp')->keepOriginal()->store('photos', $disk);

        $this->assertMatchesRegularExpression('#^photos/[0-9a-f]{40}\.webp$#', $stored);
        $original = 'photos/original/' . basename($stored, '.webp') . '.png';
        $this->assertSame(file_get_contents($path), $disk->get($original));
        $disk->delete($stored);
        $disk->delete($original);
        rmdir($root . '/photos/original');
        rmdir($root . '/photos');
        rmdir($root);
    }

    public function test_other_files_are_refused(): void
    {
        $this->expectException(ImageException::class);
        Image::from($this->temporary('<?php echo 1;'));
    }

    public function test_a_huge_picture_is_refused_before_it_is_decoded(): void
    {
        // Only a PNG header claiming 30000 x 30000 pixels.
        $header = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 30000, 30000) . "\x08\x02\0\0\0" . pack('N', 0);

        $this->expectException(ImageException::class);
        $this->expectExceptionMessage('too large');
        Image::from($this->temporary($header))->contents();
    }

    /**
     * A picture with its left half red.
     */
    private function picture(int $width, int $height, string $format): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        $format === 'jpg' ? imagejpeg($image, null, 95) : imagepng($image);

        return $this->temporary((string) ob_get_clean());
    }

    private function temporary(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $contents);

        return $this->files[] = $path;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(string $contents): array
    {
        $info = getimagesizefromstring($contents);
        $this->assertNotFalse($info);

        return [$info[0], $info[1]];
    }
}
