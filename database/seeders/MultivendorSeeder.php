<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ProductImageNaming;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MultivendorSeeder extends Seeder
{
    /**
     * Whether seeded products try to download remote picsum photos. When
     * disabled, local GD placeholders are generated instead (used by dummy
     * data generation from the dashboard).
     */
    protected bool $downloadRemoteImages;

    public function __construct(bool $downloadRemoteImages = true)
    {
        $this->downloadRemoteImages = $downloadRemoteImages;
    }

    /**
     * Seed vendors with their login accounts, product permissions and products.
     *
     * @return void
     */
    public function run()
    {
        $admins = User::where('super', 1)->pluck('id')->all();

        $vendors = [
            [
                'name'       => 'Nour Electronics',
                'name_ar'    => 'نور للإلكترونيات',
                'sku_prefix' => 'NOUR',
                'email'      => 'nour@vendor.test',
                'phone'      => '01000000001',
                'status'     => Vendor::STATUS_ACTIVE,
                'permissions'=> ['read-products', 'create-products', 'update-products', 'delete-products'],
            ],
            [
                'name'       => 'Cairo Home',
                'name_ar'    => 'القاهرة للمنزل',
                'sku_prefix' => 'CAIRO',
                'email'      => 'cairo@vendor.test',
                'phone'      => '01000000002',
                'status'     => Vendor::STATUS_ACTIVE,
                'permissions'=> ['read-products', 'create-products'],
            ],
            [
                'name'       => 'Nile Fashion',
                'name_ar'    => 'نايل فاشون',
                'sku_prefix' => 'NILE',
                'email'      => 'nile@vendor.test',
                'phone'      => '01000000003',
                'status'     => Vendor::STATUS_ACTIVE,
                'permissions'=> ['read-products', 'update-products'],
            ],
            [
                'name'       => 'Delta Books',
                'name_ar'    => 'دلتا للكتب',
                'sku_prefix' => 'DELTA',
                'email'      => 'delta@vendor.test',
                'phone'      => '01000000004',
                'status'     => Vendor::STATUS_ACTIVE,
                'permissions'=> ['read-products'],
            ],
            [
                'name'       => 'Suspended Store',
                'name_ar'    => 'متجر موقوف',
                'sku_prefix' => 'SUSP',
                'email'      => 'suspended@vendor.test',
                'phone'      => '01000000005',
                'status'     => Vendor::STATUS_SUSPENDED,
                'permissions'=> ['read-products'],
            ],
        ];

        foreach ($vendors as $index => $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name'     => $data['name'],
                    'username' => $data['email'],
                    'password' => Hash::make('password'),
                ]
            );

            $vendor = Vendor::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'name'        => $data['name'],
                    'phone'       => $data['phone'],
                    'description' => $data['name'] . ' vendor account.',
                    'status'      => $data['status'],
                ]
            );

            $permissions = Permission::whereIn('name', $data['permissions'])->pluck('name')->all();
            $user->syncPermissions($permissions);

            for ($i = 1; $i <= 8; $i++) {
                $product = Product::firstOrCreate(
                    [
                        'vendor_id' => $vendor->id,
                        'title'     => $data['name'] . ' Product ' . $i,
                    ],
                    [
                        'description' => 'Sample product number ' . $i . ' for ' . $data['name'] . '.',
                        'price'       => number_format(50 + ($index * 20) + ($i * 7.5), 2, '.', ''),
                        'quantity'    => $i % 4 === 0 ? 0 : ($i % 3 === 0 ? 3 : 20),
                        'created_by'  => $admins ? $admins[0] : null,
                    ]
                );

                $product->translations()->updateOrCreate(
                    ['locale' => 'ar'],
                    [
                        'title'       => 'منتج تجريبي ' . $i . ' من ' . $data['name_ar'],
                        'description' => 'وصف المنتج التجريبي رقم ' . $i . ' من ' . $data['name_ar'] . '.',
                    ]
                );

                // Seeded images are stored by SKU, so every seeded product needs one.
                if (empty($product->sku)) {
                    $product->update([
                        'sku' => $data['sku_prefix'] . '-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    ]);
                }

                $this->seedProductImages($product, $index, $i);
            }
        }
    }

    /**
     * Attach temporary internet images to a seeded product, stored by SKU
     * like any real upload (products/{SKU}.ext on the public disk).
     *
     * One picsum.photos image per view is downloaded; when the network is
     * unavailable a generated placeholder is used instead so seeding never
     * fails. Products that already have images only get them renamed to the
     * SKU convention — re-running the seeder never duplicates images.
     */
    private function seedProductImages(Product $product, $vendorIndex, $productIndex)
    {
        $existingImages = $product->images()->orderBy('sort_order')->orderBy('id')->get();

        if ($existingImages->isNotEmpty()) {
            $this->renameImagesToSku($product, $existingImages);

            return;
        }

        if (empty($product->sku)) {
            return;
        }

        $palettes = [
            [79, 70, 229],
            [219, 39, 119],
            [5, 150, 105],
            [217, 119, 6],
            [8, 145, 178],
            [124, 58, 237],
            [220, 38, 38],
            [13, 148, 136],
        ];

        $paletteIndex = ($vendorIndex * 8 + $productIndex) % count($palettes);
        $primaryPath = null;
        $useRemote = $this->downloadRemoteImages;

        foreach ([0, 1] as $variant) {
            $content = null;
            $sourceUrl = null;
            $extension = 'jpg';
            $mimeType = 'image/jpeg';

            if ($useRemote) {
                $download = $this->downloadTemporaryImage($product, $variant);

                if ($download) {
                    $content = $download['content'];
                    $sourceUrl = $download['url'];
                    $extension = $download['extension'];
                    $mimeType = $download['mime_type'];
                } else {
                    // No connectivity: don't retry for every remaining image.
                    $useRemote = false;
                }
            }

            if ($content === null && extension_loaded('gd')) {
                $content = $this->makePlaceholderJpeg(
                    $palettes[($paletteIndex + $variant * 3) % count($palettes)],
                    $product,
                    $variant
                );
            }

            if ($content === null) {
                continue;
            }

            $path = ProductImageNaming::path($product->sku, $extension);
            Storage::disk('public')->put($path, $content);

            $product->images()->create([
                'path'          => $path,
                'original_name' => basename($path),
                'mime_type'     => $mimeType,
                'size'          => strlen($content),
                'is_primary'    => $variant === 0,
                'sort_order'    => $variant,
                'source_url'    => $sourceUrl,
            ]);

            if ($variant === 0) {
                $primaryPath = $path;
            }
        }

        if ($primaryPath && !$product->image) {
            $product->update(['image' => $primaryPath]);
        }
    }

    /**
     * Download a temporary placeholder photo for a seeded product.
     *
     * @return array{content:string, url:string, extension:string, mime_type:string}|null
     */
    private function downloadTemporaryImage(Product $product, $variant)
    {
        $url = 'https://picsum.photos/seed/' . Str::slug($product->sku) . '-' . ($variant + 1) . '/900/900';

        try {
            $response = Http::timeout(15)->get($url);
        } catch (\Throwable $e) {
            return null;
        }

        if (!$response->successful()) {
            return null;
        }

        $body = $response->body();
        $info = @getimagesizefromstring($body);

        if (!$info || empty($info[2])) {
            return null;
        }

        $extensions = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_GIF  => 'gif',
            IMAGETYPE_BMP  => 'bmp',
        ];

        if (defined('IMAGETYPE_WEBP')) {
            $extensions[IMAGETYPE_WEBP] = 'webp';
        }

        if (!isset($extensions[$info[2]])) {
            return null;
        }

        return [
            'content'   => $body,
            'url'       => $url,
            'extension' => $extensions[$info[2]],
            'mime_type' => image_type_to_mime_type($info[2]),
        ];
    }

    /**
     * Rename already-seeded image files so their paths follow the product SKU
     * (products/{SKU}.ext, products/{SKU}_1.ext, ...).
     */
    private function renameImagesToSku(Product $product, $images)
    {
        if (empty($product->sku)) {
            return;
        }

        $disk = Storage::disk('public');
        $mainOldPath = $product->image;
        $mainNewPath = null;

        foreach ($images as $image) {
            $oldPath = $image->path;
            $extension = strtolower((string) pathinfo($oldPath, PATHINFO_EXTENSION)) ?: 'jpg';
            $newPath = ProductImageNaming::path($product->sku, $extension, $oldPath);

            if ($newPath === $oldPath) {
                continue;
            }

            if ($disk->exists($oldPath) && !$disk->exists($newPath)) {
                $disk->move($oldPath, $newPath);
            }

            $image->update([
                'path'          => $newPath,
                'original_name' => basename($newPath),
            ]);

            if ($mainOldPath === $oldPath) {
                $mainNewPath = $newPath;
            }
        }

        if ($mainNewPath && $product->image !== $mainNewPath) {
            $product->update(['image' => $mainNewPath]);
        }
    }

    /**
     * Render a simple branded placeholder (title + vendor) as JPEG bytes.
     */
    private function makePlaceholderJpeg(array $rgb, Product $product, $variant)
    {
        $width = 900;
        $height = 900;

        $image = imagecreatetruecolor($width, $height);
        $background = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
        $white = imagecolorallocate($image, 255, 255, 255);
        $softWhite = imagecolorallocatealpha($image, 255, 255, 255, 85);

        imagefilledrectangle($image, 0, 0, $width, $height, $background);

        // Decorative circles and an inner border.
        imagefilledellipse($image, 760, 130, 420, 420, $softWhite);
        imagefilledellipse($image, 120, 790, 340, 340, $softWhite);
        imagefilledellipse($image, 450, 330, 240, 240, $softWhite);
        imagesetthickness($image, 3);
        imagerectangle($image, 36, 36, $width - 36, $height - 36, $softWhite);

        $lines = explode("\n", wordwrap(strtoupper((string) $product->title), 22));
        $vendorName = $product->vendor ? $product->vendor->name : '';

        if ($variant === 1) {
            $lines[] = '- View 2 -';
        }

        $font = 5;
        $textWidth = imagefontwidth($font);
        $textHeight = imagefontheight($font);
        $totalHeight = count($lines) * ($textHeight + 14);
        $y = (int) (($height - $totalHeight) / 2);

        foreach ($lines as $line) {
            $x = (int) (($width - (strlen($line) * $textWidth)) / 2);
            imagestring($image, $font, $x, $y, $line, $white);
            $y += $textHeight + 14;
        }

        if ($vendorName !== '') {
            $vendorFont = 3;
            $vendorWidth = imagefontwidth($vendorFont) * strlen($vendorName);
            $x = (int) (($width - $vendorWidth) / 2);
            imagestring($image, $vendorFont, $x, $y + 10, strtoupper($vendorName), $softWhite);
        }

        ob_start();
        imagejpeg($image, null, 88);
        $content = ob_get_clean();

        imagedestroy($image);

        return $content;
    }
}
