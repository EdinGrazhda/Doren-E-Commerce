<?php

namespace App\Actions\Images;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Small WebP copies of product photos. Originals are never changed.
 */
class ImageThumbnail
{
    /** Product and category cards in the storefront. */
    public const int CardWidth = 640;

    /** Small previews in admin tables. */
    public const int RowWidth = 160;

    public const array Directories = ['products', 'product-variants'];

    private const int WebpQuality = 80;

    /**
     * Get the thumbnail address, or the original when there is no thumbnail.
     */
    public function url(?string $imageUrl, int $width): ?string
    {
        $path = $this->storedPath($imageUrl);

        if ($path === null) {
            return $imageUrl;
        }

        $thumbnailPath = $this->thumbnailPath($path, $width);

        return Storage::disk('public')->exists($thumbnailPath)
            ? Storage::disk('public')->url($thumbnailPath)
            : $imageUrl;
    }

    /**
     * Create the missing thumbnails of a stored image.
     *
     * @return bool Whether any thumbnail was created.
     */
    public function generate(string $path): bool
    {
        $disk = Storage::disk('public');
        $missingWidths = array_filter(
            [self::CardWidth, self::RowWidth],
            fn (int $width): bool => ! $disk->exists($this->thumbnailPath($path, $width)),
        );

        if ($missingWidths === []) {
            return false;
        }

        $sourceImage = @imagecreatefromstring((string) $disk->get($path));

        if (! $sourceImage instanceof GdImage) {
            throw new ImageUploadFailed('image_decode_failed', "The image {$path} could not be decoded.");
        }

        foreach ($missingWidths as $width) {
            if (! $disk->put($this->thumbnailPath($path, $width), $this->encode($sourceImage, $width))) {
                throw new ImageUploadFailed('image_storage_failed', "The thumbnail of {$path} could not be stored.");
            }
        }

        return true;
    }

    private function encode(GdImage $sourceImage, int $maxWidth): string
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);
        $width = max(1, min($maxWidth, $sourceWidth));
        $height = max(1, (int) round($sourceHeight * $width / $sourceWidth));
        $thumbnail = imagecreatetruecolor($width, $height);

        if (! $thumbnail instanceof GdImage) {
            throw new ImageUploadFailed('image_resize_failed', 'Memory allocation failed while creating a thumbnail.');
        }

        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        imagecopyresampled($thumbnail, $sourceImage, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        ob_start();
        $encoded = imagewebp($thumbnail, null, self::WebpQuality);
        $contents = ob_get_clean();

        if (! $encoded || ! is_string($contents) || $contents === '') {
            throw new ImageUploadFailed('image_encode_failed', 'The thumbnail could not be encoded as WebP.');
        }

        return $contents;
    }

    private function thumbnailPath(string $path, int $width): string
    {
        return "thumbnails/{$width}/".pathinfo($path, PATHINFO_DIRNAME).'/'.pathinfo($path, PATHINFO_FILENAME).'.webp';
    }

    private function storedPath(?string $imageUrl): ?string
    {
        if ($imageUrl === null) {
            return null;
        }

        $path = collect([Storage::disk('public')->url(''), '/storage/'])
            ->map(fn (string $prefix): string => Str::finish($prefix, '/'))
            ->filter(fn (string $prefix): bool => str_starts_with($imageUrl, $prefix))
            ->map(fn (string $prefix): string => Str::after($imageUrl, $prefix))
            ->first();

        $directories = implode('|', self::Directories);

        return $path !== null && preg_match("#^(?:{$directories})/[\w-]+\.(?:webp|png|jpe?g)$#iD", $path) === 1
            ? $path
            : null;
    }
}
