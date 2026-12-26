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
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResetSystemCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $tempPublicPath;

    private string $originalPublicPath;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->originalPublicPath = $this->app->publicPath();
        $this->tempPublicPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lyvo-reset-test-' . uniqid();

        File::ensureDirectoryExists($this->tempPublicPath . '/uploads/vendors');
        File::ensureDirectoryExists($this->tempPublicPath . '/uploads/users');

        $this->app->usePublicPath($this->tempPublicPath);
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublicPath);
        File::deleteDirectory($this->tempPublicPath);

        parent::tearDown();
    }

    private function makeUser(array $attributes = []): User
    {
        $suffix = uniqid();

        return User::create(array_merge([
            'name'     => 'User ' . $suffix,
            'username' => 'user' . $suffix,
            'email'    => 'user' . $suffix . '@test.local',
            'password' => Hash::make('password'),
        ], $attributes));
    }

    private function insertMedia(User $user, string $fileName): int
    {
        $id = DB::table('media')->insertGetId([
            'model_type'           => User::class,
            'model_id'             => $user->id,
            'uuid'                 => (string) uniqid('media-', true),
            'collection_name'      => User::profile_image,
            'name'                 => 'avatar',
            'file_name'            => $fileName,
            'mime_type'            => 'image/jpeg',
            'disk'                 => 'public',
            'conversions_disk'     => 'public',
            'size'                 => 4,
            'manipulations'        => '[]',
            'custom_properties'    => '[]',
            'generated_conversions' => '[]',
            'responsive_images'    => '[]',
            'order_column'         => 1,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        Storage::disk('public')->put($id . '/' . $fileName, 'data');

        return $id;
    }

    public function test_system_reset_wipes_all_data_except_superadmin_accounts()
    {
        $setting = Setting::create([
            'site_name'   => 'Test Dashboard',
            'date_format' => 'Y-m-d',
            'time_zone'   => 'UTC',
        ]);

        $superAdmin = $this->makeUser(['super' => 1, 'username' => 'superadmin']);
        $roleAdmin = $this->makeUser(['username' => 'role-superadmin']);
        $vendorUser = $this->makeUser(['username' => 'vendor-owner']);

        $role = Role::create(['name' => 'superadmin', 'display_name' => 'Superadmin']);
        $staffRole = Role::create(['name' => 'ahmed', 'display_name' => 'Ahmed']);
        $permission = Permission::create(['name' => 'read-users', 'display_name' => 'read users']);

        DB::table('role_user')->insert([
            'role_id' => $role->id, 'user_id' => $roleAdmin->id, 'user_type' => User::class,
        ]);

        DB::table('role_user')->insert([
            'role_id' => $staffRole->id, 'user_id' => $vendorUser->id, 'user_type' => User::class,
        ]);

        DB::table('permission_user')->insert([
            'permission_id' => $permission->id,
            'user_id'       => $vendorUser->id,
            'user_type'     => User::class,
        ]);

        $vendor = Vendor::create([
            'user_id' => $vendorUser->id,
            'name'    => 'Vendor',
            'status'  => Vendor::STATUS_ACTIVE,
        ]);

        $product = Product::create([
            'vendor_id'  => $vendor->id,
            'title'      => 'Product',
            'price'      => 10,
            'quantity'   => 5,
            'created_by' => $vendorUser->id,
        ]);

        $product->translations()->create([
            'locale' => 'en',
            'title'  => 'Product',
        ]);

        Storage::disk('public')->put('products/TEST.jpg', 'image');

        ProductImage::create([
            'product_id'    => $product->id,
            'path'          => 'products/TEST.jpg',
            'original_name' => 'TEST.jpg',
            'is_primary'    => true,
        ]);

        $import = ProductImport::create([
            'vendor_id' => $vendor->id,
            'user_id'   => $vendorUser->id,
            'file_name' => 'products.xlsx',
            'token'     => 'token-' . uniqid(),
            'status'    => ProductImport::STATUS_PENDING,
        ]);

        ProductImportItem::create([
            'product_import_id' => $import->id,
            'row_number'        => 1,
            'title'             => 'Product',
            'payload'           => ['title' => 'Product'],
            'status'            => ProductImportItem::STATUS_PENDING,
        ]);

        $category = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Fashion'],
            'ar'     => ['name' => 'Fashion AR'],
        ]);

        $parentCollection = ParentCollection::create([
            'category_id' => $category->id,
            'status'      => 1,
            'en'          => ['name' => 'Summer'],
            'ar'          => ['name' => 'Summer AR'],
        ]);

        $collection = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'Essentials'],
            'ar'                   => ['name' => 'Essentials AR'],
        ]);

        $collection->products()->attach($product->id);

        DB::table('activity_log')->insert([
            'subject_id'   => $product->id,
            'subject_type' => Product::class,
            'description'  => 'create',
            'causer_id'    => $vendorUser->id,
            'causer_type'  => User::class,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $superTokenId = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_type' => User::class,
            'tokenable_id'   => $superAdmin->id,
            'name'           => 'super',
            'token'          => hash('sha256', 'super-token'),
            'abilities'      => '["*"]',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $vendorTokenId = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_type' => User::class,
            'tokenable_id'   => $vendorUser->id,
            'name'           => 'vendor',
            'token'          => hash('sha256', 'vendor-token'),
            'abilities'      => '["*"]',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $superMediaId = $this->insertMedia($superAdmin, 'super.jpg');
        $vendorMediaId = $this->insertMedia($vendorUser, 'vendor.jpg');

        // Files that should be kept and files that should be wiped.
        File::put($this->tempPublicPath . '/uploads/users/default.jpg', 'default');
        File::put($this->tempPublicPath . '/uploads/users/old-avatar.jpg', 'old');
        File::put($this->tempPublicPath . '/uploads/vendors/logo.png', 'logo');

        $this->artisan('system:reset', ['--force' => true])->assertExitCode(0);

        // Superadmin accounts (flag or role) are kept; every other user is gone.
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
        $this->assertDatabaseHas('users', ['id' => $roleAdmin->id]);
        $this->assertDatabaseMissing('users', ['id' => $vendorUser->id]);
        $this->assertSame(2, DB::table('users')->count());

        $this->assertDatabaseHas('role_user', ['user_id' => $roleAdmin->id, 'role_id' => $role->id]);
        $this->assertDatabaseMissing('role_user', ['user_id' => $vendorUser->id]);
        $this->assertSame(0, DB::table('permission_user')->count());

        // Application data is wiped.
        foreach ([
            'vendors',
            'products',
            'product_translations',
            'product_images',
            'product_imports',
            'product_import_items',
            'collection_product',
            'collections_translations',
            'collections',
            'parent_collections_translations',
            'parent_collections',
            'categories_translations',
            'categories',
            'activity_log',
        ] as $table) {
            $this->assertSame(0, DB::table($table)->count(), 'Table not wiped: ' . $table);
        }

        // System configuration stays.
        $this->assertDatabaseHas('settings', ['id' => $setting->id]);
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
        $this->assertDatabaseHas('permissions', ['id' => $permission->id]);

        // Tokens and media of superadmins stay; others are removed.
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $superTokenId]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $vendorTokenId]);

        $this->assertDatabaseHas('media', ['id' => $superMediaId]);
        $this->assertDatabaseMissing('media', ['id' => $vendorMediaId]);
        Storage::disk('public')->assertExists($superMediaId . '/super.jpg');
        Storage::disk('public')->assertMissing($vendorMediaId . '/vendor.jpg');

        // Product image files are gone and public uploads are cleared.
        Storage::disk('public')->assertMissing('products/TEST.jpg');
        $this->assertFileExists($this->tempPublicPath . '/uploads/users/default.jpg');
        $this->assertFileDoesNotExist($this->tempPublicPath . '/uploads/users/old-avatar.jpg');
        $this->assertFileDoesNotExist($this->tempPublicPath . '/uploads/vendors/logo.png');
    }

    public function test_system_reset_aborts_when_there_is_no_superadmin()
    {
        $user = $this->makeUser();

        $this->artisan('system:reset', ['--force' => true])->assertExitCode(1);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_system_reset_dry_run_does_not_delete_anything()
    {
        $superAdmin = $this->makeUser(['super' => 1]);
        $user = $this->makeUser();

        $vendor = Vendor::create([
            'user_id' => $user->id,
            'name'    => 'Vendor',
            'status'  => Vendor::STATUS_ACTIVE,
        ]);

        $product = Product::create([
            'vendor_id' => $vendor->id,
            'title'     => 'Product',
            'price'     => 10,
            'quantity'  => 1,
        ]);

        Storage::disk('public')->put('products/KEEP.jpg', 'image');

        $this->artisan('system:reset', ['--force' => true, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('vendors', ['id' => $vendor->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        Storage::disk('public')->assertExists('products/KEEP.jpg');
    }
}
