<?php

namespace Tests\Feature;

use App\Jobs\ProcessProductImportChunk;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductExternalUploadTest extends TestCase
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

    private function makeAdmin(array $permissions = null)
    {
        $this->ensurePermissions();

        $suffix = uniqid();

        $admin = User::create([
            'name'     => 'Admin ' . $suffix,
            'username' => 'admin' . $suffix,
            'email'    => 'admin' . $suffix . '@test.local',
            'password' => Hash::make('password'),
            'super'    => 1,
        ]);

        if ($permissions !== null) {
            $admin->super = 0;
            $admin->save();
            $admin->syncPermissions($permissions);
        }

        return $admin;
    }

    private function makeVendorAccount(array $permissions = ['read-products', 'create-products', 'update-products'])
    {
        $this->ensurePermissions();

        $suffix = uniqid();

        $user = User::create([
            'name'     => 'Vendor User ' . $suffix,
            'username' => 'vendor' . $suffix,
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
            'sku'         => 'SKU-' . strtoupper(uniqid()),
            'title'       => 'Product ' . uniqid(),
            'description' => 'A product description',
            'price'       => 99.99,
            'quantity'    => 10,
            'status'      => Product::STATUS_ACTIVE,
        ], $attributes));
    }

    private function updatePayload(Product $product, array $overrides = [])
    {
        return array_merge([
            'sku'         => $product->sku,
            'title'       => $product->title,
            'description' => $product->description,
            'price'       => $product->price,
            'quantity'    => $product->quantity,
            'status'      => $product->status,
        ], $overrides);
    }

    private function runImport($importId)
    {
        Queue::fake();

        do {
            $job = new ProcessProductImportChunk($importId);
            app()->call([$job, 'handle']);
            $hasPending = ProductImportItem::where('product_import_id', $importId)
                ->where('status', ProductImportItem::STATUS_PENDING)
                ->exists();
        } while ($hasPending);

        return ProductImport::findOrFail($importId);
    }

    private function readSheetXml($content)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmp, $content);

        $zip = new \ZipArchive();
        $zip->open($tmp);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmp);

        return (string) $xml;
    }

    public function test_vendor_created_product_is_flagged_as_new_and_admin_created_is_not()
    {
        Storage::fake('public');

        $admin = $this->makeAdmin();
        [$vendorUser, $vendor] = $this->makeVendorAccount(['read-products', 'create-products']);

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.store'), [
                'sku'      => 'NEW-001',
                'title'    => 'Vendor new product',
                'price'    => 12,
                'quantity' => 4,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'NEW-001')->firstOrFail();
        $this->assertTrue($product->isPendingExternalUploadCreate());
        $this->assertNotNull($product->external_upload_requested_at);

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id' => $vendor->id,
                'sku'       => 'ADMIN-001',
                'title'     => 'Admin product',
                'price'     => 12,
                'quantity'  => 4,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $adminProduct = Product::where('sku', 'ADMIN-001')->firstOrFail();
        $this->assertFalse($adminProduct->isPendingExternalUpload());
        $this->assertNull($adminProduct->external_upload_status);
    }

    public function test_vendor_edit_flags_real_changes_and_ignores_no_op_updates()
    {
        Storage::fake('public');

        [$vendorUser, $vendor] = $this->makeVendorAccount();
        $product = $this->makeProduct($vendor, [
            'external_id' => 'ext-100',
            'sku'         => 'EDIT-001',
            'title'       => 'Original title',
            'price'       => 20,
            'quantity'    => 5,
        ]);

        // Saving identical values must not flag the product.
        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.update', $product->id), $this->updatePayload($product))
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertFalse($product->isPendingExternalUpload());

        // Changing price and the Arabic title flags it as an edit.
        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.update', $product->id), $this->updatePayload($product, [
                'price'          => 25,
                'title_ar'       => 'عنوان عربي',
                'description_ar' => 'وصف عربي',
            ]))
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertTrue($product->isPendingExternalUploadUpdate());
        $this->assertContains('price', $product->external_upload_changes);
        $this->assertContains('title_ar', $product->external_upload_changes);
        $this->assertContains('description_ar', $product->external_upload_changes);
        $this->assertNotContains('quantity', $product->external_upload_changes);

        // A later no-op save keeps the pending state untouched.
        $requestedAt = $product->external_upload_requested_at;
        $this->travel(5)->minutes();

        $product->refresh();
        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.update', $product->id), $this->updatePayload($product, [
                'title_ar'       => 'عنوان عربي',
                'description_ar' => 'وصف عربي',
            ]))
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertTrue($product->isPendingExternalUploadUpdate());
        $this->assertEquals($requestedAt, $product->external_upload_requested_at);
    }

    public function test_vendor_created_product_stays_a_create_after_edits_until_marked_uploaded()
    {
        Storage::fake('public');

        $admin = $this->makeAdmin();
        [$vendorUser] = $this->makeVendorAccount();

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.store'), [
                'sku'      => 'NEW-EDIT-001',
                'title'    => 'New product',
                'price'    => 10,
                'quantity' => 2,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'NEW-EDIT-001')->firstOrFail();

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.update', $product->id), $this->updatePayload($product, [
                'price' => 15,
                'title' => 'New product updated',
            ]))
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertTrue($product->isPendingExternalUploadCreate());

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.external-upload.complete'), ['ids' => [$product->id]])
            ->assertRedirect();

        $product->refresh();
        $this->assertFalse($product->isPendingExternalUpload());
        $this->assertSame($admin->id, (int) $product->external_upload_completed_by);
        $this->assertNotNull($product->external_upload_completed_at);

        // Editing again after completion becomes an update request.
        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.update', $product->id), $this->updatePayload($product, [
                'price' => 18,
            ]))
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertTrue($product->isPendingExternalUploadUpdate());
        $this->assertContains('price', $product->external_upload_changes);
        $this->assertNull($product->external_upload_completed_at);
    }

    public function test_vendor_standard_import_marks_created_and_changed_products()
    {
        Storage::fake('public');

        [$vendorUser, $vendor] = $this->makeVendorAccount();

        $existing = $this->makeProduct($vendor, [
            'external_id' => 'ext-existing',
            'sku'         => 'IMP-OLD',
            'title'       => 'Old imported',
            'price'       => 10,
        ]);

        $this->makeProduct($vendor, [
            'external_id' => 'ext-unchanged',
            'sku'         => 'IMP-SAME',
            'title'       => 'Same imported',
            'description' => null,
            'price'       => 30,
            'quantity'    => 3,
        ]);

        $this->actingAs($vendorUser, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'rows' => [
                    ['sku' => 'IMP-NEW', 'title' => 'Brand new row', 'price' => 15, 'quantity' => 2],
                    ['sku' => 'IMP-OLD', 'title' => 'Old imported', 'price' => 12, 'quantity' => 10],
                    ['sku' => 'IMP-SAME', 'title' => 'Same imported', 'price' => 30, 'quantity' => 3],
                ],
            ])
            ->assertOk();

        $newProduct = Product::where('sku', 'IMP-NEW')->firstOrFail();
        $existing->refresh();
        $same = Product::where('sku', 'IMP-SAME')->firstOrFail();

        $this->assertTrue($newProduct->isPendingExternalUploadCreate());
        $this->assertTrue($existing->isPendingExternalUploadUpdate());
        $this->assertContains('price', $existing->external_upload_changes);
        $this->assertFalse($same->isPendingExternalUpload());
    }

    public function test_queued_vendor_import_flags_products_too()
    {
        Storage::fake('public');
        Queue::fake();

        [$vendorUser, $vendor] = $this->makeVendorAccount();

        $existing = $this->makeProduct($vendor, [
            'external_id' => 'ext-q',
            'sku'         => 'Q-001',
            'title'       => 'Queued old',
            'price'       => 10,
        ]);

        $response = $this->actingAs($vendorUser, 'user')
            ->postJson(route('dashboard.products.import.start'), [
                'rows' => [
                    ['sku' => 'Q-002', 'title' => 'Queued new', 'price' => 20, 'quantity' => 1],
                    ['sku' => 'Q-001', 'title' => 'Queued old', 'price' => 11, 'quantity' => 10],
                ],
            ])
            ->assertOk();

        $this->runImport($response->json('import_id'));

        $this->assertTrue(Product::where('sku', 'Q-002')->firstOrFail()->isPendingExternalUploadCreate());

        $existing->refresh();
        $this->assertTrue($existing->isPendingExternalUploadUpdate());
        $this->assertContains('price', $existing->external_upload_changes);
    }

    public function test_vendor_image_upload_flags_the_product_as_edited()
    {
        Storage::fake('public');

        [$vendorUser, $vendor] = $this->makeVendorAccount(['read-products', 'create-products']);
        $product = $this->makeProduct($vendor, [
            'external_id' => 'ext-img',
            'sku'         => 'IMG-001',
        ]);

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.images.store'), [
                'images' => [
                    UploadedFile::fake()->image('IMG-001.jpg', 20, 20),
                ],
            ])
            ->assertOk()
            ->assertJson(['uploaded' => 1, 'failed' => 0]);

        $product->refresh();
        $this->assertTrue($product->isPendingExternalUploadUpdate());
        $this->assertSame(['images'], $product->external_upload_changes);
    }

    public function test_inbound_external_sync_clears_pending_upload()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendorAccount();
        $vendor->external_id = '104';
        $vendor->save();

        $product = $this->makeProduct($vendor, [
            'sku'   => 'MEDI1000',
            'title' => 'Vendor edited title',
        ]);

        $product->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => Product::EXTERNAL_UPLOAD_ACTION_CREATE,
            'external_upload_requested_at' => now(),
        ])->save();

        $response = $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.products.start'), [
                'rows' => [[
                    'productid'        => '6af480ef3ed4b',
                    'sku'              => 'MEDI1000',
                    'name_en'          => 'External title',
                    'name_ar'          => 'عنوان خارجي',
                    'description_en'   => 'External description',
                    'description_ar'   => 'وصف خارجي',
                    'price'            => '500.00',
                    'quantity'         => '10',
                    'productavail'     => 'Active',
                    'vendorproviderid' => '104',
                    'refcollectionid'  => '',
                    'collectionname'   => '',
                    'MainImageLink'    => '',
                ]],
            ])
            ->assertOk();

        $this->runImport($response->json('import_id'));

        $product->refresh();
        $this->assertFalse($product->isPendingExternalUpload());
        $this->assertNull($product->external_upload_status);
        $this->assertNull($product->external_upload_action);
        $this->assertSame($admin->id, (int) $product->external_upload_completed_by);
        $this->assertSame('6af480ef3ed4b', $product->external_id);
    }

    public function test_admin_can_mark_selected_products_uploaded_but_vendor_and_reader_cannot()
    {
        [$vendorUser, $vendor] = $this->makeVendorAccount();
        $pending = $this->makeProduct($vendor);
        $pending->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => Product::EXTERNAL_UPLOAD_ACTION_UPDATE,
            'external_upload_changes'      => ['price'],
            'external_upload_requested_at' => now(),
        ])->save();

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.products.external-upload.complete'), ['ids' => [$pending->id]])
            ->assertStatus(403);

        $this->assertTrue($pending->fresh()->isPendingExternalUpload());

        $reader = $this->makeAdmin(['read-products']);

        $this->actingAs($reader, 'user')
            ->get(route('dashboard.products.external-upload.export'))
            ->assertOk();

        $this->actingAs($reader, 'user')
            ->post(route('dashboard.products.external-upload.complete'), ['ids' => [$pending->id]])
            ->assertStatus(403);

        $this->assertTrue($pending->fresh()->isPendingExternalUpload());
    }

    public function test_index_filter_shows_only_matching_products_and_counts()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendorAccount();

        $newProduct = $this->makeProduct($vendor, ['title' => 'Pending new product', 'sku' => 'FLT-1']);
        $newProduct->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => Product::EXTERNAL_UPLOAD_ACTION_CREATE,
            'external_upload_requested_at' => now(),
        ])->save();

        $editedProduct = $this->makeProduct($vendor, ['title' => 'Pending edited product', 'sku' => 'FLT-2']);
        $editedProduct->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => Product::EXTERNAL_UPLOAD_ACTION_UPDATE,
            'external_upload_changes'      => ['price', 'title'],
            'external_upload_requested_at' => now(),
        ])->save();

        $normalProduct = $this->makeProduct($vendor, ['title' => 'Normal product', 'sku' => 'FLT-3']);

        $response = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.index', ['external_upload' => 'create']));

        $response->assertOk()
            ->assertSee('Pending new product')
            ->assertDontSee('Pending edited product')
            ->assertDontSee('Normal product');

        $stats = $response->viewData('stats');
        $this->assertSame(2, $stats['pending_upload']);
        $this->assertSame(1, $stats['pending_create']);
        $this->assertSame(1, $stats['pending_update']);

        $editedResponse = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.index', ['external_upload' => 'update']));

        $editedResponse->assertOk()
            ->assertSee('Pending edited product')
            ->assertDontSee('Pending new product')
            ->assertDontSee('Normal product');

        $show = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.show', $editedProduct->id));

        $show->assertOk()
            ->assertSee(trans('admin.Needs external upload'))
            ->assertSee(trans('admin.Edited product'))
            ->assertSee(trans('admin.Price'))
            ->assertSee(trans('admin.Title'));
    }

    public function test_export_builds_external_template_rows_for_pending_and_selected_products()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendorAccount();
        $vendor->external_id = '104';
        $vendor->save();

        $pending = $this->makeProduct($vendor, [
            'external_id'             => 'ext-export',
            'external_sku'            => 'EXT-SKU-1',
            'sku'                     => 'LOCAL-SKU-1',
            'title'                   => 'Export pending product',
            'description'             => 'Export description',
            'price'                   => 42.5,
            'quantity'                => 7,
            'external_collection_id'  => '129',
        ]);
        $pending->forceFill([
            'external_upload_status'       => Product::EXTERNAL_UPLOAD_PENDING,
            'external_upload_action'       => Product::EXTERNAL_UPLOAD_ACTION_UPDATE,
            'external_upload_requested_at' => now(),
        ])->save();

        $normal = $this->makeProduct($vendor, [
            'sku'   => 'LOCAL-SKU-2',
            'title' => 'Normal product not pending',
        ]);

        $response = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.external-upload.export'));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('external_upload_', (string) $response->headers->get('Content-Disposition'));

        $sheet = $this->readSheetXml($response->getContent());
        $this->assertStringContainsString('Export pending product', $sheet);
        $this->assertStringContainsString('EXT-SKU-1', $sheet);
        $this->assertStringContainsString('LOCAL-SKU-1', $sheet);
        $this->assertStringContainsString('vendor_sku', $sheet);
        $this->assertStringContainsString('ext-export', $sheet);
        $this->assertStringContainsString('<v>42.5</v>', $sheet);
        $this->assertStringContainsString('129', $sheet);
        $this->assertStringNotContainsString('Normal product not pending', $sheet);

        // Explicit selection can export any product regardless of pending state.
        $selected = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.external-upload.export', ['ids' => (string) $normal->id]));

        $selected->assertOk();
        $selectedSheet = $this->readSheetXml($selected->getContent());
        $this->assertStringContainsString('Normal product not pending', $selectedSheet);
        $this->assertStringNotContainsString('Export pending product', $selectedSheet);

        // A vendor export is limited to that vendor's products.
        $otherVendorUser = $this->makeVendorAccount()[0];
        $this->actingAs($otherVendorUser, 'user')
            ->get(route('dashboard.products.external-upload.export', ['ids' => (string) $pending->id]))
            ->assertOk()
            ->assertDontSee('Export pending product');
    }

    public function test_export_vendor_sku_for_external_system_and_locally_created_products()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendorAccount();

        $synced = $this->makeProduct($vendor, [
            'external_id'  => 'main-product-1',
            'external_sku' => 'MAIN-SKU-1',
            'sku'          => 'VENDOR-SKU-1',
            'vendor_sku'   => 'VENDOR-SKU-1',
            'title'        => 'Synced product with vendor sku',
        ]);

        $local = $this->makeProduct($vendor, [
            'sku'        => 'LOCAL-ONLY-SKU',
            'vendor_sku' => 'LOCAL-ONLY-SKU',
            'title'      => 'Locally created product',
        ]);

        $response = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.external-upload.export', [
                'ids' => $synced->id . ',' . $local->id,
            ]));

        $response->assertOk();
        $sheet = $this->readSheetXml($response->getContent());

        $this->assertStringContainsString('vendor_sku', $sheet);
        $this->assertStringContainsString('MAIN-SKU-1', $sheet);
        $this->assertStringContainsString('VENDOR-SKU-1', $sheet);
        $this->assertStringContainsString('LOCAL-ONLY-SKU', $sheet);
    }
}
