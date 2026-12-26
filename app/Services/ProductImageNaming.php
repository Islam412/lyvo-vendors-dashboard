<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Builds safe, SKU-based file names for product images.
 *
 * The first image of a product is stored as "SKU.ext" and any additional
 * images use "SKU_1.ext", "SKU_2.ext" ... so files never overwrite each other.
 */
class ProductImageNaming
{
    /**
     * Directory (on the public disk) where product images are stored.
     */
    public const DIRECTORY = 'products';

    /**
     * Return a unique storage path for the given SKU and extension.
     *
     * When $replacePath is provided, that exact path may be reused (useful when
     * an existing primary image is being replaced during an import).
     */
    public static function path(?string $sku, ?string $extension, ?string $replacePath = null, int $startIndex = 0): string
    {
        $base = self::baseName($sku);
        $extension = self::normalizeExtension($extension);
        $disk = Storage::disk('public');

        $index = max(0, $startIndex);

        do {
            $name = $base . ($index === 0 ? '' : '_' . $index) . '.' . $extension;
            $candidate = self::DIRECTORY . '/' . $name;

            if ($replacePath !== null) {
                if ($candidate === $replacePath) {
                    return $candidate;
                }

                // Allow a case-only rename when both names point at the same file.
                if (mb_strtolower($candidate, 'UTF-8') === mb_strtolower($replacePath, 'UTF-8')) {
                    $candidateReal = realpath($disk->path($candidate));
                    $replaceReal = realpath($disk->path($replacePath));

                    if ($candidateReal !== false && $candidateReal === $replaceReal) {
                        return $candidate;
                    }
                }
            }

            $index++;
        } while ($disk->exists($candidate));

        return $candidate;
    }

    /**
     * Turn a SKU into a file-name safe base while keeping letters (including Arabic).
     */
    public static function baseName(?string $sku): string
    {
        $sku = trim((string) $sku);

        // Replace path separators and characters that are unsafe on common file systems.
        $sku = preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $sku) ?? '';
        $sku = preg_replace('/-{2,}/u', '-', $sku) ?? '';
        $sku = trim($sku, " .-_");
        $sku = mb_substr($sku, 0, 80, 'UTF-8');

        return $sku !== '' ? $sku : 'product';
    }

    /**
     * Normalize the extension used for the stored file.
     */
    public static function normalizeExtension(?string $extension): string
    {
        $extension = strtolower(trim((string) $extension));
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?? '';

        return $extension !== '' ? $extension : 'jpg';
    }
}
