<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TaxonomySeeder extends Seeder
{
    /**
     * Seed the product taxonomy: Category -> Parent Collection -> Collection
     * (with EN/AR names), then attach existing products to the matching
     * collections by title keywords.
     *
     * Idempotent: existing rows are reused by their English name, and product
     * links are added without detaching previous ones. Statuses of existing
     * rows are left untouched; newly created rows are active.
     *
     * @return void
     */
    public function run()
    {
        $collectionsByName = [];

        foreach ($this->taxonomy() as $categoryData) {
            $category = $this->findOrCreateCategory($categoryData);

            foreach ($categoryData['collections'] as $parentCollectionData) {
                $parentCollection = $this->findOrCreateParentCollection($category, $parentCollectionData);

                foreach ($parentCollectionData['parents'] as $collectionData) {
                    $collection = $this->findOrCreateCollection($parentCollection, $collectionData);
                    $collectionsByName[$collectionData['en']] = $collection;
                }
            }
        }

        $assigned = $this->assignProductsToCollections($collectionsByName);

        if ($this->command) {
            $this->command->info('Taxonomy seeded. Products assigned to collections: ' . $assigned);
        }
    }

    private function taxonomy()
    {
        return [
            [
                'en' => 'Fashion', 'ar' => 'أزياء',
                'collections' => [
                    ['en' => 'Women', 'ar' => 'نسائي', 'parents' => [
                        ['en' => 'Dresses', 'ar' => 'فساتين'],
                        ['en' => 'Summer Essentials', 'ar' => 'أساسيات الصيف'],
                    ]],
                    ['en' => 'Men', 'ar' => 'رجالي', 'parents' => [
                        ['en' => 'Shirts', 'ar' => 'قمصان'],
                        ['en' => 'Pants', 'ar' => 'بناطيل'],
                    ]],
                    ['en' => 'T-Shirts', 'ar' => 'تيشرتات', 'parents' => [
                        ['en' => 'Basic T-Shirts', 'ar' => 'تيشرتات أساسية'],
                        ['en' => 'Printed T-Shirts', 'ar' => 'تيشرتات مطبوعة'],
                    ]],
                ],
            ],
            [
                'en' => 'Electronics', 'ar' => 'إلكترونيات',
                'collections' => [
                    ['en' => 'Phones', 'ar' => 'هواتف', 'parents' => [
                        ['en' => 'Latest Phones', 'ar' => 'أحدث الهواتف'],
                        ['en' => 'Phone Accessories', 'ar' => 'إكسسوارات الهواتف'],
                    ]],
                    ['en' => 'Audio', 'ar' => 'صوتيات', 'parents' => [
                        ['en' => 'Headphones', 'ar' => 'سماعات'],
                        ['en' => 'Speakers', 'ar' => 'مكبرات صوت'],
                    ]],
                ],
            ],
            [
                'en' => 'Home & Kitchen', 'ar' => 'المنزل والمطبخ',
                'collections' => [
                    ['en' => 'Kitchen', 'ar' => 'المطبخ', 'parents' => [
                        ['en' => 'Cookware', 'ar' => 'أواني الطبخ'],
                        ['en' => 'Kitchen Appliances', 'ar' => 'أجهزة المطبخ'],
                    ]],
                    ['en' => 'Home Decor', 'ar' => 'ديكور المنزل', 'parents' => [
                        ['en' => 'Lighting', 'ar' => 'الإضاءة'],
                        ['en' => 'Furniture', 'ar' => 'الأثاث'],
                    ]],
                ],
            ],
            [
                'en' => 'Beauty & Skin Care', 'ar' => 'الجمال والعناية بالبشرة',
                'collections' => [
                    ['en' => 'Face Care', 'ar' => 'العناية بالوجه', 'parents' => [
                        ['en' => 'Serums', 'ar' => 'سيرومات الوجه'],
                        ['en' => 'Face Oils', 'ar' => 'زيوت الوجه'],
                        ['en' => 'Moisturizers', 'ar' => 'المرطبات'],
                        ['en' => 'Cleansers', 'ar' => 'المنظفات'],
                        ['en' => 'Masks', 'ar' => 'الماسكات'],
                        ['en' => 'Toners', 'ar' => 'التونر'],
                    ]],
                    ['en' => 'Body Care', 'ar' => 'العناية بالجسم', 'parents' => [
                        ['en' => 'Body Lotions', 'ar' => 'لوشن الجسم'],
                        ['en' => 'Body Oils', 'ar' => 'زيوت الجسم'],
                        ['en' => 'Lip Care', 'ar' => 'العناية بالشفاه'],
                    ]],
                    ['en' => 'Sun Care', 'ar' => 'الحماية من الشمس', 'parents' => [
                        ['en' => 'Sunscreens', 'ar' => 'واقيات الشمس'],
                    ]],
                    ['en' => 'Tools & Accessories', 'ar' => 'أدوات وإكسسوارات', 'parents' => [
                        ['en' => 'Face Tools', 'ar' => 'أدوات الوجه'],
                        ['en' => 'Makeup Brushes', 'ar' => 'فرش المكياج'],
                    ]],
                ],
            ],
            [
                'en' => 'Sports & Fitness', 'ar' => 'رياضة ولياقة',
                'collections' => [
                    ['en' => 'Fitness', 'ar' => 'اللياقة البدنية', 'parents' => [
                        ['en' => 'Yoga Gear', 'ar' => 'معدات اليوجا'],
                        ['en' => 'Weights', 'ar' => 'الأوزان'],
                    ]],
                    ['en' => 'Outdoor', 'ar' => 'أنشطة خارجية', 'parents' => [
                        ['en' => 'Camping', 'ar' => 'التخييم'],
                        ['en' => 'Cycling', 'ar' => 'الدراجات'],
                    ]],
                ],
            ],
            [
                'en' => 'Books & Stationery', 'ar' => 'كتب وقرطاسية',
                'collections' => [
                    ['en' => 'Books', 'ar' => 'الكتب', 'parents' => [
                        ['en' => 'Fiction', 'ar' => 'الروايات'],
                        ['en' => 'Non-Fiction', 'ar' => 'الكتب المعرفية'],
                    ]],
                    ['en' => 'Stationery', 'ar' => 'القرطاسية', 'parents' => [
                        ['en' => 'Notebooks', 'ar' => 'الدفاتر'],
                        ['en' => 'Pens', 'ar' => 'الأقلام'],
                    ]],
                ],
            ],
        ];
    }

    private function findOrCreateCategory(array $data)
    {
        return Category::whereHas('translations', function ($query) use ($data) {
            $query->where('locale', 'en')->where('name', $data['en']);
        })->first() ?: Category::create([
            'status' => 1,
            'en'     => ['name' => $data['en']],
            'ar'     => ['name' => $data['ar']],
        ]);
    }

    private function findOrCreateParentCollection(Category $category, array $data)
    {
        return ParentCollection::where('category_id', $category->id)
            ->whereHas('translations', function ($query) use ($data) {
                $query->where('locale', 'en')->where('name', $data['en']);
            })
            ->first() ?: ParentCollection::create([
                'category_id' => $category->id,
                'status'      => 1,
                'en'          => ['name' => $data['en']],
                'ar'          => ['name' => $data['ar']],
            ]);
    }

    private function findOrCreateCollection(ParentCollection $parentCollection, array $data)
    {
        return Collection::where('parent_collection_id', $parentCollection->id)
            ->whereHas('translations', function ($query) use ($data) {
                $query->where('locale', 'en')->where('name', $data['en']);
            })
            ->first() ?: Collection::create([
                'parent_collection_id' => $parentCollection->id,
                'status'               => 1,
                'en'                   => ['name' => $data['en']],
                'ar'                   => ['name' => $data['ar']],
            ]);
    }

    /**
     * Attach products to collections by matching title keywords.
     * Rules are ordered from the most specific to the most general.
     */
    private function assignProductsToCollections(array $collectionsByName)
    {
        $rules = [
            [['brush'], ['Makeup Brushes']],
            [['roller', 'gua sha'], ['Face Tools']],
            [['sunscreen', 'spf'], ['Sunscreens']],
            [['lip'], ['Lip Care']],
            [['serum'], ['Serums']],
            [['toner', 'mist'], ['Toners']],
            [['cleanser', 'cleansing', 'micellar', 'scrub', 'balm'], ['Cleansers']],
            [['mask'], ['Masks']],
            [['body lotion', 'butter'], ['Body Lotions']],
            [['body oil', 'massage'], ['Body Oils']],
            [['cream', 'moisturizer', 'moisturising', 'moisturizing'], ['Moisturizers']],
            [['oil'], ['Face Oils']],
            [['routine'], ['Serums', 'Moisturizers', 'Cleansers']],
            [['electronics'], ['Latest Phones']],
            [['home'], ['Cookware']],
            [['fashion'], ['Summer Essentials']],
            [['books'], ['Fiction']],
        ];

        $assigned = 0;

        foreach (Product::all() as $product) {
            $title = Str::lower((string) $product->title);
            $collectionIds = [];

            foreach ($rules as [$keywords, $collectionNames]) {
                $matched = false;

                foreach ($keywords as $keyword) {
                    if (Str::contains($title, $keyword)) {
                        $matched = true;
                        break;
                    }
                }

                if ($matched) {
                    foreach ($collectionNames as $collectionName) {
                        if (isset($collectionsByName[$collectionName])) {
                            $collectionIds[] = $collectionsByName[$collectionName]->id;
                        }
                    }
                    break;
                }
            }

            if ($collectionIds) {
                $product->collections()->syncWithoutDetaching(array_unique($collectionIds));
                $assigned++;
            }
        }

        return $assigned;
    }
}
