<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportTest extends TestCase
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

    public function test_admin_can_import_new_and_update_existing_products()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        // Legacy product without a SKU: it is matched by title and receives the SKU from the file.
        $existing = $this->makeProduct($vendor, [
            'title'    => 'Existing product',
            'price'    => 10,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                [
                    'sku'         => 'NEW-001',
                    'title'       => 'New product',
                    'description' => 'Fresh description',
                    'price'       => '15.50',
                    'quantity'    => '3',
                    'image_url'   => '',
                ],
                [
                    'sku'         => 'EXIST-001',
                    'title'       => 'Existing product',
                    'description' => 'Updated description',
                    'price'       => '20',
                    'quantity'    => '7',
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'status'  => 'success',
                'total'   => 2,
                'created' => 1,
                'updated' => 1,
                'failed'  => 0,
            ]);

        $this->assertDatabaseHas('products', [
            'vendor_id' => $vendor->id,
            'sku'       => 'NEW-001',
            'title'     => 'New product',
            'price'     => 15.5,
            'quantity'  => 3,
            'created_by'=> $admin->id,
        ]);

        $existing->refresh();

        $this->assertSame('EXIST-001', $existing->sku);
        $this->assertSame('Updated description', $existing->description);
        $this->assertEquals(20, $existing->price);
        $this->assertSame(7, $existing->quantity);
    }

    public function test_import_requires_a_sku_per_row()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                ['title' => 'No SKU product', 'price' => '10', 'quantity' => '1'],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'created' => 0,
                'updated' => 0,
                'failed'  => 1,
            ]);

        $this->assertDatabaseMissing('products', [
            'vendor_id' => $vendor->id,
            'title'     => 'No SKU product',
        ]);
    }

    public function test_import_reports_invalid_rows_but_still_imports_valid_ones()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                [
                    'sku'      => 'VALID-001',
                    'title'    => 'Valid product',
                    'price'    => '5',
                    'quantity' => '2',
                ],
                [
                    'sku'      => 'BAD-001',
                    'title'    => '',
                    'price'    => '10',
                    'quantity' => '1',
                ],
                [
                    'sku'      => 'BAD-002',
                    'title'    => 'Missing price',
                    'price'    => '',
                    'quantity' => '1',
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'status'  => 'success',
                'total'   => 3,
                'created' => 1,
                'failed'  => 2,
            ]);

        $this->assertCount(2, $response->json('errors'));
        $this->assertDatabaseHas('products', [
            'vendor_id' => $vendor->id,
            'sku'       => 'VALID-001',
            'title'     => 'Valid product',
        ]);
    }

    public function test_duplicate_rows_in_the_same_file_are_merged_into_one_product()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                ['sku' => 'DUP-001', 'title' => 'Duplicated product', 'price' => 10, 'quantity' => 1],
                ['sku' => 'dup-001', 'title' => 'Duplicated product updated', 'price' => 25, 'quantity' => 8],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'created' => 1,
                'updated' => 1,
                'failed'  => 0,
            ]);

        $this->assertSame(1, Product::where('vendor_id', $vendor->id)->count());

        $product = Product::where('vendor_id', $vendor->id)->firstOrFail();
        $this->assertSame('DUP-001', $product->sku);
        $this->assertEquals(25, $product->price);
        $this->assertSame(8, $product->quantity);
    }

    public function test_admin_import_requires_a_vendor()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'rows' => [
                    ['sku' => 'NO-VENDOR', 'title' => 'No vendor', 'price' => 10, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('vendor_id');
    }

    public function test_vendor_import_forces_own_vendor_and_cannot_update_without_permission()
    {
        [$user, $vendor] = $this->makeVendor(['read-products', 'create-products']);
        [, $otherVendor] = $this->makeVendor();

        $existing = $this->makeProduct($vendor, ['title' => 'Vendor existing']);

        $response = $this->actingAs($user, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $otherVendor->id,
            'rows'      => [
                ['sku' => 'VNEW-001', 'title' => 'Vendor new', 'price' => 12, 'quantity' => 4],
                ['sku' => 'VEXIST-001', 'title' => 'Vendor existing', 'price' => 50, 'quantity' => 9],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'created' => 1,
                'updated' => 0,
                'failed'  => 1,
            ]);

        $this->assertDatabaseHas('products', [
            'vendor_id' => $vendor->id,
            'sku'       => 'VNEW-001',
            'title'     => 'Vendor new',
        ]);

        $this->assertDatabaseMissing('products', [
            'vendor_id' => $otherVendor->id,
            'title'     => 'Vendor new',
        ]);

        $existing->refresh();
        $this->assertEquals(99.99, $existing->price);
    }

    public function test_vendor_can_update_existing_product_with_update_permission()
    {
        [$user, $vendor] = $this->makeVendor(['read-products', 'create-products', 'update-products']);
        $existing = $this->makeProduct($vendor, ['title' => 'Updatable product']);

        $this->actingAs($user, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'rows' => [
                    ['sku' => 'UPD-001', 'title' => 'Updatable product', 'price' => 33, 'quantity' => 6],
                ],
            ])
            ->assertOk()
            ->assertJson([
                'created' => 0,
                'updated' => 1,
                'failed'  => 0,
            ]);

        $existing->refresh();

        $this->assertSame('UPD-001', $existing->sku);
        $this->assertEquals(33, $existing->price);
        $this->assertSame(6, $existing->quantity);
    }

    public function test_image_url_is_downloaded_and_saved_as_primary_image()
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
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'sku'       => 'IMG-001',
                        'title'     => 'Product with image',
                        'price'     => 10,
                        'quantity'  => 1,
                        'image_url' => 'http://8.8.8.8/logo.png',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson([
                'created'  => 1,
                'failed'   => 0,
            ]);

        $product = Product::where('sku', 'IMG-001')->firstOrFail();
        $primary = $product->images()->where('is_primary', true)->first();

        $this->assertNotNull($primary);
        $this->assertSame('http://8.8.8.8/logo.png', $primary->source_url);
        $this->assertSame('products/IMG-001.png', $primary->path);
        $this->assertSame($primary->path, $product->image);
        Storage::disk('public')->assertExists($primary->path);
    }

    public function test_images_are_attached_to_products_by_sku()
    {
        Storage::fake('public');

        [$user, $vendor] = $this->makeVendor(['read-products', 'create-products']);

        $product = $this->makeProduct($vendor, [
            'sku'   => 'ABC-100',
            'title' => 'SKU product',
        ]);

        $response = $this->actingAs($user, 'user')
            ->post(route('dashboard.products.images.store'), [
                'images' => [
                    UploadedFile::fake()->image('ABC-100.jpg', 20, 20),
                    UploadedFile::fake()->image('abc-100_1.jpg', 20, 20),
                    UploadedFile::fake()->image('ABC-100_2.jpg', 20, 20),
                ],
            ]);

        $response->assertOk()
            ->assertJson([
                'status'   => 'success',
                'total'    => 3,
                'uploaded' => 3,
                'failed'   => 0,
            ]);

        $product->refresh();

        $this->assertSame(3, $product->images()->count());
        $this->assertSame('ABC-100.jpg', $product->images()->first()->original_name);
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        $this->assertSame(
            ['products/ABC-100.jpg', 'products/ABC-100_1.jpg', 'products/ABC-100_2.jpg'],
            $product->images()->orderBy('sort_order')->pluck('path')->all()
        );

        $primary = $product->images()->where('is_primary', true)->first();
        $this->assertSame($primary->path, $product->image);
        Storage::disk('public')->assertExists($primary->path);
    }

    public function test_image_upload_reports_files_that_do_not_match_a_sku()
    {
        Storage::fake('public');

        [$user, $vendor] = $this->makeVendor(['read-products', 'create-products']);
        $this->makeProduct($vendor, ['sku' => 'REAL-001']);

        $response = $this->actingAs($user, 'user')
            ->post(route('dashboard.products.images.store'), [
                'images' => [
                    UploadedFile::fake()->image('UNKNOWN-001.jpg', 20, 20),
                ],
            ]);

        $response->assertOk()
            ->assertJson([
                'total'    => 1,
                'uploaded' => 0,
                'failed'   => 1,
            ]);
    }

    public function test_image_upload_requires_a_vendor_for_admins()
    {
        Storage::fake('public');

        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.images.store'), [
                'images' => [
                    UploadedFile::fake()->image('ABC-100.jpg', 20, 20),
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('vendor_id');
    }

    public function test_vendor_without_product_permissions_cannot_upload_images()
    {
        Storage::fake('public');

        [$user] = $this->makeVendor(['read-products']);

        $this->actingAs($user, 'user')
            ->get(route('dashboard.products.images'))
            ->assertStatus(403);
    }

    public function test_image_upload_page_is_available()
    {
        $admin = $this->makeAdmin();
        $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.images'))
            ->assertOk()
            ->assertSee(trans('admin.Upload product images'));
    }

    public function test_source_sheet_format_is_imported_with_status_collection_and_generated_sku()
    {
        Storage::fake('public');
        Http::fake([
            'http://8.8.8.8/*' => Http::response(
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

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

        Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'external_id'          => '13',
            'status'               => 1,
            'en'                   => ['name' => 'Lighting'],
            'ar'                   => ['name' => 'Lighting AR'],
        ]);

        Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'external_id'          => '12',
            'status'               => 1,
            'en'                   => ['name' => 'Furniture'],
            'ar'                   => ['name' => 'Furniture AR'],
        ]);

        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid'       => 19,
                        'sku'             => '',
                        'name_en'         => 'LED Desk Lamp',
                        'name_ar'         => 'مصباح LED للمكتب',
                        'description_en'  => 'Dimmable LED desk lamp with flexible arm.',
                        'description_ar'  => 'مصباح LED قابل للتعتيم.',
                        'quantity'        => '30',
                        'price'           => '349.00',
                        'productavail'    => 'Active',
                        'collectionname'  => 'Lighting',
                        'refcollectionid' => 13,
                        'MainImageLink'   => 'http://8.8.8.8/lamp.png',
                    ],
                    [
                        'productid'       => 18,
                        'sku'             => 'DEMO-TABLE-002',
                        'name_en'         => 'Coffee Table',
                        'name_ar'         => 'طاولة قهوة',
                        'description_en'  => 'Simple coffee table for living rooms.',
                        'quantity'        => '2',
                        'price'           => '899.00',
                        'productavail'    => 'Inactive',
                        'collectionname'  => 'Tables',
                        'refcollectionid' => 12,
                        'MainImageLink'   => '',
                    ],
                    [
                        // Ghost row from the source export: image only, no name or price.
                        'productid'       => 2,
                        'sku'             => '',
                        'name_en'         => '',
                        'price'           => '',
                        'quantity'        => '0',
                        'MainImageLink'   => 'http://8.8.8.8/ghost.png',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson([
                'created' => 2,
                'updated' => 0,
                'failed'  => 1,
            ]);

        // SKU generated from productid, active status, exact collection link, image downloaded.
        $lamp = Product::where('sku', 'P-19')->firstOrFail();
        $this->assertSame('LED Desk Lamp', $lamp->title);
        $this->assertSame('19', $lamp->external_id);
        $this->assertNull($lamp->external_sku);
        $this->assertSame(1, $lamp->status);
        $this->assertSame('مصباح LED للمكتب', $lamp->translationFor('ar')->title);
        $this->assertCount(1, $lamp->collections);
        $this->assertSame('Lighting', $lamp->collections->first()->translate('en')->name);
        $this->assertSame('13', $lamp->external_collection_id);
        $this->assertNotNull($lamp->images()->where('is_primary', true)->first());

        // Inactive rows are imported with status 0 and linked by external collection id.
        $table = Product::where('sku', 'DEMO-TABLE-002')->firstOrFail();
        $this->assertSame('18', $table->external_id);
        $this->assertSame('DEMO-TABLE-002', $table->external_sku);
        $this->assertSame(0, $table->status);
        $this->assertFalse($table->isActive());
        $this->assertCount(1, $table->collections);
        $this->assertSame('Furniture', $table->collections->first()->translate('en')->name);
        $this->assertSame('12', $table->external_collection_id);
    }

    public function test_product_status_is_saved_from_the_product_form()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'STATUS-001',
                'title'       => 'Inactive product',
                'description' => 'Created inactive from the form',
                'price'       => '10',
                'quantity'    => '1',
                'status'      => '0',
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'STATUS-001')->firstOrFail();
        $this->assertSame(0, $product->status);
        $this->assertFalse($product->isActive());

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.show', $product->id))
            ->assertOk()
            ->assertSee(trans('admin.Inactive'));

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.update', $product->id), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'STATUS-001',
                'title'       => 'Inactive product',
                'description' => 'Created inactive from the form',
                'price'       => '10',
                'quantity'    => '1',
                'status'      => '1',
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $this->assertSame(1, $product->fresh()->status);
    }

    public function test_product_videos_are_saved_from_the_form_and_embedded_on_details()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'VID-001',
                'title'       => 'Product with videos',
                'description' => 'Has YouTube and Vimeo links',
                'price'       => '10',
                'quantity'    => '2',
                'videos'      => [
                    ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Intro'],
                    ['url' => 'https://youtu.be/aBc123XyZ9q', 'title' => ''],
                    ['url' => 'https://vimeo.com/123456789', 'title' => 'Demo'],
                ],
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'VID-001')->firstOrFail();

        $this->assertCount(3, $product->videos);
        $this->assertSame('youtube', $product->videos[0]->provider);
        $this->assertSame('dQw4w9WgXcQ', $product->videos[0]->video_id);
        $this->assertSame('https://www.youtube.com/embed/dQw4w9WgXcQ', $product->videos[0]->embed_url);
        $this->assertSame('youtube', $product->videos[1]->provider);
        $this->assertSame('aBc123XyZ9q', $product->videos[1]->video_id);
        $this->assertSame('vimeo', $product->videos[2]->provider);
        $this->assertSame('https://player.vimeo.com/video/123456789', $product->videos[2]->embed_url);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.show', $product->id))
            ->assertOk()
            ->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ')
            ->assertSee('https://player.vimeo.com/video/123456789');

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.edit', $product->id))
            ->assertOk()
            ->assertSee('watch?v=dQw4w9WgXcQ');

        // Updating replaces the submitted list (removed rows are deleted).
        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.update', $product->id), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'VID-001',
                'title'       => 'Product with videos',
                'description' => 'Has YouTube and Vimeo links',
                'price'       => '10',
                'quantity'    => '2',
                'videos'      => [
                    ['url' => 'https://vimeo.com/987654321', 'title' => 'Only demo'],
                ],
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertCount(1, $product->videos);
        $this->assertSame('987654321', $product->videos->first()->video_id);

        // Non YouTube/Vimeo links are rejected by validation.
        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'VID-002',
                'title'       => 'Bad video link',
                'description' => 'Should not be created',
                'price'       => '10',
                'quantity'    => '2',
                'videos'      => [
                    ['url' => 'https://example.com/video.mp4', 'title' => 'Nope'],
                ],
            ])
            ->assertSessionHasErrors('videos.0.url');

        $this->assertDatabaseMissing('products', ['sku' => 'VID-002']);
    }

    public function test_import_attaches_video_url_from_source_sheet()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'sku'       => 'VIDIMP-001',
                        'title'     => 'Imported video product',
                        'price'     => '15',
                        'quantity'  => '4',
                        'video_url' => 'https://www.youtube.com/shorts/abc123XYZ_0',
                    ],
                    [
                        'sku'       => 'VIDIMP-002',
                        'title'     => 'Imported bad video product',
                        'price'     => '15',
                        'quantity'  => '4',
                        'video_url' => 'https://example.com/not-supported.mp4',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 2, 'failed' => 0]);

        $product = Product::where('sku', 'VIDIMP-001')->firstOrFail();
        $this->assertCount(1, $product->videos);
        $this->assertSame('youtube', $product->videos->first()->provider);
        $this->assertSame('abc123XYZ_0', $product->videos->first()->video_id);

        $bad = Product::where('sku', 'VIDIMP-002')->firstOrFail();
        $this->assertCount(0, $bad->videos);
    }

    public function test_unmatched_collection_reference_warns_and_imports_product_without_linking()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        // A same-named collection without a matching external id must not be guessed.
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

        Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'Mattresses'],
            'ar'                   => ['name' => 'Mattresses AR'],
        ]);

        $response = $this->actingAs($admin, 'user')->postJson(route('dashboard.products.import.store'), [
            'vendor_id' => $vendor->id,
            'rows'      => [
                [
                    'sku'             => 'UNMATCHED-001',
                    'title'           => 'Unmatched collection product',
                    'price'           => '100',
                    'quantity'        => '2',
                    'collectionname'  => 'Mattresses',
                    'refcollectionid' => 225,
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'created'  => 1,
                'failed'   => 0,
                'warnings' => [
                    [
                        'row' => 2,
                    ],
                ],
            ]);

        $product = Product::where('sku', 'UNMATCHED-001')->firstOrFail();
        $this->assertSame('225', $product->external_collection_id);
        $this->assertCount(0, $product->collections);
        $this->assertSame(1, Collection::count());
        $this->assertStringContainsString('225', $response->json('warnings.0.message'));
    }

    public function test_standard_import_persists_productid_as_external_id_and_updates_existing_link()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid' => 'ext-100',
                        'sku'       => 'EXT-100',
                        'title'     => 'First title',
                        'price'     => '25',
                        'quantity'  => '4',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 1, 'failed' => 0]);

        $product = Product::where('sku', 'EXT-100')->firstOrFail();
        $this->assertSame('ext-100', $product->external_id);
        $this->assertSame('EXT-100', $product->external_sku);

        // Re-importing the same external product updates it without duplication.
        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid' => 'ext-100',
                        'sku'       => 'EXT-100',
                        'title'     => 'Updated title',
                        'price'     => '30',
                        'quantity'  => '5',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1, 'failed' => 0]);

        $this->assertSame(1, Product::count());
        $product->refresh();
        $this->assertSame('ext-100', $product->external_id);
        $this->assertSame('EXT-100', $product->external_sku);
        $this->assertSame('Updated title', $product->title);
    }

    public function test_standard_import_matches_by_external_id_and_updates_external_sku_without_changing_local_sku()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $product = $this->makeProduct($vendor, [
            'sku'          => 'LYVO-LOCAL-001',
            'title'        => 'Old title',
            'external_id'  => 'ext-200',
            'external_sku' => 'EXT-OLD-200',
        ]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid' => 'ext-200',
                        'sku'       => 'EXT-NEW-200',
                        'title'     => 'New title',
                        'price'     => '40',
                        'quantity'  => '6',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1, 'failed' => 0]);

        $this->assertSame(1, Product::count());
        $product->refresh();
        $this->assertSame('ext-200', $product->external_id);
        $this->assertSame('EXT-NEW-200', $product->external_sku);
        $this->assertSame('LYVO-LOCAL-001', $product->sku);
        $this->assertSame('New title', $product->title);
    }

    public function test_standard_import_rejects_an_external_sku_linked_to_another_product()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $owner = $this->makeProduct($vendor, [
            'sku'          => 'OWNER-LOCAL-SKU',
            'title'        => 'Owner product',
            'external_id'  => 'owner-id',
            'external_sku' => 'TAKEN-EXT-SKU',
        ]);

        $response = $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid' => 'new-id',
                        'sku'       => 'TAKEN-EXT-SKU',
                        'title'     => 'Another product',
                        'price'     => '10',
                        'quantity'  => '1',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 0, 'failed' => 1]);

        $this->assertStringContainsString('Product conflict', $response->json('errors.0.message'));
        $this->assertSame(1, Product::count());
        $owner->refresh();
        $this->assertSame('owner-id', $owner->external_id);
        $this->assertSame('TAKEN-EXT-SKU', $owner->external_sku);
    }

    public function test_standard_import_rejects_an_external_id_linked_to_another_product()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();
        [, $otherVendor] = $this->makeVendor();

        $this->makeProduct($otherVendor, [
            'sku'         => 'OWNER-SKU',
            'title'       => 'Owner product',
            'external_id' => 'taken-id',
        ]);

        $response = $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid' => 'taken-id',
                        'sku'       => 'OTHER-SKU',
                        'title'     => 'Another product',
                        'price'     => '10',
                        'quantity'  => '1',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 0, 'failed' => 1]);

        $this->assertStringContainsString('Product conflict', $response->json('errors.0.message'));
        $this->assertNull(Product::where('sku', 'OTHER-SKU')->first());
        $this->assertSame('taken-id', Product::where('sku', 'OWNER-SKU')->value('external_id'));
    }

    public function test_import_template_is_downloadable()
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.import.template'));

        $response->assertOk()
            ->assertDownload('products_import_template.xlsx');

        $tmp = tempnam(sys_get_temp_dir(), 'tpl_');
        file_put_contents($tmp, $response->getContent());

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmp);

        foreach (\App\Services\ProductImportService::TEMPLATE_HEADERS as $header) {
            $this->assertStringContainsString($header, $sheet);
        }
    }

    public function test_import_page_is_available_for_admins()
    {
        $admin = $this->makeAdmin();
        $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.import'))
            ->assertOk()
            ->assertSee(trans('admin.Import Products'));
    }

    public function test_standard_import_persists_vendor_sku_and_falls_back_to_local_sku()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.products.import.store'), [
                'vendor_id' => $vendor->id,
                'rows'      => [
                    [
                        'productid'  => 'ext-vsku-1',
                        'sku'        => 'EXT-VSKU-1',
                        'vendor_sku' => 'LOCAL-VSKU-1',
                        'title'      => 'Product with explicit vendor sku',
                        'price'      => '15',
                        'quantity'   => '3',
                    ],
                    [
                        'sku'      => 'LOCAL-FALLBACK-1',
                        'title'    => 'Product without vendor sku column',
                        'price'    => '20',
                        'quantity' => '2',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['created' => 2, 'failed' => 0]);

        $explicit = Product::where('sku', 'EXT-VSKU-1')->firstOrFail();
        $this->assertSame('LOCAL-VSKU-1', $explicit->vendor_sku);
        $this->assertSame('EXT-VSKU-1', $explicit->external_sku);

        $fallback = Product::where('sku', 'LOCAL-FALLBACK-1')->firstOrFail();
        $this->assertSame('LOCAL-FALLBACK-1', $fallback->vendor_sku);
    }

    public function test_product_creation_and_update_keep_vendor_sku_in_sync()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.create'))
            ->assertOk()
            ->assertSee('name="vendor_sku"', false)
            ->assertSee(trans('admin.Vendor SKU'));

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id'  => $vendor->id,
                'sku'        => 'CREATE-VSKU-1',
                'vendor_sku' => 'vendor-create-1',
                'title'      => 'Created product',
                'price'      => 12,
                'quantity'   => 4,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'CREATE-VSKU-1')->firstOrFail();
        $this->assertSame('VENDOR-CREATE-1', $product->vendor_sku);

        // Leaving vendor_sku empty keeps it aligned with the local SKU.
        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id' => $vendor->id,
                'sku'       => 'CREATE-VSKU-2',
                'title'     => 'Created product with fallback vendor sku',
                'price'     => 10,
                'quantity'  => 2,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $fallback = Product::where('sku', 'CREATE-VSKU-2')->firstOrFail();
        $this->assertSame('CREATE-VSKU-2', $fallback->vendor_sku);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.edit', $product->id))
            ->assertOk()
            ->assertSee('name="vendor_sku"', false)
            ->assertSee('VENDOR-CREATE-1');

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.update', $product->id), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'UPDATE-VSKU-1',
                'vendor_sku'  => 'update-vendor-sku-1',
                'title'       => $product->title,
                'description' => $product->description,
                'price'       => $product->price,
                'quantity'    => $product->quantity,
                'status'      => $product->status,
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();
        $this->assertSame('UPDATE-VSKU-1', $product->sku);
        $this->assertSame('UPDATE-VENDOR-SKU-1', $product->vendor_sku);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.show', $product->id))
            ->assertOk()
            ->assertSee(trans('admin.Vendor SKU'))
            ->assertSee('UPDATE-VENDOR-SKU-1');
    }
}
