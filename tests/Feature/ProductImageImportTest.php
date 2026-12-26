<?php

namespace Tests\Feature;

use App\Jobs\DownloadProductImageJob;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImageImport;
use App\Models\ProductImport;
use App\Models\ProductImportChange;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ProductImageImportService;
use App\Services\ProductImportHistoryService;
use App\Services\ProductImportRollbackService;
use App\Services\ProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageImportTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
        ]);

        Setting::create([
            'site_name'   => 'Test Dashboard',
            'date_format' => 'Y-m-d',
            'time_zone'   => 'UTC',
        ]);
    }

    private function ensurePermissions()
    {
        foreach (['read', 'create', 'update', 'delete'] as $action) {
            Permission::firstOrCreate(
                ['name' => $action . '-products'],
                [
                    'display_name' => $action . ' products',
                    'description'  => $action . ' products',
                ]
            );
        }
    }

    private function makeAdmin()
    {
        $this->ensurePermissions();

        return User::create([
            'name'     => 'Admin',
            'username' => 'admin' . uniqid(),
            'email'    => 'admin' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'super'    => 1,
        ]);
    }

    private function makeVendor(array $permissions = ['read-products', 'create-products', 'update-products'])
    {
        $this->ensurePermissions();

        $suffix = uniqid();

        $user = User::create([
            'name'     => 'Vendor User ' . $suffix,
            'username' => 'vendor' . $suffix . '@test.local',
            'email'    => 'vendor' . $suffix . '@test.local',
            'password' => Hash::make('password'),
        ]);

        $vendor = Vendor::create([
            'user_id' => $user->id,
            'name'    => 'Vendor ' . $suffix,
            'status'  => Vendor::STATUS_ACTIVE,
        ]);

        $user->syncPermissions($permissions);

        return [$user, $vendor];
    }

    private function makeProduct(Vendor $vendor, array $attributes = [])
    {
        return Product::create(array_merge([
            'vendor_id'   => $vendor->id,
            'title'       => 'Product ' . uniqid(),
            'description' => 'A product description',
            'price'       => 99.99,
            'quantity'    => 10,
        ], $attributes));
    }

    private function fakePng()
    {
        return Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']);
    }

    private function runImageJob(ProductImageImport $record)
    {
        $record->refresh();
        $job = new DownloadProductImageJob($record->id);
        app()->call([$job, 'handle']);
    }

    public function test_import_queues_multiple_image_urls_without_blocking_product_creation()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                [
                    'sku'        => 'MULTI-001',
                    'title'      => 'Multiple images product',
                    'price'      => '25',
                    'quantity'   => '4',
                    'image_url'  => "http://8.8.8.8/main.png; http://8.8.8.8/extra.png\nhttp://8.8.8.8/main.png",
                    'image_url_2'=> 'http://8.8.8.8/third.png',
                ],
            ],
        ]);

        $response->assertOk()->assertJson([
            'status'  => 'success',
            'created' => 1,
            'failed'  => 0,
        ]);

        $product = Product::where('sku', 'MULTI-001')->firstOrFail();

        $this->assertNull($product->image);
        $this->assertSame(0, $product->images()->count());

        $records = ProductImageImport::where('product_id', $product->id)
            ->orderBy('position')
            ->get();

        $this->assertCount(3, $records);
        $this->assertSame([
            'http://8.8.8.8/main.png',
            'http://8.8.8.8/extra.png',
            'http://8.8.8.8/third.png',
        ], $records->pluck('source_url')->all());
        $this->assertSame([0, 1, 2], $records->pluck('position')->all());
        $this->assertTrue($records->every(function (ProductImageImport $record) {
            return $record->status === ProductImageImport::STATUS_PENDING
                && (int) $record->attempts === 0;
        }));
        $this->assertNotNull($records->first()->product_import_id);

        Queue::assertPushed(DownloadProductImageJob::class, 3);
    }

    public function test_download_job_attaches_primary_and_extra_images_to_a_product()
    {
        Queue::fake();
        Storage::fake('public');

        Http::fake([
            'http://8.8.8.8/*' => $this->fakePng(),
        ]);

        [, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor, ['sku' => 'IMG-001']);

        $service = app(ProductImageImportService::class);
        $records = $service->queueForProduct($product, [
            'http://8.8.8.8/main.png',
            'http://8.8.8.8/extra.png',
            'http://8.8.8.8/third.png',
        ]);

        foreach ($records as $record) {
            $this->runImageJob($record);
        }

        $product->refresh();

        $this->assertNotNull($product->image);
        Storage::disk('public')->assertExists($product->image);

        $images = $product->images()->orderBy('sort_order')->get();

        $this->assertCount(3, $images);

        $primary = $images->where('is_primary', true)->values();
        $this->assertCount(1, $primary);
        $this->assertSame('http://8.8.8.8/main.png', $primary[0]->source_url);
        $this->assertSame($primary[0]->path, $product->image);
        $this->assertSame(0, (int) $primary[0]->sort_order);

        $gallery = $images->where('is_primary', false)->values();
        $this->assertCount(2, $gallery);
        $this->assertSame(
            ['http://8.8.8.8/extra.png', 'http://8.8.8.8/third.png'],
            $gallery->pluck('source_url')->sort()->values()->all()
        );

        foreach ($gallery as $image) {
            Storage::disk('public')->assertExists($image->path);
            $this->assertGreaterThan(0, (int) $image->sort_order);
        }

        foreach ($records as $record) {
            $record->refresh();
            $this->assertSame(ProductImageImport::STATUS_COMPLETED, $record->status);
            $this->assertNotNull($record->product_image_id);
            $this->assertNotNull($record->completed_at);
            $this->assertNull($record->last_error);
        }

        Http::assertSentCount(3);
    }

    public function test_out_of_order_downloads_demote_same_import_primary_instead_of_deleting_it()
    {
        Queue::fake();
        Storage::fake('public');

        Http::fake([
            'http://8.8.8.8/*' => $this->fakePng(),
        ]);

        [, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor, ['sku' => 'ORDER-001']);

        $import = ProductImport::create([
            'vendor_id' => $vendor->id,
            'token'     => 'order-' . uniqid(),
            'status'    => ProductImport::STATUS_COMPLETED,
        ]);

        $service = app(ProductImageImportService::class);
        $records = $service->queueForProduct($product, [
            'http://8.8.8.8/main.png',
            'http://8.8.8.8/extra.png',
        ], $import->id);

        // Extra image finishes first and temporarily becomes the main image.
        $this->runImageJob($records[1]);
        $product->refresh();

        $this->assertSame(1, $product->images()->count());
        $this->assertSame('http://8.8.8.8/extra.png', $product->images()->first()->source_url);
        $this->assertTrue((bool) $product->images()->first()->is_primary);

        // Main image finishes later and should push the extra image to the gallery.
        $this->runImageJob($records[0]);
        $product->refresh();

        $images = $product->images()->orderBy('sort_order')->get();
        $this->assertCount(2, $images);

        $primary = $images->where('is_primary', true)->values();
        $this->assertCount(1, $primary);
        $this->assertSame('http://8.8.8.8/main.png', $primary[0]->source_url);
        $this->assertSame($primary[0]->path, $product->image);

        $extra = $images->firstWhere('source_url', 'http://8.8.8.8/extra.png');
        $this->assertNotNull($extra);
        $this->assertFalse((bool) $extra->is_primary);
        $this->assertGreaterThan(0, (int) $extra->sort_order);
        Storage::disk('public')->assertExists($extra->path);
        Storage::disk('public')->assertExists($primary[0]->path);
    }

    public function test_failed_download_follows_retry_schedule_and_manual_retry_resets_attempts()
    {
        Queue::fake();
        Storage::fake('public');

        $sequence = Http::sequence();

        foreach (ProductImageImport::RETRY_DELAYS_MINUTES as $delay) {
            $sequence->push('', 500);
        }

        // Sixth attempt fails too, the following one (after manual retry) succeeds.
        $sequence->push('', 500);
        $sequence->push(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']);

        Http::fake([
            'http://8.8.8.8/*' => $sequence,
        ]);

        [, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor, ['sku' => 'RETRY-001']);

        $service = app(ProductImageImportService::class);
        $records = $service->queueForProduct($product, ['http://8.8.8.8/retry.png']);
        $record = $records[0];

        Queue::assertPushed(DownloadProductImageJob::class, 1);

        foreach (ProductImageImport::RETRY_DELAYS_MINUTES as $index => $delayMinutes) {
            $service->process($record);
            $record->refresh();

            $this->assertSame(ProductImageImport::STATUS_PENDING, $record->status);
            $this->assertSame($index + 1, (int) $record->attempts);
            $this->assertNotNull($record->next_retry_at);
            $this->assertSame(trans('admin.Unable to download the image'), $record->last_error);

            $secondsUntilRetry = $record->next_retry_at->getTimestamp() - now()->getTimestamp();
            $this->assertEqualsWithDelta($delayMinutes * 60, $secondsUntilRetry, 3);
        }

        Queue::assertPushed(DownloadProductImageJob::class, 6);

        // The sixth attempt is the final one.
        $service->process($record);
        $record->refresh();

        $this->assertSame(ProductImageImport::STATUS_FAILED, $record->status);
        $this->assertSame(ProductImageImport::MAX_ATTEMPTS, (int) $record->attempts);
        $this->assertNull($record->next_retry_at);
        Queue::assertPushed(DownloadProductImageJob::class, 6);

        $product->refresh();
        $this->assertNull($product->image);
        $this->assertSame(0, $product->images()->count());

        // Manual retry resets the attempts and dispatches immediately.
        $this->assertTrue($service->retry($record));
        $record->refresh();

        $this->assertSame(ProductImageImport::STATUS_PENDING, $record->status);
        $this->assertSame(0, (int) $record->attempts);
        $this->assertNull($record->next_retry_at);
        $this->assertNull($record->last_error);
        Queue::assertPushed(DownloadProductImageJob::class, 7);

        $service->process($record);
        $record->refresh();
        $product->refresh();

        $this->assertSame(ProductImageImport::STATUS_COMPLETED, $record->status);
        $this->assertSame(1, (int) $record->attempts);
        $this->assertNotNull($record->product_image_id);
        $this->assertNotNull($product->image);
        $this->assertSame(1, $product->images()->count());
        $this->assertFalse($service->retry($record));
    }

    public function test_unsafe_image_url_is_rejected_without_an_http_request()
    {
        Queue::fake();
        Storage::fake('public');
        Http::fake();

        [, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor, ['sku' => 'SAFE-001']);

        $service = app(ProductImageImportService::class);
        $record = $service->queueForProduct($product, ['http://127.0.0.1/secret.png'])[0];

        $service->process($record);
        $record->refresh();

        $this->assertSame(ProductImageImport::STATUS_PENDING, $record->status);
        $this->assertSame(1, (int) $record->attempts);
        $this->assertSame(trans('admin.Invalid or unsafe image URL'), $record->last_error);
        $this->assertSame(0, $product->images()->count());
        Http::assertNothingSent();
    }

    public function test_async_image_attachment_refreshes_import_snapshot_so_rollback_succeeds()
    {
        Queue::fake();
        Storage::fake('public');

        Http::fake([
            'http://8.8.8.8/*' => $this->fakePng(),
        ]);

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        Storage::disk('public')->put('products/old.jpg', 'old-image-bytes');

        $product = $this->makeProduct($vendor, [
            'sku'      => 'ROLL-ASYNC',
            'title'    => 'Old title',
            'price'    => 10,
            'quantity' => 2,
            'image'    => 'products/old.jpg',
        ]);

        $product->images()->create([
            'path'          => 'products/old.jpg',
            'original_name' => 'old.jpg',
            'mime_type'     => 'image/jpeg',
            'size'          => 16,
            'is_primary'    => true,
            'sort_order'    => 0,
            'source_url'    => 'http://old.example/old.jpg',
        ]);

        $summary = app(ProductImportService::class)->import([
            [
                'sku'       => 'ROLL-ASYNC',
                'title'     => 'New title',
                'price'     => '20',
                'quantity'  => '5',
                'image_url' => 'http://8.8.8.8/new.png',
            ],
        ], $vendor->id, $admin);

        $this->assertSame(1, $summary['updated']);

        $import = ProductImport::latest('id')->firstOrFail();
        $change = ProductImportChange::where('product_import_id', $import->id)->firstOrFail();
        $record = ProductImageImport::where('product_id', $product->id)->firstOrFail();

        $this->assertSame(ProductImageImport::STATUS_PENDING, $record->status);
        $this->assertNotContains(
            'http://8.8.8.8/new.png',
            collect($change->after['images'])->pluck('source_url')->all()
        );

        $this->runImageJob($record);

        $product->refresh();
        $record->refresh();
        $change->refresh();

        $this->assertSame('New title', $product->title);
        $this->assertNotSame('products/old.jpg', $product->image);
        $this->assertSame(ProductImageImport::STATUS_COMPLETED, $record->status);

        $history = app(ProductImportHistoryService::class);
        $currentHash = $history->hashSnapshot($history->snapshotProduct($product));

        $this->assertSame($currentHash, $change->after_hash);
        $this->assertSame($product->image, $change->after['product']['image']);
        $this->assertContains(
            'http://8.8.8.8/new.png',
            collect($change->after['images'])->pluck('source_url')->all()
        );

        $rollback = app(ProductImportRollbackService::class);
        $this->assertTrue($rollback->preflight($import)['ok']);

        $result = $rollback->rollback($import, $admin);

        $this->assertTrue($result['success']);

        $product->refresh();
        $this->assertSame('Old title', $product->title);
        $this->assertEquals(10, $product->price);
        $this->assertSame('products/old.jpg', $product->image);
        $this->assertSame(1, $product->images()->count());
        $this->assertSame('http://old.example/old.jpg', $product->images()->first()->source_url);
        Storage::disk('public')->assertExists('products/old.jpg');
    }

    public function test_image_imports_page_is_scoped_by_vendor_and_retry_requires_permission()
    {
        Queue::fake();

        [$vendorUser, $vendor] = $this->makeVendor();
        [$otherUser, $otherVendor] = $this->makeVendor(['read-products']);

        $ownProduct = $this->makeProduct($vendor, ['sku' => 'OWN-001', 'title' => 'Own product']);
        $otherProduct = $this->makeProduct($otherVendor, ['sku' => 'OTHER-001', 'title' => 'Other product']);

        $ownRecord = ProductImageImport::create([
            'product_id'   => $ownProduct->id,
            'source_url'   => 'http://8.8.8.8/own.png',
            'url_hash'     => ProductImageImport::urlHash('http://8.8.8.8/own.png'),
            'position'     => 0,
            'status'       => ProductImageImport::STATUS_FAILED,
            'attempts'     => ProductImageImport::MAX_ATTEMPTS,
            'last_error'   => 'Unable to download the image.',
        ]);

        $otherRecord = ProductImageImport::create([
            'product_id'   => $otherProduct->id,
            'source_url'   => 'http://8.8.8.8/other.png',
            'url_hash'     => ProductImageImport::urlHash('http://8.8.8.8/other.png'),
            'position'     => 0,
            'status'       => ProductImageImport::STATUS_FAILED,
            'attempts'     => ProductImageImport::MAX_ATTEMPTS,
            'last_error'   => 'Unable to download the image.',
        ]);

        $page = $this->actingAs($vendorUser, 'user')->get(route('dashboard.products.image-imports.index'));
        $page->assertOk();
        $page->assertSee('Own product');
        $page->assertDontSee('Other product');

        $show = $this->actingAs($vendorUser, 'user')->get(route('dashboard.products.show', $ownProduct->id));
        $show->assertOk();
        $show->assertSee(trans('admin.Retry failed images'));
        $show->assertSee('http://8.8.8.8/own.png');

        $forbidden = $this->actingAs($vendorUser, 'user')->get(route('dashboard.products.show', $otherProduct->id));
        $forbidden->assertForbidden();

        // A vendor without create/update permissions can view but cannot retry.
        $denied = $this->actingAs($otherUser, 'user')->post(route('dashboard.products.image-imports.retry'), [
            'ids' => [$otherRecord->id],
        ]);
        $denied->assertForbidden();
        $this->assertSame(ProductImageImport::STATUS_FAILED, $otherRecord->fresh()->status);

        // Another vendor's record cannot be retried.
        $crossVendor = $this->actingAs($vendorUser, 'user')->post(route('dashboard.products.image-imports.retry'), [
            'ids' => [$otherRecord->id],
        ]);
        $crossVendor->assertForbidden();
        $this->assertSame(ProductImageImport::STATUS_FAILED, $otherRecord->fresh()->status);

        // Bulk retry works for own failed records.
        $retry = $this->actingAs($vendorUser, 'user')->post(route('dashboard.products.image-imports.retry'), [
            'ids' => [$ownRecord->id],
        ]);
        $retry->assertRedirect();
        $retry->assertSessionHas('success');

        $ownRecord->refresh();
        $this->assertSame(ProductImageImport::STATUS_PENDING, $ownRecord->status);
        $this->assertSame(0, (int) $ownRecord->attempts);
        Queue::assertPushed(DownloadProductImageJob::class, function ($job) use ($ownRecord) {
            return (int) $job->imageImportId === (int) $ownRecord->id;
        });

        // Mark failed again to test the product-level retry endpoint.
        $ownRecord->update([
            'status'   => ProductImageImport::STATUS_FAILED,
            'attempts' => ProductImageImport::MAX_ATTEMPTS,
        ]);

        $productRetry = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.image-imports.retry-product', $ownProduct->id));
        $productRetry->assertRedirect();
        $this->assertSame(ProductImageImport::STATUS_PENDING, $ownRecord->fresh()->status);
    }

    public function test_product_index_filters_and_indicators_for_failed_image_imports()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $failedProduct = $this->makeProduct($vendor, ['sku' => 'FAIL-001', 'title' => 'Failed image product']);
        $pendingProduct = $this->makeProduct($vendor, ['sku' => 'PEND-001', 'title' => 'Pending image product']);

        ProductImageImport::create([
            'product_id' => $failedProduct->id,
            'source_url' => 'http://8.8.8.8/fail.png',
            'url_hash'   => ProductImageImport::urlHash('http://8.8.8.8/fail.png'),
            'position'   => 0,
            'status'     => ProductImageImport::STATUS_FAILED,
            'attempts'   => ProductImageImport::MAX_ATTEMPTS,
            'last_error' => 'Unable to download the image.',
        ]);

        ProductImageImport::create([
            'product_id' => $pendingProduct->id,
            'source_url' => 'http://8.8.8.8/pending.png',
            'url_hash'   => ProductImageImport::urlHash('http://8.8.8.8/pending.png'),
            'position'   => 0,
            'status'     => ProductImageImport::STATUS_PENDING,
            'attempts'   => 0,
        ]);

        $index = $this->actingAs($admin, 'user')->get(route('dashboard.products.index'));
        $index->assertOk();
        $index->assertSee(trans('admin.Failed images'));
        $index->assertSee(trans('admin.Pending images'));
        $index->assertSee('Failed image product');
        $index->assertSee('Pending image product');

        $failedFilter = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.index', ['image_import' => 'failed']));
        $failedFilter->assertOk();
        $failedFilter->assertSee('Failed image product');
        $failedFilter->assertDontSee('Pending image product');

        $pendingFilter = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.index', ['image_import' => 'pending']));
        $pendingFilter->assertOk();
        $pendingFilter->assertSee('Pending image product');
        $pendingFilter->assertDontSee('Failed image product');

        $needsAttention = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.index', ['missing' => 'failed_image']));
        $needsAttention->assertOk();
        $needsAttention->assertSee('Failed image product');
        $needsAttention->assertDontSee('Pending image product');

        $stats = $this->actingAs($admin, 'user')->get(route('dashboard.products.index'));
        $stats->assertOk();
        $stats->assertSee(trans('admin.Retry failed images'));
    }
}
