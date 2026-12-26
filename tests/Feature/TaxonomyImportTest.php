<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Permission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TaxonomyImportTest extends TestCase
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

    private function makeAdmin()
    {
        foreach (['categories', 'collections', 'parent-collections', 'products', 'vendors'] as $module) {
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

        return User::create([
            'name'     => 'Admin',
            'username' => 'admin' . uniqid(),
            'email'    => 'admin' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
            'super'    => 1,
        ]);
    }

    private function categoryRows()
    {
        return [
            [
                'NUid'             => 'cat-nuid-23',
                'id'               => 23,
                'name_en'          => 'Home And Appliances',
                'name_ar'          => 'المنزل والأجهزة',
                'description_en'   => 'ignored description',
                'showtocustomers'  => 1,
                'showinfilter'     => 1,
                'skiplayeronclick' => 1,
                'refparentid'      => '',
            ],
            [
                'NUid'             => 'cat-nuid-4',
                'id'               => 4,
                'name_en'          => 'Electronics',
                'name_ar'          => 'الإلكترونيات',
                'description_en'   => 'ignored',
                'showtocustomers'  => 1,
                'showinfilter'     => 1,
                'skiplayeronclick' => '',
                'refparentid'      => '',
            ],
        ];
    }

    private function parentCollectionRows($parentId = 23, $furnitureName = 'Furniture')
    {
        return [
            [
                'NUid'             => 'pc-nuid-furniture',
                'id'               => 'FURNITURE',
                'name_en'          => $furnitureName,
                'name_ar'          => 'الأثاث',
                'description_en'   => 'ignored',
                'showtocustomers'  => 1,
                'showinfilter'     => 1,
                'skiplayeronclick' => '',
                'refparentid'      => $parentId,
            ],
            [
                'NUid'         => 'pc-nuid-orphan',
                'id'           => 'ORPHAN',
                'name_en'      => 'Orphan Parent',
                'name_ar'      => 'أصل يتيم',
                'refparentid'  => '',
            ],
        ];
    }

    private function collectionRows($parentId = 'FURNITURE', $mattressName = 'Mattresses')
    {
        return [
            [
                'NUid'             => 'col-nuid-225',
                'id'               => 225,
                'name_en'          => $mattressName,
                'name_ar'          => 'المراتب',
                'description_en'   => 'ignored',
                'showtocustomers'  => 1,
                'showinfilter'     => 1,
                'skiplayeronclick' => '',
                'refparentid'      => $parentId,
            ],
            [
                'NUid'        => 'col-nuid-226',
                'id'          => 226,
                'name_en'     => 'Orphan Leaf',
                'name_ar'     => 'ورقة يتيمة',
                'refparentid' => 'MISSING_PARENT',
            ],
        ];
    }

    public function test_taxonomy_sheets_import_in_order_and_store_external_ids_and_hierarchy()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.categories.import'), ['rows' => $this->categoryRows()])
            ->assertOk()
            ->assertJson(['created' => 2, 'updated' => 0, 'failed' => 0]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.parent-collections.import'), ['rows' => $this->parentCollectionRows()])
            ->assertOk()
            ->assertJson(['created' => 1, 'updated' => 0, 'failed' => 1]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.collections.import'), ['rows' => $this->collectionRows()])
            ->assertOk()
            ->assertJson(['created' => 1, 'updated' => 0, 'failed' => 1]);

        $category = Category::where('external_id', '23')->firstOrFail();
        $this->assertSame('cat-nuid-23', $category->external_nuid);
        $this->assertSame(1, (int) $category->status);
        $this->assertSame('Home And Appliances', $category->translate('en')->name);
        $this->assertSame('المنزل والأجهزة', $category->translate('ar')->name);

        // parentcollection.xlsx -> parent_collections (middle level, belongs to a category).
        $parentCollection = ParentCollection::where('external_id', 'FURNITURE')->firstOrFail();
        $this->assertSame($category->id, $parentCollection->category_id);
        $this->assertSame('pc-nuid-furniture', $parentCollection->external_nuid);
        $this->assertSame('Furniture', $parentCollection->translate('en')->name);
        $this->assertSame('الأثاث', $parentCollection->translate('ar')->name);

        // collection.xlsx -> collections (leaf level, belongs to a parent collection).
        $collection = Collection::where('external_id', '225')->firstOrFail();
        $this->assertSame($parentCollection->id, $collection->parent_collection_id);
        $this->assertSame('col-nuid-225', $collection->external_nuid);
        $this->assertSame('Mattresses', $collection->translate('en')->name);
        $this->assertSame('المراتب', $collection->translate('ar')->name);

        // Rows without a valid parent are skipped with clear row errors.
        $this->assertNull(ParentCollection::where('external_id', 'ORPHAN')->first());
        $this->assertNull(Collection::where('external_id', '226')->first());
        $this->assertSame(1, ParentCollection::count());
        $this->assertSame(1, Collection::count());
    }

    public function test_reimport_updates_names_status_nuid_and_parent_relation_by_external_id()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.categories.import'), ['rows' => $this->categoryRows()])
            ->assertOk();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.parent-collections.import'), ['rows' => $this->parentCollectionRows()])
            ->assertOk();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.collections.import'), ['rows' => $this->collectionRows()])
            ->assertOk();

        $category23 = Category::where('external_id', '23')->firstOrFail();
        $category4 = Category::where('external_id', '4')->firstOrFail();
        $parentCollection = ParentCollection::where('external_id', 'FURNITURE')->firstOrFail();
        $collection = Collection::where('external_id', '225')->firstOrFail();

        // Simulate manual/local changes that the next sync must overwrite.
        $category23->update(['status' => 0]);
        $parentCollection->update(['status' => 0, 'external_nuid' => 'old-nuid']);
        $collection->update(['status' => 0]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.categories.import'), ['rows' => $this->categoryRows()])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 2, 'failed' => 0]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.parent-collections.import'), [
                'rows' => $this->parentCollectionRows(4, 'Furniture Updated'),
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1, 'failed' => 1]);

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.collections.import'), [
                'rows' => $this->collectionRows('FURNITURE', 'Mattresses Updated'),
            ])
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1, 'failed' => 1]);

        $this->assertSame(2, Category::count());
        $this->assertSame(1, ParentCollection::count());
        $this->assertSame(1, Collection::count());

        $category23->refresh();
        $parentCollection->refresh();
        $collection->refresh();

        $this->assertSame(1, (int) $category23->status);
        $this->assertSame(1, (int) $parentCollection->status);
        $this->assertSame(1, (int) $collection->status);
        $this->assertSame($category4->id, $parentCollection->category_id);
        $this->assertSame('Furniture Updated', $parentCollection->translate('en')->name);
        $this->assertSame('pc-nuid-furniture', $parentCollection->external_nuid);
        $this->assertSame('Mattresses Updated', $collection->translate('en')->name);
        $this->assertSame($parentCollection->id, $collection->parent_collection_id);
    }

    public function test_blank_arabic_name_falls_back_to_english_on_taxonomy_import()
    {
        $admin = $this->makeAdmin();

        $rows = $this->categoryRows();
        $rows[0]['name_ar'] = '';

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.categories.import'), ['rows' => $rows])
            ->assertOk()
            ->assertJson(['created' => 2, 'failed' => 0]);

        $category = Category::where('external_id', '23')->firstOrFail();
        $this->assertSame('Home And Appliances', $category->translate('en')->name);
        $this->assertSame('Home And Appliances', $category->translate('ar')->name);
    }

    public function test_taxonomy_sheet_requires_id_name_and_parent_columns()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->postJson(route('dashboard.sync.parent-collections.import'), [
                'rows' => [
                    ['id' => 'A', 'name_en' => 'Alpha'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->assertSame(0, ParentCollection::count());
    }

    public function test_each_taxonomy_index_links_to_its_import_page_and_pages_render()
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.categories.index'))
            ->assertOk()
            ->assertSee(route('dashboard.categories.import'), false)
            ->assertSee(trans('admin.Import Categories'));

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.parent-collections.index'))
            ->assertOk()
            ->assertSee(route('dashboard.parent-collections.import'), false)
            ->assertSee(trans('admin.Import Parent Collections'));

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.collections.index'))
            ->assertOk()
            ->assertSee(route('dashboard.collections.import'), false)
            ->assertSee(trans('admin.Import Collections'));

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.categories.import'))
            ->assertOk()
            ->assertSee(trans('admin.Import Categories'))
            ->assertSee(json_encode(route('dashboard.sync.categories.import')), false);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.parent-collections.import'))
            ->assertOk()
            ->assertSee(trans('admin.Import Parent Collections'))
            ->assertSee(json_encode(route('dashboard.sync.parent-collections.import')), false);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.collections.import'))
            ->assertOk()
            ->assertSee(trans('admin.Import Collections'))
            ->assertSee(json_encode(route('dashboard.sync.collections.import')), false);
    }

    public function test_taxonomy_import_pages_require_the_section_create_permission()
    {
        $this->makeAdmin();

        $plainUser = User::create([
            'name'     => 'No Permissions',
            'username' => 'plain' . uniqid(),
            'email'    => 'plain' . uniqid() . '@test.local',
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($plainUser, 'user')
            ->get(route('dashboard.categories.import'))
            ->assertStatus(403);

        $this->actingAs($plainUser, 'user')
            ->get(route('dashboard.parent-collections.import'))
            ->assertStatus(403);

        $this->actingAs($plainUser, 'user')
            ->get(route('dashboard.collections.import'))
            ->assertStatus(403);
    }

    public function test_taxonomy_screens_show_external_ids_as_read_only()
    {
        $admin = $this->makeAdmin();

        $category = Category::create([
            'status'        => 1,
            'external_id'   => '23',
            'external_nuid' => 'cat-nuid-23',
            'en'            => ['name' => 'Home'],
            'ar'            => ['name' => 'المنزل'],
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
            'external_id'   => '225',
            'external_nuid' => 'col-nuid-225',
            'en'            => ['name' => 'Mattresses'],
            'ar'            => ['name' => 'المراتب'],
        ]);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.categories.index'))
            ->assertOk()
            ->assertSee('cat-nuid-23');

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.categories.edit', $category->id))
            ->assertOk()
            ->assertSee('value="23" readonly', false)
            ->assertSee('value="cat-nuid-23" readonly', false);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.parent-collections.index'))
            ->assertOk()
            ->assertSee('FURNITURE')
            ->assertSee('pc-nuid-furniture');

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.parent-collections.edit', $parentCollection->id))
            ->assertOk()
            ->assertSee('value="FURNITURE" readonly', false)
            ->assertSee('value="pc-nuid-furniture" readonly', false);

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.collections.index'))
            ->assertOk()
            ->assertSee('225')
            ->assertSee('col-nuid-225');

        $this->actingAs($admin, 'user')
            ->get(route('dashboard.collections.edit', $leaf->id))
            ->assertOk()
            ->assertSee('value="225" readonly', false)
            ->assertSee('value="col-nuid-225" readonly', false);
    }
}
