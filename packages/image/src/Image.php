<?php

declare(strict_types=1);

namespace Exora\Image;

use Exora\Storage\LocalDisk;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Shrink and re-encode an uploaded picture.
 *
 *   Image::from($request->file('avatar'))->fit(512, 512)->store('avatars');
 *
 * Re-encoding drops everything hidden in the file, such as the GPS position a
 * phone records, after turning the picture the way the camera held it.
 *
 * Needs ext-gd. Without it store() keeps the file as it is, so check
 * available() and set the upload limit to match.
 */
class Image
{
    /** Types read and written, by the number getimagesize() reports. */
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    private ?int $maxWidth = null;

    private ?int $maxHeight = null;

    private bool $crop = false;

    private int $quality = 85;

    private ?string $format = null;

    private bool $keepOriginal = false;

    private int $maxPixels = 50_000_000;

    private function __construct(
        private readonly string $contents,
        private readonly int $width,
        private readonly int $height,
        private readonly string $type,
    ) {
    }

    public static function available(): bool
    {
        return extension_loaded('gd');
    }

    /**
     * @param UploadedFileInterface|string $source an upload or a file path
     *
     * @throws ImageException when it is not a JPG, PNG, GIF, or WebP image
     */
    public static function from(UploadedFileInterface|string $source): self
    {
        if ($source instanceof UploadedFileInterface) {
            if ($source->getError() !== UPLOAD_ERR_OK) {
                throw new ImageException("The upload failed (error {$source->getError()}).");
            }

            $contents = (string) $source->getStream();
        } else {
            $contents = is_file($source) ? (string) file_get_contents($source) : '';
        }

        // Reads only the header, so even a huge picture costs nothing here.
        $info = $contents === '' ? false : @getimagesizefromstring($contents);

        if ($info === false || !isset(self::TYPES[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
            throw new ImageException('This file is not a JPG, PNG, GIF, or WebP image.');
        }

        return new self($contents, $info[0], $info[1], self::TYPES[$info[2]]);
    }

    /**
     * Shrink to fit inside the box, keeping the proportions. Never enlarges.
     */
    public function fit(int $width, int $height): self
    {
        return $this->box($width, $height, false);
    }

    /**
     * Fill the box exactly, trimming what sticks out around the centre. A
     * smaller picture is trimmed to the same proportions, not enlarged.
     */
    public function cover(int $width, int $height): self
    {
        return $this->box($width, $height, true);
    }

    /**
     * 1 to 100, for JPG and WebP. 85 looks the same as the original on screen.
     */
    public function quality(int $quality): self
    {
        $this->quality = max(1, min(100, $quality));

        return $this;
    }

    /**
     * Save as "jpg", "png", or "webp" instead of the original type. A GIF is
     * saved as PNG unless told otherwise, and loses its animation.
     */
    public function format(string $format): self
    {
        $format = strtolower($format) === 'jpeg' ? 'jpg' : strtolower($format);

        if (!in_array($format, ['jpg', 'png', 'webp'], true)) {
            throw new \InvalidArgumentException("Unsupported image format [{$format}].");
        }

        $this->format = $format;

        return $this;
    }

    /**
     * Also store the untouched file, in an "original" folder next to the
     * result, for documents that must stay readable in every detail. It keeps
     * its hidden data, so never serve it publicly.
     */
    public function keepOriginal(): self
    {
        $this->keepOriginal = true;

        return $this;
    }

    /**
     * Refuse pictures with more pixels than this (default 50 million).
     */
    public function maxPixels(int $pixels): self
    {
        $this->maxPixels = max(1, $pixels);

        return $this;
    }

    /**
     * The processed picture.
     */
    public function contents(): string
    {
        return $this->process()[0];
    }

    /**
     * Process and save under a random name.
     *
     * @return string the path on the disk (the private "local" disk by default)
     */
    public function store(string $directory, ?LocalDisk $disk = null): string
    {
        $disk ??= storage('local');
        [$contents, $extension] = self::available() ? $this->process() : [$this->contents, $this->type];
        $directory = trim($directory, '/');
        $prefix = $directory === '' ? '' : $directory . '/';
        $name = bin2hex(random_bytes(20));

        $disk->put($prefix . $name . '.' . $extension, $contents);

        if ($this->keepOriginal) {
            $disk->put($prefix . 'original/' . $name . '.' . $this->type, $this->contents);
        }

        return $prefix . $name . '.' . $extension;
    }

    private function box(int $width, int $height, bool $crop): self
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('The size must be at least 1 pixel.');
        }

        [$this->maxWidth, $this->maxHeight, $this->crop] = [$width, $height, $crop];

        return $this;
    }

