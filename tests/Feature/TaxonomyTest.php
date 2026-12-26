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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TaxonomyTest extends TestCase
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
        foreach (['categories', 'collections', 'parent-collections', 'products'] as $module) {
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

    private function makeVendor()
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

        $user->syncPermissions(['read-products', 'create-products', 'update-products']);

        return [$user, $vendor];
    }

    private function makeHierarchy()
    {
        $category = Category::create([
            'status' => 1,
            'en'     => ['name' => 'Fashion'],
            'ar'     => ['name' => 'أزياء'],
        ]);

        $parentCollection = ParentCollection::create([
            'category_id' => $category->id,
            'status'      => 1,
            'en'          => ['name' => 'Summer'],
            'ar'          => ['name' => 'صيف'],
        ]);

        $first = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'Summer Essentials'],
            'ar'                   => ['name' => 'أساسيات الصيف'],
        ]);

        $second = Collection::create([
            'parent_collection_id' => $parentCollection->id,
            'status'               => 1,
            'en'                   => ['name' => 'Beach Edit'],
            'ar'                   => ['name' => 'تشكيلة الشاطئ'],
        ]);

        return [$category, $parentCollection, $first, $second];
    }

    public function test_admin_can_create_the_full_taxonomy_hierarchy()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.categories.store'), [
                'en'     => ['name' => 'Electronics'],
                'ar'     => ['name' => 'إلكترونيات'],
                'status' => 1,
            ])
            ->assertRedirect(route('dashboard.categories.index'));

        $this->assertDatabaseHas('categories_translations', ['locale' => 'en', 'name' => 'Electronics']);
        $this->assertDatabaseHas('categories_translations', ['locale' => 'ar', 'name' => 'إلكترونيات']);

        $category = Category::whereHas('translations', function ($query) {
            $query->where('locale', 'en')->where('name', 'Electronics');
        })->firstOrFail();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.parent-collections.store'), [
                'category_id' => $category->id,
                'en'          => ['name' => 'Phones'],
                'ar'          => ['name' => 'هواتف'],
                'status'      => 1,
            ])
            ->assertRedirect(route('dashboard.parent-collections.index'));

        $this->assertDatabaseHas('parent_collections', ['category_id' => $category->id]);
        $this->assertDatabaseHas('parent_collections_translations', ['locale' => 'en', 'name' => 'Phones']);

        $parentCollection = ParentCollection::where('category_id', $category->id)->firstOrFail();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.collections.store'), [
                'parent_collection_id' => $parentCollection->id,
                'en'                   => ['name' => 'Latest Phones'],
                'ar'                   => ['name' => 'أحدث الهواتف'],
                'status'               => 1,
            ])
            ->assertRedirect(route('dashboard.collections.index'));

        $this->assertDatabaseHas('collections', ['parent_collection_id' => $parentCollection->id]);
        $this->assertDatabaseHas('collections_translations', ['locale' => 'en', 'name' => 'Latest Phones']);

        // The pages themselves render.
        $this->actingAs($admin, 'user')->get(route('dashboard.categories.index'))->assertOk()->assertSee('Electronics');
        $this->actingAs($admin, 'user')->get(route('dashboard.parent-collections.index'))->assertOk()->assertSee('Phones');
        $this->actingAs($admin, 'user')->get(route('dashboard.collections.index'))->assertOk()->assertSee('Latest Phones');
    }

    public function test_collection_and_parent_collection_require_a_valid_parent()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.parent-collections.store'), [
                'category_id' => 999999,
                'en'          => ['name' => 'Orphan'],
                'ar'          => ['name' => 'يتيم'],
                'status'      => 1,
            ])
            ->assertSessionHasErrors('category_id');

        $this->assertDatabaseMissing('parent_collections', ['category_id' => 999999]);

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.collections.store'), [
                'parent_collection_id' => 999999,
                'en'                   => ['name' => 'Orphan'],
                'ar'                   => ['name' => 'يتيم'],
                'status'               => 1,
            ])
            ->assertSessionHasErrors('parent_collection_id');

        $this->assertDatabaseMissing('collections', ['parent_collection_id' => 999999]);
    }

    public function test_product_can_be_attached_to_multiple_collections()
    {
        $admin = $this->makeAdmin();
        [, $vendor] = $this->makeVendor();
        [, , $first, $second] = $this->makeHierarchy();

        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.store'), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'TAX-001',
                'title'       => 'Taxonomy product',
                'description' => 'A product in two collections',
                'price'       => '25',
                'quantity'    => '3',
                'collections' => [$first->id, $second->id],
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product = Product::where('sku', 'TAX-001')->firstOrFail();

        $this->assertCount(2, $product->collections);
        $this->assertDatabaseHas('collection_product', [
            'collection_id' => $first->id,
            'product_id'    => $product->id,
        ]);
        $this->assertDatabaseHas('collection_product', [
            'collection_id' => $second->id,
            'product_id'    => $product->id,
        ]);

        // The details page shows the full taxonomy path.
        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.show', $product->id))
            ->assertOk()
            ->assertSee('Summer Essentials')
            ->assertSee('Fashion');

        // Updating the selection replaces the previous links.
        $this->actingAs($admin, 'user')
            ->post(route('dashboard.products.update', $product->id), [
                'vendor_id'   => $vendor->id,
                'sku'         => 'TAX-001',
                'title'       => 'Taxonomy product',
                'description' => 'Now in one collection',
                'price'       => '25',
                'quantity'    => '3',
                'collections' => [$second->id],
            ])
            ->assertRedirect(route('dashboard.products.index'));

        $product->refresh();

        $this->assertCount(1, $product->collections);
        $this->assertSame($second->id, $product->collections->first()->id);
        $this->assertDatabaseMissing('collection_product', [
            'collection_id' => $first->id,
            'product_id'    => $product->id,
        ]);

        // The edit form renders with the taxonomy select.
        $this->actingAs($admin, 'user')
            ->get(route('dashboard.products.edit', $product->id))
            ->assertOk()
            ->assertSee('Beach Edit');
    }

    public function test_taxonomy_seeder_creates_hierarchy_and_is_idempotent()
    {
        (new \Database\Seeders\TaxonomySeeder())->run();

        $this->assertSame(6, Category::count());
        $this->assertSame(15, ParentCollection::count());
        $this->assertSame(34, Collection::count());

        $this->assertDatabaseHas('categories_translations', ['locale' => 'en', 'name' => 'Beauty & Skin Care']);
        $this->assertDatabaseHas('categories_translations', ['locale' => 'ar', 'name' => 'الجمال والعناية بالبشرة']);
        $this->assertDatabaseHas('parent_collections_translations', ['locale' => 'en', 'name' => 'Face Care']);
        $this->assertDatabaseHas('collections_translations', ['locale' => 'en', 'name' => 'Serums']);
        $this->assertDatabaseHas('collections_translations', ['locale' => 'ar', 'name' => 'سيرومات الوجه']);

        // Collections are active so they are selectable on the product form.
        $this->assertSame(0, Collection::where('status', '!=', 1)->count());

        // A second run must not duplicate anything.
        (new \Database\Seeders\TaxonomySeeder())->run();

        $this->assertSame(6, Category::count());
        $this->assertSame(15, ParentCollection::count());
        $this->assertSame(34, Collection::count());
    }

    public function test_taxonomy_seeder_assigns_products_by_title_keywords()
    {
        [, $vendor] = $this->makeVendor();

        $serum = Product::create([
            'vendor_id'   => $vendor->id,
            'title'       => 'Vitamin C Brightening Serum',
            'description' => 'A serum',
            'price'       => 30,
            'quantity'    => 5,
        ]);

        $massageOil = Product::create([
            'vendor_id'   => $vendor->id,
            'title'       => 'Aromatherapy Massage Oil',
            'description' => 'A massage oil',
            'price'       => 20,
            'quantity'    => 5,
        ]);

        (new \Database\Seeders\TaxonomySeeder())->run();

        $serumCollections = $serum->fresh()->collections()->with('translations')->get();
        $this->assertCount(1, $serumCollections);
        $this->assertSame('Serums', $serumCollections->first()->translate('en')->name);
        $this->assertStringContainsString('Face Care', $serumCollections->first()->getPath());

        $oilCollections = $massageOil->fresh()->collections()->with('translations')->get();
        $this->assertCount(1, $oilCollections);
        $this->assertSame('Body Oils', $oilCollections->first()->translate('en')->name);

        // Re-running keeps a single link per product.
        (new \Database\Seeders\TaxonomySeeder())->run();

        $this->assertSame(1, $serum->fresh()->collections()->count());
        $this->assertSame(1, $massageOil->fresh()->collections()->count());
    }

    public function test_vendor_cannot_access_taxonomy_pages()
    {
        [$vendorUser] = $this->makeVendor();

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.categories.index'))
            ->assertStatus(403);

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.collections.index'))
            ->assertStatus(403);

        $this->actingAs($vendorUser, 'user')
            ->get(route('dashboard.parent-collections.index'))
            ->assertStatus(403);

        $this->actingAs($vendorUser, 'user')
            ->post(route('dashboard.collections.store'), [
                'parent_collection_id' => 1,
                'en'                   => ['name' => 'Nope'],
                'ar'                   => ['name' => 'لا'],
                'status'               => 1,
            ])
            ->assertStatus(403);
    }
}
