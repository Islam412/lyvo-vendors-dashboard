<?php

namespace Tests\Feature;

use App\Events\ProductImportProgress;
use App\Jobs\ProcessProductImportChunk;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductImportQueueTest extends TestCase
{
    use RefreshDatabase;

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

    private function makeVendor(array $permissions = ['read-products', 'create-products'])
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

    public function test_start_import_creates_items_and_dispatches_chunk_job()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.start'), [
            'vendor_id' => $vendor->id,
            'file_name' => 'products.xlsx',
            'rows'      => [
                ['sku' => 'QUEUE-001', 'title' => 'Queued product', 'price' => '10', 'quantity' => '2'],
                ['sku' => 'QUEUE-002', 'title' => 'Queued product 2', 'price' => '20', 'quantity' => '1'],
            ],
        ]);

        $response->assertOk()->assertJson([
            'status' => 'success',
            'total'  => 2,
        ]);

        $importId = $response->json('import_id');

        $this->assertDatabaseHas('product_imports', [
            'id'         => $importId,
            'vendor_id'  => $vendor->id,
            'user_id'    => $admin->id,
            'status'     => ProductImport::STATUS_PENDING,
            'total_rows' => 2,
            'file_name'  => 'products.xlsx',
        ]);

        $items = ProductImportItem::where('product_import_id', $importId)->orderBy('row_number')->get();
        $this->assertCount(2, $items);
        $this->assertSame([2, 3], $items->pluck('row_number')->all());
        $this->assertSame('QUEUE-001', $items[0]->payload['sku']);

        Queue::assertPushed(ProcessProductImportChunk::class, function ($job) use ($importId) {
            return $job->importId === (int) $importId;
        });
    }

    public function test_chunk_job_processes_rows_and_completes_the_import()
    {
        Queue::fake();
        Event::fake([ProductImportProgress::class]);

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.start'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                ['sku' => 'JOB-001', 'title' => 'Job product', 'price' => '15', 'quantity' => '3'],
                ['sku' => 'JOB-002', 'title' => '', 'price' => '15', 'quantity' => '3'],
            ],
        ]);

        $importId = $response->json('import_id');

        $job = new ProcessProductImportChunk($importId);
        app()->call([$job, 'handle']);

        $import = ProductImport::findOrFail($importId);

        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->processed_rows);
        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->updated_count);
        $this->assertSame(1, $import->failed_count);
        $this->assertNotNull($import->started_at);
        $this->assertNotNull($import->finished_at);

        $this->assertDatabaseHas('products', [
            'vendor_id' => $vendor->id,
            'sku'       => 'JOB-001',
            'title'     => 'Job product',
        ]);

        $this->assertSame(1, Product::where('vendor_id', $vendor->id)->count());
        $this->assertDatabaseHas('product_import_items', [
            'product_import_id' => $importId,
            'row_number'        => 3,
            'status'            => ProductImportItem::STATUS_FAILED,
        ]);

        Event::assertDispatched(ProductImportProgress::class);
    }

    public function test_queued_standard_import_persists_external_id_and_external_sku()
    {
        Queue::fake();
        Event::fake([ProductImportProgress::class]);

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.start'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                [
                    'productid' => 'ext-queue-1',
                    'sku'       => 'QUEUE-EXT-001',
                    'title'     => 'Queued external product',
                    'price'     => '15',
                    'quantity'  => '3',
                ],
            ],
        ]);

        $importId = $response->json('import_id');

        $job = new ProcessProductImportChunk($importId);
        app()->call([$job, 'handle']);

        $product = Product::where('sku', 'QUEUE-EXT-001')->firstOrFail();
        $this->assertSame('ext-queue-1', $product->external_id);
        $this->assertSame('QUEUE-EXT-001', $product->external_sku);
    }

    public function test_chunk_job_handles_25_rows_per_run_and_dispatches_the_next_chunk()
    {
        Queue::fake();
        Event::fake([ProductImportProgress::class]);

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $rows = [];
        for ($i = 1; $i <= 30; $i++) {
            $rows[] = ['sku' => 'CHUNK-' . $i, 'title' => 'Chunk product ' . $i, 'price' => '10', 'quantity' => '1'];
        }

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.start'), [
            'vendor_id' => $vendor->id,
            'rows'      => $rows,
        ]);

        $importId = $response->json('import_id');

        Queue::fake(); // keep only the follow-up dispatch triggered by the job

        $first = new ProcessProductImportChunk($importId);
        app()->call([$first, 'handle']);

        $import = ProductImport::findOrFail($importId);
        $this->assertSame(25, $import->processed_rows);
        $this->assertSame(ProductImport::STATUS_RUNNING, $import->status);

        Queue::assertPushed(ProcessProductImportChunk::class, 1);

        $second = new ProcessProductImportChunk($importId);
        app()->call([$second, 'handle']);

        $import->refresh();
        $this->assertSame(30, $import->processed_rows);
        $this->assertSame(30, $import->created_count);
        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(30, Product::where('vendor_id', $vendor->id)->count());
    }

    public function test_progress_endpoint_returns_counters_errors_and_warnings()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $import = ProductImport::create([
            'vendor_id'  => $vendor->id,
            'user_id'    => $admin->id,
            'token'      => Str::random(48),
            'status'     => ProductImport::STATUS_RUNNING,
            'total_rows' => 2,
        ]);

        ProductImportItem::create([
            'product_import_id' => $import->id,
            'row_number'        => 2,
            'title'             => 'Broken product',
            'payload'           => ['sku' => 'BROKEN'],
            'status'            => ProductImportItem::STATUS_FAILED,
            'message'           => 'The title field is required.',
        ]);

        ProductImportItem::create([
            'product_import_id' => $import->id,
            'row_number'        => 3,
            'title'             => 'Good product',
            'payload'           => ['sku' => 'GOOD'],
            'status'            => ProductImportItem::STATUS_CREATED,
            'warnings'          => [
                ['row' => 3, 'title' => 'Good product', 'message' => 'Image import failed'],
            ],
        ]);

        $import->update(['processed_rows' => 2, 'created_count' => 1, 'failed_count' => 1, 'warning_count' => 1]);

        $response = $this->actingAs($admin, 'user')
            ->getJson(route('dashboard.products.import.progress', $import->id));

        $response->assertOk()->assertJson([
            'status'        => 'success',
            'state'         => ProductImport::STATUS_RUNNING,
            'total'         => 2,
            'processed'     => 2,
            'created'       => 1,
            'failed'        => 1,
            'warning_count' => 1,
            'percent'       => 100,
            'finished'      => false,
        ]);

        $response->assertJsonFragment([
            'row'     => 2,
            'title'   => 'Broken product',
            'message' => 'The title field is required.',
        ]);

        $response->assertJsonFragment([
            'row'     => 3,
            'message' => 'Image import failed',
        ]);
    }

    public function test_vendor_cannot_view_another_vendors_import_progress()
    {
        [$user] = $this->makeVendor();
        [, $otherVendor] = $this->makeVendor();

        $import = ProductImport::create([
            'vendor_id'  => $otherVendor->id,
            'user_id'    => $user->id,
            'token'      => Str::random(48),
            'status'     => ProductImport::STATUS_RUNNING,
            'total_rows' => 1,
        ]);

        $this->actingAs($user, 'user')
            ->getJson(route('dashboard.products.import.progress', $import->id))
            ->assertStatus(403);
    }
}
