<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductImport;
use App\Models\ProductImportItem;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemToolsTest extends TestCase
{
    use RefreshDatabase;

    private string $tempPublicPath;

    private string $originalPublicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
        ]);

        Storage::fake('public');

        $this->originalPublicPath = $this->app->publicPath();
        $this->tempPublicPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lyvo-system-tools-test-' . uniqid();

        File::ensureDirectoryExists($this->tempPublicPath . '/uploads/vendors');
        File::ensureDirectoryExists($this->tempPublicPath . '/uploads/users');

        $this->app->usePublicPath($this->tempPublicPath);

        Setting::create([
            'site_name'   => 'Test Dashboard',
            'date_format' => 'Y-m-d',
            'time_zone'   => 'UTC',
        ]);
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublicPath);
        File::deleteDirectory($this->tempPublicPath);

        parent::tearDown();
    }

    private function ensurePermission(string $name): Permission
    {
        return Permission::firstOrCreate(
            ['name' => $name],
            [
                'display_name' => str_replace('-', ' ', $name),
                'description'  => str_replace('-', ' ', $name),
            ]
        );
    }

    private function makeSuperAdmin(): User
    {
        return User::create([
            'name'     => 'Super Admin',
            'username' => 'super' . uniqid(),
            'email'    => 'super' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'super'    => 1,
        ]);
    }

    private function makeStaff(array $permissions = []): User
    {
        foreach ($permissions as $permission) {
            $this->ensurePermission($permission);
        }

        $user = User::create([
            'name'     => 'Staff ' . uniqid(),
            'username' => 'staff' . uniqid(),
            'email'    => 'staff' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
        ]);

        if ($permissions) {
            $user->syncPermissions($permissions);
        }

        return $user;
    }

    private function makeVendor(): array
    {
        $this->ensurePermission('read-products');

        $user = $this->makeStaff(['read-products']);

        $vendor = Vendor::create([
            'user_id' => $user->id,
            'name'    => 'Vendor ' . uniqid(),
            'status'  => Vendor::STATUS_ACTIVE,
        ]);

        return [$user, $vendor];
    }

    private function makeProduct(Vendor $vendor, string $title = 'Product'): Product
    {
        return Product::create([
            'vendor_id' => $vendor->id,
            'sku'       => 'SKU-' . strtoupper(uniqid()),
            'title'     => $title,
            'price'     => 10,
            'quantity'  => 5,
        ]);
    }

    private function makeTaxonomy(): array
    {
        $category = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Fashion ' . uniqid()],
            'ar'     => ['name' => 'Fashion AR'],
        ]);

        $parentCollection = ParentCollection::create([
            'category_id' => $category->id,
            'status'      => 1,
            'en'          => ['name' => 'Summer ' . uniqid()],
            'ar'          => ['name' => 'Summer AR'],
        ]);

        $collection = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'Essentials ' . uniqid()],
            'ar'                   => ['name' => 'Essentials AR'],
        ]);

        return [$category, $parentCollection, $collection];
    }

    private function makeImport(Vendor $vendor, User $user): ProductImport
    {
        $import = ProductImport::create([
            'vendor_id' => $vendor->id,
            'user_id'   => $user->id,
            'file_name' => 'products.xlsx',
            'token'     => 'token-' . uniqid(),
            'status'    => ProductImport::STATUS_PENDING,
        ]);

        ProductImportItem::create([
            'product_import_id' => $import->id,
            'row_number'        => 1,
            'title'             => 'Imported product',
            'payload'           => ['title' => 'Imported product'],
            'status'            => ProductImportItem::STATUS_PENDING,
        ]);

        return $import;
    }

    public function test_settings_page_shows_system_tools_only_to_users_who_can_update_settings()
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.settings.edit'))
            ->assertOk()
            ->assertSee('id="system-tools"', false)
            ->assertSee('name="groups[]"', false)
            ->assertSee('name="confirm_reset"', false)
            ->assertSee('name="replace_existing"', false)
            ->assertSee(route('dashboard.settings.system-tools.reset'), false)
            ->assertSee(route('dashboard.settings.system-tools.dummy-data'), false)
            ->assertSee(trans('admin.system_tools.reset_title'));

        $readOnly = $this->makeStaff(['read-settings']);

        $this->actingAs($readOnly, 'user')
            ->get(route('dashboard.settings.edit'))
            ->assertOk()
            ->assertDontSee('id="system-tools"', false)
            ->assertDontSee('name="confirm_reset"', false);

        $this->actingAs($readOnly, 'user')
            ->post(route('dashboard.settings.system-tools.reset'), [
                'groups'        => ['products'],
                'confirm_reset' => 'RESET',
            ])
            ->assertForbidden();

        $this->actingAs($readOnly, 'user')
            ->post(route('dashboard.settings.system-tools.dummy-data'))
            ->assertForbidden();

        app()->setLocale('ar');
        $this->actingAs($admin, 'user')
            ->get(route('dashboard.settings.edit'))
            ->assertOk()
            ->assertSee(trans('admin.system_tools.reset_title'))
            ->assertSee(trans('admin.system_tools.dummy.title'));
    }

    public function test_selective_reset_only_wipes_the_selected_groups()
    {
        $admin = $this->makeSuperAdmin();
        [$vendorUser, $vendor] = $this->makeVendor();

        $product = $this->makeProduct($vendor, 'Kept or wiped');
        $product->translations()->create(['locale' => 'en', 'title' => 'Product EN']);

        Storage::disk('public')->put('products/TEST.jpg', 'image');

        ProductImage::create([
            'product_id'    => $product->id,
            'path'          => 'products/TEST.jpg',
            'original_name' => 'TEST.jpg',
            'is_primary'    => true,
        ]);

        $import = $this->makeImport($vendor, $vendorUser);
        [$category, $parentCollection, $collection] = $this->makeTaxonomy();

        DB::table('activity_log')->insert([
            'subject_id'   => $product->id,
            'subject_type' => Product::class,
            'description'  => 'create',
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $response = $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => ['products'],
            'confirm_reset' => 'RESET',
        ]);

        $response->assertRedirect(route('dashboard.settings.edit'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', trans('admin.system_tools.reset_done'));
        $response->assertSessionHas('system_tool_report');

        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductImage::count());
        $this->assertSame(0, DB::table('product_translations')->count());
        Storage::disk('public')->assertMissing('products/TEST.jpg');

        // Other groups are untouched.
        $this->assertDatabaseHas('vendors', ['id' => $vendor->id]);
        $this->assertDatabaseHas('users', ['id' => $vendorUser->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('product_imports', ['id' => $import->id]);
        $this->assertDatabaseHas('product_import_items', ['product_import_id' => $import->id]);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->assertDatabaseHas('parent_collections', ['id' => $parentCollection->id]);
        $this->assertDatabaseHas('collections', ['id' => $collection->id]);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $product->id]);
        $this->assertDatabaseHas('settings', ['site_name' => 'Test Dashboard']);

        // Now wipe only the taxonomy; vendors, imports and users stay.
        [$category, $parentCollection, $collection] = $this->makeTaxonomy();

        $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => ['taxonomy'],
            'confirm_reset' => 'RESET',
        ])->assertRedirect(route('dashboard.settings.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        $this->assertDatabaseMissing('parent_collections', ['id' => $parentCollection->id]);
        $this->assertDatabaseMissing('collections', ['id' => $collection->id]);
        $this->assertDatabaseHas('vendors', ['id' => $vendor->id]);
        $this->assertDatabaseHas('product_imports', ['id' => $import->id]);
        $this->assertDatabaseHas('users', ['id' => $vendorUser->id]);
    }

    public function test_reset_requires_reset_confirmation_and_known_groups()
    {
        $admin = $this->makeSuperAdmin();
        [, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor);

        $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups' => ['products'],
        ])->assertSessionHasErrors('confirm_reset');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => [],
            'confirm_reset' => 'RESET',
        ])->assertSessionHasErrors('groups');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => ['not-a-group'],
            'confirm_reset' => 'RESET',
        ])->assertSessionHasErrors('groups.0');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => ['products'],
            'confirm_reset' => 'reset',
        ])->assertSessionHasErrors('confirm_reset');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_reset_aborts_when_no_superadmin_account_exists()
    {
        [$vendorUser, $vendor] = $this->makeVendor();
        $product = $this->makeProduct($vendor);

        $manager = $this->makeStaff(['read-settings', 'update-settings']);

        $this->actingAs($manager, 'user')->post(route('dashboard.settings.system-tools.reset'), [
            'groups'        => ['products'],
            'confirm_reset' => 'RESET',
        ])->assertRedirect(route('dashboard.settings.edit'))
            ->assertSessionHas('error', trans('admin.system_tools.no_superadmin'));

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('vendors', ['id' => $vendor->id]);
        $this->assertDatabaseHas('users', ['id' => $vendorUser->id]);
    }

    public function test_dummy_data_can_be_generated_and_replaces_existing_data_when_requested()
    {
        $admin = $this->makeSuperAdmin();

        $keepCategory = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Custom Category'],
            'ar'     => ['name' => 'Custom Category AR'],
        ]);

        $first = $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.dummy-data'));

        $first->assertRedirect(route('dashboard.settings.edit'));
        $first->assertSessionHasNoErrors();
        $first->assertSessionHas('success', trans('admin.system_tools.dummy.done'));

        $this->assertSame(5, Vendor::count());
        $this->assertSame(40, Product::count());
        $this->assertGreaterThan(0, Category::count());
        $this->assertGreaterThan(0, ParentCollection::count());
        $this->assertGreaterThan(0, Collection::count());
        $this->assertGreaterThan(0, DB::table('product_translations')->count());
        $this->assertDatabaseHas('categories', ['id' => $keepCategory->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('settings', ['site_name' => 'Test Dashboard']);

        if (extension_loaded('gd')) {
            $this->assertSame(80, ProductImage::count());
        }

        // Add marker records, then regenerate with "replace existing" checked.
        [, $existingVendor] = $this->makeVendor();
        $markerProduct = $this->makeProduct($existingVendor, 'Marker Product');

        $markerCategory = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Marker Category'],
            'ar'     => ['name' => 'Marker Category AR'],
        ]);

        $second = $this->actingAs($admin, 'user')->post(route('dashboard.settings.system-tools.dummy-data'), [
            'replace_existing' => '1',
        ]);

        $second->assertRedirect(route('dashboard.settings.edit'));
        $second->assertSessionHasNoErrors();
        $second->assertSessionHas('success', trans('admin.system_tools.dummy.done'));

        $this->assertSame(5, Vendor::count());
        $this->assertSame(40, Product::count());
        $this->assertDatabaseMissing('products', ['id' => $markerProduct->id]);
        $this->assertDatabaseMissing('categories', ['id' => $keepCategory->id]);
        $this->assertDatabaseMissing('categories', ['id' => $markerCategory->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('settings', ['site_name' => 'Test Dashboard']);

        if (extension_loaded('gd')) {
            $this->assertSame(80, ProductImage::count());
        }
    }
}