    /**
     * @return array{string, string} the bytes and their extension
     */
    private function process(): array
    {
        if (!self::available()) {
            throw new ImageException('Processing images needs the gd extension.');
        }

        $orientation = $this->type === 'jpg' ? $this->orientation() : 1;
        $this->ensureItFitsInMemory($orientation);

        $image = @imagecreatefromstring($this->contents);

        if ($image === false) {
            throw new ImageException('This image is damaged or animated and cannot be processed.');
        }

        $image = $this->upright($image, $orientation);
        $format = $this->format ?? ($this->type === 'gif' ? 'png' : $this->type);

        if ($format === 'webp' && !function_exists('imagewebp')) {
            $format = 'jpg';
        }

        return [$this->encode($this->resize($image, $format), $format), $format];
    }

    private function resize(\GdImage $image, string $format): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        [$left, $top, $takeWidth, $takeHeight] = [0, 0, $width, $height];
        [$newWidth, $newHeight] = [$width, $height];

        if ($this->maxWidth !== null && $this->maxHeight !== null) {
            if ($this->crop) {
                $ratio = $this->maxWidth / $this->maxHeight;
                $takeWidth = max(1, min($width, (int) round($height * $ratio)));
                $takeHeight = max(1, min($height, (int) round($width / $ratio)));
                $left = intdiv($width - $takeWidth, 2);
                $top = intdiv($height - $takeHeight, 2);
                [$newWidth, $newHeight] = [min($takeWidth, $this->maxWidth), min($takeHeight, $this->maxHeight)];
            } else {
                $scale = min(1, $this->maxWidth / $width, $this->maxHeight / $height);
                [$newWidth, $newHeight] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
            }
        }

        $result = imagecreatetruecolor(max(1, $newWidth), max(1, $newHeight));

        if ($result === false) {
            throw new ImageException('Not enough memory for this image.');
        }

        imagealphablending($result, false);
        imagesavealpha($result, true);
        // JPG has no transparency: put see-through parts on white, not black.
        $background = imagecolorallocatealpha($result, 255, 255, 255, $format === 'jpg' ? 0 : 127);
        imagefill($result, 0, 0, (int) $background);
        imagealphablending($result, $format === 'jpg');
        imagecopyresampled($result, $image, 0, 0, $left, $top, imagesx($result), imagesy($result), $takeWidth, $takeHeight);

        return $result;
    }

    private function encode(\GdImage $image, string $format): string
    {
        ob_start();

        $written = match ($format) {
            'png' => imagepng($image, null, 9),
            'webp' => imagewebp($image, null, $this->quality),
            default => imagejpeg($image, null, $this->quality),
        };
        $contents = (string) ob_get_clean();

        if (!$written || $contents === '') {
            throw new ImageException('The image could not be saved.');
        }

        return $contents;
    }

    /**
     * A decoded picture takes about 5 bytes a pixel, twice that while turning
     * it. Refusing is better than a fatal "out of memory" page.
     */
    private function ensureItFitsInMemory(int $orientation): void
    {
        $pixels = $this->width * $this->height;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $needed = $pixels * ($orientation === 1 ? 6 : 11);

        if ($pixels > $this->maxPixels || ($limit > 0 && memory_get_usage() + $needed > $limit)) {
            throw new ImageException("This image is too large to process ({$this->width} x {$this->height} pixels).");
        }
    }

    private function upright(\GdImage $image, int $orientation): \GdImage
    {
        // imagerotate() turns counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $turned = imagerotate($image, $angle, 0);
            $image = $turned === false ? $image : $turned;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    /**
     * The EXIF orientation of a JPEG (1 to 8), read directly so that ext-exif
     * is not required.
     */
    private function orientation(): int
    {
        $data = $this->contents;
        $offset = 2;
        $length = strlen($data);

        while ($offset + 4 <= $length && $data[$offset] === "\xFF") {
            $marker = ord($data[$offset + 1]);
            $size = (ord($data[$offset + 2]) << 8) | ord($data[$offset + 3]);

            if ($marker === 0xDA || $size < 2) {
                break;
            }

            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                return $this->orientationFromTiff(substr($data, $offset + 10, $size - 8));
            }

            $offset += 2 + $size;
        }

        return 1;
    }

    private function orientationFromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $little = str_starts_with($tiff, 'II');
        $short = static fn (int $at): int => $at + 2 <= strlen($tiff)
            ? (ord($tiff[$at + ($little ? 1 : 0)]) << 8) | ord($tiff[$at + ($little ? 0 : 1)])
            : 0;
        $directory = $little ? $short(4) | ($short(6) << 16) : ($short(4) << 16) | $short(6);

        for ($i = 0, $count = $short($directory); $i < $count; $i++) {
            $entry = $directory + 2 + $i * 12;

            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
