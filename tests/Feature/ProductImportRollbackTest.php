<?php

namespace Tests\Feature;

use App\Events\ProductImportProgress;
use App\Jobs\DownloadProductImageJob;
use App\Jobs\ProcessProductImportChunk;
use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImageImport;
use App\Models\ProductImport;
use App\Models\ProductImportChange;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductImportRollbackTest extends TestCase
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

        foreach (['read', 'rollback'] as $action) {
            Permission::firstOrCreate(
                ['name' => $action . '-product-imports'],
                [
                    'display_name' => $action . ' product imports',
                    'description'  => $action . ' product imports',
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

    private function runQueuedImport(User $user, Vendor $vendor, array $rows, $fileName = 'products.xlsx')
    {
        Queue::fake();
        Event::fake([ProductImportProgress::class]);

        $response = $this->actingAs($user, 'user')->postJson(route('dashboard.products.import.start'), [
            'vendor_id' => $vendor->id,
            'file_name' => $fileName,
            'rows'      => $rows,
        ]);

        $response->assertOk();

        $importId = $response->json('import_id');

        $job = new ProcessProductImportChunk($importId);
        app()->call([$job, 'handle']);

        return ProductImport::findOrFail($importId);
    }

    private function makeHierarchy()
    {
        $secondExternalId = 'ext-second';

        $category = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Home'],
            'ar'     => ['name' => 'Home AR'],
        ]);

        $parentCollection = ParentCollection::create([
            'category_id' => $category->id,
            'status'      => 1,
            'en'          => ['name' => 'Decor'],
            'ar'          => ['name' => 'Decor AR'],
        ]);

        $first = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'First'],
            'ar'                   => ['name' => 'First AR'],
        ]);

        $second = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'external_id'          => $secondExternalId,
            'status'               => 1,
            'en'                   => ['name' => 'Second'],
            'ar'                   => ['name' => 'Second AR'],
        ]);

        return [$first, $second];
    }

    public function test_rollback_restores_updated_product_and_deletes_created_product()
    {
        Storage::fake('public');
        Http::fake([
            'http://8.8.8.8/*' => Http::response(
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        $admin = $this->makeAdmin();
        [$vendorUser, $vendor] = $this->makeVendor([
            'read-products',
            'create-products',
            'update-products',
            'read-product-imports',
            'rollback-product-imports',
        ]);

        [$firstCollection, $secondCollection] = $this->makeHierarchy();

        Storage::disk('public')->put('products/old.jpg', 'old-image-bytes');

        $existing = Product::create([
            'vendor_id'   => $vendor->id,
            'sku'         => 'ROLL-001',
            'title'       => 'Old title',
            'description' => 'Old description',
            'price'       => 10,
            'quantity'    => 2,
            'status'      => Product::STATUS_ACTIVE,
            'image'       => 'products/old.jpg',
        ]);

        $existing->images()->create([
            'path'          => 'products/old.jpg',
            'original_name' => 'old.jpg',
            'mime_type'     => 'image/jpeg',
            'size'          => 16,
            'is_primary'    => true,
            'sort_order'    => 0,
            'source_url'    => 'http://old.example/old.jpg',
        ]);

        $existing->translations()->create([
            'locale'      => 'ar',
            'title'       => 'العنوان القديم',
            'description' => 'الوصف القديم',
        ]);

        $existing->videos()->create([
            'url'        => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'provider'   => 'youtube',
            'video_id'   => 'dQw4w9WgXcQ',
            'sort_order' => 0,
        ]);

        $existing->collections()->attach($firstCollection->id);

        $import = $this->runQueuedImport($vendorUser, $vendor, [
            [
                'sku'               => 'ROLL-001',
                'title'             => 'New title',
                'title_ar'          => 'العنوان الجديد',
                'description'       => 'New description',
                'description_ar'    => 'الوصف الجديد',
                'price'             => 99,
                'quantity'          => 7,
                'status'            => 'inactive',
                'image_url'         => 'http://8.8.8.8/new.png',
                'collection_name'   => 'Second',
                'collection_ref_id' => 'ext-second',
                'video_url'         => 'https://youtu.be/abcdefghijk',
            ],
            [
                'sku'      => 'ROLL-002',
                'title'    => 'Created product',
                'price'    => 5,
                'quantity' => 1,
            ],
        ], 'rollback.xlsx');

        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->changes()->count());

        // Product images are downloaded asynchronously after the import.
        $imageImport = ProductImageImport::where('product_import_id', $import->id)->firstOrFail();
        $imageJob = new DownloadProductImageJob($imageImport->id);
        app()->call([$imageJob, 'handle']);

        $existing->refresh();
        $newImagePath = $existing->image;

        $this->assertSame('New title', $existing->title);
        $this->assertSame($newImagePath, $existing->images()->where('is_primary', true)->first()->path);
        $this->assertNotSame('products/old.jpg', $newImagePath);
        $this->assertDatabaseHas('products', ['sku' => 'ROLL-002', 'vendor_id' => $vendor->id]);

        $createdChange = ProductImportChange::where('product_import_id', $import->id)
            ->where('action', 'created')
            ->firstOrFail();
        $updatedChange = ProductImportChange::where('product_import_id', $import->id)
            ->where('action', 'updated')
            ->firstOrFail();

        $this->assertSame('Old title', $updatedChange->before['product']['title']);
        $this->assertSame('New title', $updatedChange->after['product']['title']);
        $this->assertNotNull($createdChange->after_hash);

        $response = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $import->id));

        $response->assertRedirect(route('dashboard.products.import.history.show', $import->id));
        $response->assertSessionHas('success');

        $existing->refresh();

        $this->assertSame('Old title', $existing->title);
        $this->assertSame('Old description', $existing->description);
        $this->assertEquals(10, $existing->price);
        $this->assertSame(2, $existing->quantity);
        $this->assertSame(Product::STATUS_ACTIVE, $existing->status);
        $this->assertSame('products/old.jpg', $existing->image);

        $this->assertSame(1, $existing->translations()->count());
        $translation = $existing->translations()->first();
        $this->assertSame('العنوان القديم', $translation->title);
        $this->assertSame('الوصف القديم', $translation->description);

        $this->assertSame(1, $existing->images()->count());
        $image = $existing->images()->first();
        $this->assertSame('products/old.jpg', $image->path);
        $this->assertSame('http://old.example/old.jpg', $image->source_url);
        Storage::disk('public')->assertExists('products/old.jpg');
        $this->assertSame('old-image-bytes', Storage::disk('public')->get('products/old.jpg'));
        Storage::disk('public')->assertMissing($newImagePath);

        $this->assertSame(1, $existing->videos()->count());
        $this->assertSame('dQw4w9WgXcQ', $existing->videos()->first()->video_id);

        $this->assertSame(
            [$firstCollection->id],
            $existing->collections()->pluck('collections.id')->all()
        );

        $this->assertDatabaseMissing('products', ['sku' => 'ROLL-002']);

        $import->refresh();
        $this->assertSame(ProductImport::ROLLBACK_ROLLED_BACK, $import->rollback_status);
        $this->assertNotNull($import->rolled_back_at);
        $this->assertSame($vendorUser->id, (int) $import->rolled_back_by);
        $this->assertSame(1, $import->rollback_report['updated_restored']);
        $this->assertSame(1, $import->rollback_report['created_deleted']);

        $this->assertSame(0, ProductImportChange::where('product_import_id', $import->id)->whereNull('rolled_back_at')->count());

        // A second rollback must be rejected without touching anything.
        $second = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $import->id));

        $second->assertRedirect(route('dashboard.products.import.history.show', $import->id));
        $second->assertSessionHas('error');
    }

    public function test_rollback_is_blocked_when_product_was_modified_after_import()
    {
        $admin = $this->makeAdmin();
        [$vendorUser, $vendor] = $this->makeVendor([
            'read-products',
            'create-products',
            'update-products',
            'read-product-imports',
            'rollback-product-imports',
        ]);

        $product = Product::create([
            'vendor_id' => $vendor->id,
            'sku'       => 'CONFLICT-001',
            'title'     => 'Before import',
            'price'     => 10,
            'quantity'  => 1,
        ]);

        $import = $this->runQueuedImport($vendorUser, $vendor, [
            [
                'sku'      => 'CONFLICT-001',
                'title'    => 'After import',
                'price'    => 20,
                'quantity' => 2,
            ],
        ]);

        // Manual edit after the import.
        $product->refresh();
        $product->title = 'Manual edit';
        $product->save();

        $response = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $import->id));

        $response->assertRedirect(route('dashboard.products.import.history.show', $import->id));
        $response->assertSessionHas('error');
        $response->assertSessionHas('rollback_conflicts');

        $show = $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.products.import.history.show', $import->id));
        $show->assertOk();
        $show->assertSee('Rollback blocked');
        $show->assertSee('Product was modified after the import');
        $show->assertSee('Changed fields');

        $product->refresh();
        $this->assertSame('Manual edit', $product->title);
        $this->assertSame(20.0, $product->price);
        $this->assertSame(ProductImport::ROLLBACK_NONE, $import->fresh()->rollback_status);
        $this->assertNull($import->changes()->first()->rolled_back_at);
    }

    public function test_rollback_is_blocked_when_a_newer_import_modified_the_same_product()
    {
        $admin = $this->makeAdmin();
        [$vendorUser, $vendor] = $this->makeVendor([
            'read-products',
            'create-products',
            'update-products',
            'read-product-imports',
            'rollback-product-imports',
        ]);

        $product = Product::create([
            'vendor_id' => $vendor->id,
            'sku'       => 'OLDER-001',
            'title'     => 'Original',
            'price'     => 10,
            'quantity'  => 1,
        ]);

        $firstImport = $this->runQueuedImport($vendorUser, $vendor, [
            ['sku' => 'OLDER-001', 'title' => 'First import', 'price' => 20, 'quantity' => 2],
        ]);

        $secondImport = $this->runQueuedImport($vendorUser, $vendor, [
            ['sku' => 'OLDER-001', 'title' => 'Second import', 'price' => 30, 'quantity' => 3],
        ]);

        $blocked = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $firstImport->id));

        $blocked->assertSessionHas('error');
        $blocked->assertSessionHas('rollback_conflicts');
        $this->assertSame('Second import', $product->fresh()->title);

        // Rolling back the newer import first is allowed.
        $newer = $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $secondImport->id));

        $newer->assertSessionHas('success');
        $this->assertSame('First import', $product->fresh()->title);
    }

    public function test_history_is_scoped_to_vendor_and_requires_permissions()
    {
        $admin = $this->makeAdmin();

        [$vendorUser, $vendor] = $this->makeVendor([
            'read-products',
            'create-products',
            'read-product-imports',
        ]);
        [, $otherVendor] = $this->makeVendor(['read-products', 'create-products']);
        [$noPermissionUser] = $this->makeVendor(['read-products']);

        $ownImport = ProductImport::create([
            'vendor_id'  => $vendor->id,
            'user_id'    => $vendorUser->id,
            'file_name'  => 'own-import.xlsx',
            'token'      => Str::random(48),
            'status'     => ProductImport::STATUS_COMPLETED,
            'total_rows' => 1,
        ]);

        $otherImport = ProductImport::create([
            'vendor_id'  => $otherVendor->id,
            'user_id'    => $otherVendor->user_id,
            'file_name'  => 'other-import.xlsx',
            'token'      => Str::random(48),
            'status'     => ProductImport::STATUS_COMPLETED,
            'total_rows' => 1,
        ]);

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.products.import.history.index'))
            ->assertOk()
            ->assertSee('own-import.xlsx')
            ->assertDontSee('other-import.xlsx');

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.products.import.history.show', $ownImport->id))
            ->assertOk()
            ->assertSee('Rollback not available');

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.products.import.history.show', $otherImport->id))
            ->assertStatus(403);

        // Without the rollback permission the action is forbidden.
        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.import.history.rollback', $ownImport->id))
            ->assertStatus(403);

        // Reading history requires the read permission.
        $this->actingAs($noPermissionUser, 'user')
            ->get(route('dashboard.products.import.history.index'))
            ->assertStatus(403);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.import.history.index'))
            ->assertOk()
            ->assertSee('own-import.xlsx')
            ->assertSee('other-import.xlsx');

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.import.history.show', $ownImport->id))
            ->assertOk()
            ->assertSee('No snapshot');
    }

    public function test_external_sync_import_can_be_rolled_back()
    {
        $admin = $this->makeAdmin();

        $vendorUser = User::create([
            'name'     => 'External Vendor',
            'username' => 'extvendor' . uniqid(),
            'email'    => 'extvendor' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
        ]);

        $vendor = Vendor::create([
            'user_id'     => $vendorUser->id,
            'name'        => 'External Vendor Store',
            'external_id' => '104',
            'status'      => Vendor::STATUS_ACTIVE,
        ]);

        $existing = Product::create([
            'vendor_id'   => $vendor->id,
            'sku'         => 'EXT-001',
            'title'       => 'External old title',
            'description' => 'External old description',
            'price'       => 10,
            'quantity'    => 1,
            'external_id' => 'EXT-ID-1',
            'external_sku' => 'EXT-001',
        ]);

        Queue::fake();
        Event::fake([ProductImportProgress::class]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'file_name' => 'external.xlsx',
            'rows'      => [
                [
                    'productid'        => 'EXT-ID-1',
                    'sku'              => 'EXT-001',
                    'name_en'          => 'External new title',
                    'description_en'   => 'External new description',
                    'price'            => '55',
                    'quantity'         => '4',
                    'productavail'     => 'Active',
                    'vendorproviderid' => '104',
                ],
                [
                    'productid'        => 'EXT-ID-2',
                    'sku'              => 'EXT-002',
                    'name_en'          => 'External created title',
                    'price'            => '20',
                    'quantity'         => '2',
                    'productavail'     => 'Active',
                    'vendorproviderid' => '104',
                ],
            ],
        ]);

        $response->assertOk();
        $importId = $response->json('import_id');

        $job = new ProcessProductImportChunk($importId);
        app()->call([$job, 'handle']);

        $import = ProductImport::findOrFail($importId);
        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(ProductImport::MODE_EXTERNAL, $import->mode);
        $this->assertSame(2, $import->changes()->count());
        $this->assertSame('External new title', $existing->fresh()->title);
        $this->assertDatabaseHas('products', ['external_id' => 'EXT-ID-2']);

        $rollback = $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.import.history.rollback', $import->id));

        $rollback->assertSessionHas('success');

        $this->assertSame('External old title', $existing->fresh()->title);
        $this->assertSame('External old description', $existing->fresh()->description);
        $this->assertEquals(10, $existing->fresh()->price);
        $this->assertDatabaseMissing('products', ['external_id' => 'EXT-ID-2']);
        $this->assertSame(ProductImport::ROLLBACK_ROLLED_BACK, $import->fresh()->rollback_status);
    }
}
