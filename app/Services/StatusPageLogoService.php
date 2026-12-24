<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StatusPageLogoService
{
    public function store(UploadedFile $file): string
    {
        if ($file->getSize() > 512 * 1024) {
            throw ValidationException::withMessages(['logo' => 'The logo may not be greater than 512 KB.']);
        }

        $image = @getimagesize($file->getRealPath());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $types = ['image/png' => ['png', 'imagecreatefrompng', 'imagepng'], 'image/jpeg' => ['jpg', 'imagecreatefromjpeg', 'imagejpeg'], 'image/webp' => ['webp', 'imagecreatefromwebp', 'imagewebp']];

        if (! is_array($image) || ! isset($types[$mime]) || $image['mime'] !== $mime) {
            throw ValidationException::withMessages(['logo' => 'The logo must be a PNG, JPEG, or WebP image.']);
        }

        if ($image[0] > 1024 || $image[1] > 1024) {
            throw ValidationException::withMessages(['logo' => 'The logo dimensions may not exceed 1024 by 1024 pixels.']);
        }

        [$extension, $decoder, $encoder] = $types[$mime];
        if (! function_exists($decoder) || ! function_exists($encoder)) {
            throw new \RuntimeException('GD support for the uploaded image type is unavailable.');
        }

        $resource = $decoder($file->getRealPath());
        if ($resource === false) {
            throw ValidationException::withMessages(['logo' => 'The uploaded image could not be decoded.']);
        }

        // Keep transparency; without this PNG and WebP logos get a black background.
        imagealphablending($resource, false);
        imagesavealpha($resource, true);

        ob_start();
        $encoded = match ($mime) {
            'image/png' => imagepng($resource),
            'image/jpeg' => imagejpeg($resource, null, 90),
            'image/webp' => imagewebp($resource, null, 90),
        };
        $contents = ob_get_clean();
        imagedestroy($resource);

        if (! $encoded || ! is_string($contents)) {
            throw new \RuntimeException('The uploaded image could not be re-encoded.');
        }

        $path = 'status-page-logos/'.Str::ulid().'.'.$extension;
        Storage::disk('local')->put($path, $contents);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && str_starts_with($path, 'status-page-logos/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
