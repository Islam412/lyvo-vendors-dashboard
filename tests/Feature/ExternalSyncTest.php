<?php

namespace Tests\Feature;

use App\Jobs\ProcessProductImportChunk;
use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExternalSyncTest extends TestCase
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
        foreach (['vendors', 'products'] as $module) {
            foreach (['read', 'create', 'update', 'delete'] as $action) {
                Permission::firstOrCreate(
                    ['name' => $action . '-' . $module],
                    [
                        'display_name' => $action . ' ' . $module,
                        'description'  => $action . ' ' . $module,
                    ]
                );
            }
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

    private function makeVendorAccount(array $permissions = ['read-products', 'create-products'])
    {
        $this->ensurePermissions();

        $suffix = uniqid();

        $user = User::create([
            'name'     => 'Vendor User ' . $suffix,
            'username' => 'vendor' . $suffix . '@test.local',
            'email'    => 'vendor' . $suffix . '@test.local',
            'password' => Hash::make('password'),
        ]);

        Vendor::create([
            'user_id' => $user->id,
            'name'    => 'Vendor ' . $suffix,
            'status'  => Vendor::STATUS_ACTIVE,
        ]);

        $user->syncPermissions($permissions);

        return $user;
    }

    private function vendorRows(array $overrides = [])
    {
        return array_merge([
            'vendorid'    => 104,
            'vendorname' => 'H MD',
            'phone'       => '01001407481',
            'email'       => 'H MD@gmail.com',
            'address'     => 'Cairo',
            'Is_visible'  => 1,
        ], $overrides);
    }

    private function productRow(array $overrides = [])
    {
        return array_merge([
            'productid'        => '6af480ef3ed4b',
            'sku'              => 'MEDI1000',
            'name_en'          => 'Blood Glucose Meter Accu-Chek Instant',
            'name_ar'          => 'جهاز سكر اكوا تشيك انستنت',
            'description_en'   => 'Blood glucose meter description',
            'description_ar'   => 'وصف جهاز قياس السكر',
            'price'            => '500.00',
            'quantity'         => '10',
            'productavail'     => 'Active',
            'vendorproviderid' => '104',
            'refcollectionid'  => '129',
            'collectionname'   => 'Medical Supplies and Equipment',
            'MainImageLink'    => '',
        ], $overrides);
    }

    private function runProductImport($importId)
    {
        Queue::fake(); // swallow any follow-up dispatch while running chunks manually

        do {
            $job = new ProcessProductImportChunk($importId);
            app()->call([$job, 'handle']);
            $import = ProductImport::findOrFail($importId);
            $hasPending = ProductImportItem::where('product_import_id', $importId)
                ->where('status', ProductImportItem::STATUS_PENDING)
                ->exists();
        } while ($hasPending);

        return ProductImport::findOrFail($importId);
    }

    public function test_external_products_sync_stores_vendor_sku_for_products_of_the_other_system()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        $this->makeVendorAccount();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'file_name' => 'products.xlsx',
            'rows'      => [
                $this->productRow(['vendor_sku' => 'VENDOR-SKU-77']),
            ],
        ]);

        $response->assertOk();
        $this->runProductImport($response->json('import_id'));

        $product = Product::where('external_id', '6af480ef3ed4b')->firstOrFail();
        $this->assertSame('MEDI1000', $product->external_sku);
        $this->assertSame('VENDOR-SKU-77', $product->vendor_sku);

        // A later sync without the optional vendor_sku column keeps the stored value.
        $next = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'file_name' => 'products.xlsx',
            'rows'      => [
                $this->productRow(['name_en' => 'Updated from external system']),
            ],
        ]);

        $next->assertOk();
        $this->runProductImport($next->json('import_id'));

        $product->refresh();
        $this->assertSame('VENDOR-SKU-77', $product->vendor_sku);
        $this->assertSame('Updated from external system', $product->title);
    }

    public function test_sync_page_is_available_for_admins_and_blocked_for_vendors()
    {
        $admin = $this->makeAdmin();
        $vendorUser = $this->makeVendorAccount();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.sync.index'))
            ->assertOk()
            ->assertSee(trans('admin.External System Sync'));

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.sync.index'))
            ->assertStatus(403);

        $this->actingAs($vendorUser, 'user')
            ->postJson(route('dashboard.sync.products.start'), [
                'rows' => [$this->productRow()],
            ])
            ->assertStatus(403);
    }

    public function test_vendor_sync_stores_external_id_and_matches_by_it_on_resync()
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ]);

        $response->assertOk()->assertJson([
            'created' => 1,
            'updated' => 0,
            'failed'  => 0,
        ]);

        $vendor = Vendor::where('external_id', '104')->firstOrFail();
        $this->assertSame('H MD', $vendor->name);
        $this->assertSame('hmd@gmail.com', $vendor->user->email);

        // Re-sync with the same vendorid but changed email/name/status.
        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows([
                'vendorname' => 'H MD Updated',
                'phone'      => '01000000000',
                'email'      => 'new-hmd@gmail.com',
                'address'    => 'Alexandria',
                'Is_visible' => 0,
            ])],
        ]);

        $response->assertOk()->assertJson([
            'created' => 0,
            'updated' => 1,
            'failed'  => 0,
        ]);

        $this->assertSame(1, Vendor::count());
        $vendor->refresh();
        $this->assertSame('104', (string) $vendor->external_id);
        $this->assertSame('H MD Updated', $vendor->name);
        $this->assertSame('Alexandria', $vendor->description);
        $this->assertSame(Vendor::STATUS_SUSPENDED, $vendor->status);
        $this->assertSame($vendor->code, $vendor->fresh()->code);
    }

    public function test_vendor_sync_rejects_an_external_id_conflict()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $existing = Vendor::where('external_id', '104')->firstOrFail();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows([
                'vendorid'    => 999,
                'email'       => $existing->user->email,
            ])],
        ]);

        $response->assertOk()->assertJson([
            'created' => 0,
            'updated' => 0,
            'failed'  => 1,
        ]);

        $this->assertSame('104', (string) $existing->fresh()->external_id);
        $this->assertSame(1, Vendor::count());
    }

    public function test_external_products_sync_starts_queued_import_without_a_single_vendor()
    {
        Queue::fake();

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'file_name' => 'products.xlsx',
            'rows'      => [
                $this->productRow(),
                $this->productRow(['productid' => '6af480ef3ed4c', 'sku' => 'MEDI1001', 'name_en' => 'Second product']),
            ],
        ]);

        $response->assertOk()->assertJson([
            'status' => 'success',
            'total'  => 2,
        ]);

        $importId = $response->json('import_id');

        $this->assertDatabaseHas('product_imports', [
            'id'        => $importId,
            'vendor_id' => null,
            'mode'      => ProductImport::MODE_EXTERNAL,
            'user_id'   => $admin->id,
            'total_rows'=> 2,
            'file_name' => 'products.xlsx',
        ]);

        $items = ProductImportItem::where('product_import_id', $importId)->orderBy('row_number')->get();
        $this->assertCount(2, $items);
        $this->assertSame('6af480ef3ed4b', $items[0]->payload['productid']);

        Queue::assertPushed(ProcessProductImportChunk::class, function ($job) use ($importId) {
            return $job->importId === (int) $importId;
        });
    }

    public function test_external_products_chunk_imports_active_and_draft_then_updates_idempotently()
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

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $vendor = Vendor::where('external_id', '104')->firstOrFail();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow(['MainImageLink' => 'http://8.8.8.8/medi1000.png']),
                $this->productRow([
                    'productid'    => '6af480ef3ed4c',
                    'sku'          => 'MEDI1001',
                    'name_en'      => 'Draft product',
                    'name_ar'      => 'منتج مسودة',
                    'productavail' => 'Draft',
                    'price'        => '0.00',
                ]),
            ],
        ]);

        $import = $this->runProductImport($response->json('import_id'));

        $this->assertSame(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->created_count);
        $this->assertSame(0, $import->failed_count);

        $active = Product::where('external_id', '6af480ef3ed4b')->firstOrFail();
        $this->assertSame('MEDI1000', $active->sku);
        $this->assertSame('MEDI1000', $active->external_sku);
        $this->assertSame('Blood Glucose Meter Accu-Chek Instant', $active->title);
        $this->assertEquals(500, $active->price);
        $this->assertSame(10, $active->quantity);
        $this->assertSame(Product::STATUS_ACTIVE, $active->status);
        $this->assertSame($vendor->id, $active->vendor_id);
        $this->assertSame('جهاز سكر اكوا تشيك انستنت', $active->translationFor('ar')->title);
        $this->assertSame('وصف جهاز قياس السكر', $active->translationFor('ar')->description);

        // Taxonomy is deferred: no collection is attached or created.
        $this->assertCount(0, $active->collections);
        $this->assertSame(0, \App\Models\Collection::count());
        $this->assertSame(0, \App\Models\ParentCollection::count());

        $primary = $active->images()->where('is_primary', true)->first();
        $this->assertNotNull($primary);
        $this->assertSame('http://8.8.8.8/medi1000.png', $primary->source_url);

        $draft = Product::where('external_id', '6af480ef3ed4c')->firstOrFail();
        $this->assertSame(Product::STATUS_INACTIVE, $draft->status);
        $this->assertFalse($draft->isActive());
        $this->assertSame('منتج مسودة', $draft->translationFor('ar')->title);

        // Second sync updates the same rows without duplicating products.
        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'name_en'      => 'Blood Glucose Meter Updated',
                    'price'        => '650.00',
                    'quantity'     => '7',
                    'productavail' => 'Draft',
                    'MainImageLink'=> 'http://8.8.8.8/medi1000.png',
                ]),
                $this->productRow([
                    'productid'    => '6af480ef3ed4c',
                    'sku'          => 'MEDI1001',
                    'name_en'      => 'Draft product now active',
                    'productavail' => 'Active',
                    'price'        => '99.00',
                ]),
            ],
        ]);

        $import = $this->runProductImport($response->json('import_id'));

        $this->assertSame(0, $import->created_count);
        $this->assertSame(2, $import->updated_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(2, Product::count());

        $active->refresh();
        $this->assertSame('Blood Glucose Meter Updated', $active->title);
        $this->assertEquals(650, $active->price);
        $this->assertSame(7, $active->quantity);
        $this->assertSame(Product::STATUS_INACTIVE, $active->status);
        $this->assertSame('MEDI1000', $active->sku);

        $draft->refresh();
        $this->assertSame('Draft product now active', $draft->title);
        $this->assertSame(Product::STATUS_ACTIVE, $draft->status);
    }

    public function test_external_product_links_an_existing_product_by_sku()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk();

        $vendor = Vendor::where('external_id', '104')->firstOrFail();

        $legacy = Product::create([
            'vendor_id' => $vendor->id,
            'sku'       => 'MEDI1000',
            'title'     => 'Legacy product',
            'price'     => 10,
            'quantity'  => 1,
            'status'    => Product::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'name_en' => 'Linked by SKU',
                    'price'   => '123.00',
                ]),
            ],
        ]);

        $import = $this->runProductImport($response->json('import_id'));

        $this->assertSame(1, $import->updated_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(1, Product::count());

        $legacy->refresh();
        $this->assertSame('6af480ef3ed4b', $legacy->external_id);
        $this->assertSame('MEDI1000', $legacy->external_sku);
        $this->assertSame('Linked by SKU', $legacy->title);
        $this->assertEquals(123, $legacy->price);
    }

    public function test_external_products_validation_blocks_identifier_conflicts()
    {
        Queue::fake();

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk();

        $vendor = Vendor::where('external_id', '104')->firstOrFail();

        $legacy = Product::create([
            'vendor_id' => $vendor->id,
            'sku'       => 'MEDI1000',
            'title'     => 'Legacy product',
            'price'     => 10,
            'quantity'  => 1,
            'status'    => Product::STATUS_ACTIVE,
        ]);

        $other = Product::create([
            'vendor_id'   => $vendor->id,
            'sku'         => 'MEDI2000',
            'external_id' => 'linked-other',
            'external_sku'=> 'MEDI2000',
            'title'       => 'Linked elsewhere',
            'price'       => 20,
            'quantity'    => 2,
            'status'      => Product::STATUS_ACTIVE,
        ]);

        // Row 1 would link the legacy product by SKU, row 2 conflicts with $other.
        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'name_en' => 'Linked by SKU',
                    'price'   => '123.00',
                ]),
                $this->productRow([
                    'productid' => 'new-external-id',
                    'sku'       => 'MEDI2000',
                    'name_en'   => 'Conflicting product',
                ]),
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['rows.1']);
        $errors = $response->json('errors');
        $this->assertStringContainsString('conflict', strtolower(implode(' ', $errors['rows.1'])));

        // Whole import aborted: nothing queued, nothing written, even the valid row.
        $this->assertSame(0, ProductImport::count());
        $this->assertSame(0, ProductImportItem::count());
        Queue::assertNothingPushed();

        $legacy->refresh();
        $this->assertNull($legacy->external_id);
        $this->assertSame('Legacy product', $legacy->title);

        $other->refresh();
        $this->assertSame('linked-other', $other->external_id);
        $this->assertSame('Linked elsewhere', $other->title);

        // external_id points to one product while the SKU points to another product.
        Product::create([
            'vendor_id'   => $vendor->id,
            'sku'         => 'SKU-A',
            'external_id' => 'ext-a',
            'external_sku'=> 'SKU-A',
            'title'       => 'Product A',
            'price'       => 10,
            'quantity'    => 1,
            'status'      => Product::STATUS_ACTIVE,
        ]);

        Product::create([
            'vendor_id'   => $vendor->id,
            'sku'         => 'SKU-B',
            'external_id' => 'ext-b',
            'external_sku'=> 'SKU-B',
            'title'       => 'Product B',
            'price'       => 10,
            'quantity'    => 1,
            'status'      => Product::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'productid' => 'ext-a',
                    'sku'       => 'SKU-B',
                    'name_en'   => 'Mismatched identifiers',
                ]),
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['rows.0']);
        $errors = $response->json('errors');
        $this->assertStringContainsString('SKU is linked to another product', $errors['rows.0'][0]);
        $this->assertSame(0, ProductImport::count());
        Queue::assertNothingPushed();
    }

    public function test_vendor_sync_aborts_whole_operation_when_any_email_is_invalid()
    {
        $admin = $this->makeAdmin();

        $rows = [
            $this->vendorRows(),
            $this->vendorRows(['vendorid' => 15, 'vendorname' => 'DeebDeeb', 'email' => 'DeebDeeb']),
            $this->vendorRows(['vendorid' => 27, 'vendorname' => 'Lyvo', 'email' => 'Lyvo.gmail.com']),
            $this->vendorRows(['vendorid' => 40, 'vendorname' => 'No Email', 'email' => '']),
        ];

        $preview = $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.vendors.preview'), ['rows' => $rows]);

        $preview->assertStatus(422)
            ->assertJsonValidationErrors(['rows.1', 'rows.2', 'rows.3']);

        $import = $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.vendors.import'), ['rows' => $rows]);

        $import->assertStatus(422)
            ->assertJsonValidationErrors(['rows.1', 'rows.2', 'rows.3']);

        // Nothing was written, even the valid first row.
        $this->assertSame(0, Vendor::count());
        $this->assertSame(1, User::count());

        // Fixing the emails lets the same batch go through.
        $rows[1]['email'] = 'deeb@example.com';
        $rows[2]['email'] = 'lyvo@gmail.com';
        $rows[3]['email'] = 'noemail@example.com';

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.vendors.import'), ['rows' => $rows])
            ->assertOk()
            ->assertJson([
                'created' => 4,
                'updated' => 0,
                'failed'  => 0,
            ]);
    }

    public function test_external_product_description_stores_raw_html_and_renders_sanitized_html()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $raw = '<p>Hello <strong>World</strong></p>'
            . '<script>alert("xss")</script>'
            . '<a href="javascript:alert(1)" onclick="evil-click()">bad link</a>'
            . '<a href="https://example.com" target="_blank" onclick="evil-good()">good link</a>'
            . '<img src="https://example.com/pic.png" onerror="evil-img()">';

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [$this->productRow(['description_en' => $raw])],
        ]);

        $import = $this->runProductImport($response->json('import_id'));

        $this->assertSame(1, $import->created_count);
        $this->assertSame(0, $import->failed_count);

        $product = Product::where('external_id', '6af480ef3ed4b')->firstOrFail();
        $this->assertSame($raw, $product->description);

        $show = $this->actingAs($admin, 'user')->get(route('dashboard.products.show', $product->id));
        $show->assertOk();
        $show->assertSee('<strong>World</strong>', false);
        $show->assertSee('href="https://example.com"', false);
        $show->assertSee('rel="noopener noreferrer nofollow"', false);
        $show->assertSee('src="https://example.com/pic.png"', false);
        $show->assertDontSee('alert("xss")', false);
        $show->assertDontSee('javascript:alert(1)', false);
        $show->assertDontSee('evil-click()', false);
        $show->assertDontSee('evil-good()', false);
        $show->assertDontSee('evil-img()', false);

        $index = $this->actingAs($admin, 'user')->get(route('dashboard.products.index'));
        $index->assertOk();
        $index->assertSee('Hello World');
        $index->assertDontSee('&lt;strong&gt;World&lt;/strong&gt;', false);
    }

    public function test_external_products_preflight_validation_aborts_the_whole_import_with_all_errors()
    {
        Queue::fake();

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $rows = [
            $this->productRow(), // row 2 valid
            $this->productRow(['productid' => 'bad-price', 'sku' => 'MEDI5001', 'price' => 'abc']), // row 3
            $this->productRow(['productid' => 'bad-qty', 'sku' => 'MEDI5002', 'quantity' => '1.5']), // row 4
            $this->productRow(['productid' => 'bad-status', 'sku' => 'MEDI5003', 'productavail' => 'Pending']), // row 5
            $this->productRow(['productid' => 'bad-vendor', 'sku' => 'MEDI5004', 'vendorproviderid' => '999']), // row 6
            $this->productRow(['productid' => 'dup-sku', 'sku' => 'MEDI1000']), // row 7 duplicate sku
            $this->productRow(['productid' => '6af480ef3ed4b', 'sku' => 'MEDI5007']), // row 8 duplicate productid
            $this->productRow([ // row 9 missing required values
                'productid'        => 'bad-fields',
                'sku'              => '',
                'name_en'          => '',
                'price'            => '',
                'quantity'         => '',
                'productavail'     => '',
                'vendorproviderid' => '',
            ]),
        ];

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => $rows,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors([
            'rows.1', 'rows.2', 'rows.3', 'rows.4', 'rows.5', 'rows.6', 'rows.7',
        ]);

        $errors = $response->json('errors');

        $this->assertStringContainsString('price', strtolower(implode(' ', $errors['rows.1'])));
        $this->assertStringContainsString('quantity', strtolower(implode(' ', $errors['rows.2'])));
        $this->assertStringContainsString('productavail', strtolower(implode(' ', $errors['rows.3'])));
        $this->assertStringContainsString('999', implode(' ', $errors['rows.4']));
        $this->assertStringContainsString('duplicate', strtolower(implode(' ', $errors['rows.5'])));
        $this->assertStringContainsString('MEDI1000', implode(' ', $errors['rows.5']));
        $this->assertStringContainsString('productid', strtolower(implode(' ', $errors['rows.6'])));
        $this->assertStringContainsString('sku', strtolower(implode(' ', $errors['rows.7'])));
        $this->assertStringContainsString('name_en', strtolower(implode(' ', $errors['rows.7'])));
        $this->assertStringContainsString('vendorproviderid', strtolower(implode(' ', $errors['rows.7'])));

        $this->assertArrayNotHasKey('rows.0', $errors);

        // Whole import aborted: no import record, no items, no queue job, no products.
        $this->assertSame(0, ProductImport::count());
        $this->assertSame(0, ProductImportItem::count());
        $this->assertSame(0, Product::count());
        Queue::assertNothingPushed();
    }

    public function test_external_products_preflight_validation_reports_missing_required_columns()
    {
        Queue::fake();

        $admin = $this->makeAdmin();
        $row = $this->productRow();
        unset($row['price'], $row['sku']);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [$row],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['file']);

        $errors = implode(' ', $response->json('errors.file'));
        $this->assertStringContainsString('price', strtolower($errors));
        $this->assertStringContainsString('sku', strtolower($errors));

        $this->assertSame(0, ProductImport::count());
        Queue::assertNothingPushed();
    }

    public function test_external_products_preflight_validation_allows_missing_optional_data_and_zero_price()
    {
        Queue::fake();

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk()->assertJson(['created' => 1]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'name_ar'        => '',
                    'description_en' => '',
                    'description_ar' => '',
                    'MainImageLink'  => '',
                    'productavail'   => 'Draft',
                    'price'          => '0.00',
                    'quantity'       => '0',
                ]),
            ],
        ]);

        $response->assertOk()->assertJson([
            'status' => 'success',
            'total'  => 1,
        ]);

        $this->assertSame(1, ProductImport::count());
        Queue::assertPushed(ProcessProductImportChunk::class);
    }

    public function test_external_products_link_imported_leaf_collection_and_warn_when_reference_is_missing()
    {
        $admin = $this->makeAdmin();

        $category = Category::create([
            'status'        => 1,
            'external_id'   => '23',
            'external_nuid' => 'cat-nuid-23',
            'en'            => ['name' => 'Home And Appliances'],
            'ar'            => ['name' => 'المنزل والأجهزة'],
        ]);

        $parentCollection = ParentCollection::create([
            'category_id'   => $category->id,
            'status'        => 1,
            'external_id'   => 'FURNITURE',
            'external_nuid' => 'pc-nuid-furniture',
            'en'            => ['name' => 'Furniture'],
            'ar'            => ['name' => 'الأثاث'],
        ]);

        $leaf = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'        => 1,
            'external_id'   => '129',
            'external_nuid' => 'col-nuid-129',
            'en'            => ['name' => 'Mattresses'],
            'ar'            => ['name' => 'المراتب'],
        ]);

        $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.vendors.import'), [
            'rows' => [$this->vendorRows()],
        ])->assertOk();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [
                $this->productRow([
                    'productid'       => '6af480ef3ed4b',
                    'sku'             => 'MEDI1000',
                    'refcollectionid' => '129',
                    'collectionname'  => 'Name That Must Be Ignored',
                ]),
                $this->productRow([
                    'productid'       => '6af480ef3ed4c',
                    'sku'             => 'MEDI1001',
                    'name_en'         => 'Unknown collection product',
                    'refcollectionid' => '999',
                    'collectionname'  => 'Does Not Exist',
                ]),
            ],
        ]);

        $import = $this->runProductImport($response->json('import_id'));

        $this->assertSame(2, $import->created_count);
        $this->assertSame(0, $import->failed_count);
        $this->assertSame(1, $import->warning_count);
        $this->assertSame(1, Collection::count());

        $linked = Product::where('external_id', '6af480ef3ed4b')->firstOrFail();
        $this->assertSame('129', $linked->external_collection_id);
        $this->assertSame(
            [$leaf->id],
            $linked->collections()->pluck('collections.id')->all()
        );

        $unlinked = Product::where('external_id', '6af480ef3ed4c')->firstOrFail();
        $this->assertSame('999', $unlinked->external_collection_id);
        $this->assertCount(0, $unlinked->collections);

        $warningItem = ProductImportItem::where('product_import_id', $import->id)
            ->where('row_number', 3)
            ->firstOrFail();
        $this->assertNotEmpty($warningItem->warnings);
        $this->assertStringContainsString('999', $warningItem->warnings[0]['message']);
    }

    public function test_external_product_validation_blocks_when_the_vendor_is_not_synced()
    {
        Queue::fake();

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.sync.products.start'), [
            'rows' => [$this->productRow(['vendorproviderid' => '999'])],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['rows.0']);

        $errors = $response->json('errors');
        $this->assertStringContainsString('999', implode(' ', $errors['rows.0']));

        $this->assertSame(0, ProductImport::count());
        $this->assertSame(0, Product::count());
        Queue::assertNothingPushed();
    }
}
