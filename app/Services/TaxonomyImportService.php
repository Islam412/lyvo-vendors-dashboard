<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Collection;
use App\Models\ParentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Imports the external taxonomy workbooks in their required order:
 *
 *   category.xlsx         -> categories
 *   parentcollection.xlsx -> parent_collections (level 2, belongs to a category)
 *   collection.xlsx       -> collections (level 3, attached to products)
 *
 * Rows are matched by their external id so re-importing updates names,
 * parent relation, status and external NUid instead of duplicating rows.
 * Description and display-flag columns from the source sheets are ignored.
 */
class TaxonomyImportService
{
    public const MAX_ROWS = 5000;

    private const ID_ALIASES = ['id'];
    private const NUID_ALIASES = ['nuid', 'nu_id', 'n_uid'];
    private const NAME_EN_ALIASES = ['name_en', 'name en', 'english_name'];
    private const NAME_AR_ALIASES = ['name_ar', 'name ar', 'arabic_name', 'name_ar_'];
    private const PARENT_ALIASES = ['refparentid', 'ref_parent_id', 'ref_parentid', 'parent_id', 'parentid'];

    public function importCategories(array $rows)
    {
        return $this->importLevel($rows, 'category', [
            'id'       => self::ID_ALIASES,
            'nuid'     => self::NUID_ALIASES,
            'name_en'  => self::NAME_EN_ALIASES,
            'name_ar'  => self::NAME_AR_ALIASES,
        ]);
    }

    public function importParentCollections(array $rows)
    {
        return $this->importLevel($rows, 'parentcollection', [
            'id'       => self::ID_ALIASES,
            'nuid'     => self::NUID_ALIASES,
            'name_en'  => self::NAME_EN_ALIASES,
            'name_ar'  => self::NAME_AR_ALIASES,
            'parent'   => self::PARENT_ALIASES,
        ]);
    }

    public function importCollections(array $rows)
    {
        return $this->importLevel($rows, 'collection', [
            'id'       => self::ID_ALIASES,
            'nuid'     => self::NUID_ALIASES,
            'name_en'  => self::NAME_EN_ALIASES,
            'name_ar'  => self::NAME_AR_ALIASES,
            'parent'   => self::PARENT_ALIASES,
        ]);
    }

    /**
     * Import a single taxonomy level.
     *
     * @param  array  $rows
     * @param  string $level  category | parentcollection | collection
     * @param  array  $aliases  normalized field => accepted sheet headers
     * @return array
     */
    private function importLevel(array $rows, $level, array $aliases)
    {
        $rows = array_values($rows);

        if (!$rows) {
            throw ValidationException::withMessages([
                'file' => [trans('admin.The file contains no rows')],
            ]);
        }

        $availableKeys = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            foreach ($row as $key => $value) {
                $availableKeys[$this->normalizeKey($key)] = true;
            }
        }

        $requiredColumns = $level === 'category'
            ? ['id' => 'id', 'name_en' => 'name_en']
            : ['id' => 'id', 'name_en' => 'name_en', 'parent' => 'refparentid'];

        $missing = [];

        foreach ($requiredColumns as $field => $label) {
            $found = false;

            foreach ($aliases[$field] as $alias) {
                if (isset($availableKeys[$alias])) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $missing[] = $label;
            }
        }

        if ($missing) {
            throw ValidationException::withMessages([
                'file' => [trans('admin.Missing required column: :column', ['column' => implode(', ', $missing)])],
            ]);
        }

        $summary = [
            'total'    => count($rows),
            'created'  => 0,
            'updated'  => 0,
            'failed'   => 0,
            'errors'   => [],
            'warnings' => [],
        ];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            if (!is_array($row)) {
                $this->addError($summary, $rowNumber, '', trans('admin.Invalid row data'));
                continue;
            }

            $data = $this->normalizeRow($row, $aliases);
            $name = $data['name_en'] !== '' ? $data['name_en'] : $data['id'];

            if ($data['id'] === '') {
                $this->addError($summary, $rowNumber, $name, trans('admin.:field is required.', ['field' => 'id']));
                continue;
            }

            if (mb_strlen($data['id'], 'UTF-8') > 100) {
                $this->addError($summary, $rowNumber, $name, trans('admin.The :field may not be greater than :max characters.', ['field' => 'id', 'max' => 100]));
                continue;
            }

            if ($data['name_en'] === '') {
                $this->addError($summary, $rowNumber, $name, trans('admin.:field is required.', ['field' => 'name_en']));
                continue;
            }

            if (mb_strlen($data['name_en'], 'UTF-8') > 255 || mb_strlen($data['name_ar'], 'UTF-8') > 255) {
                $this->addError($summary, $rowNumber, $name, trans('admin.The :field may not be greater than :max characters.', ['field' => 'name_en', 'max' => 255]));
                continue;
            }

            if ($data['nuid'] !== '' && mb_strlen($data['nuid'], 'UTF-8') > 100) {
                $this->addError($summary, $rowNumber, $name, trans('admin.The :field may not be greater than :max characters.', ['field' => 'NUid', 'max' => 100]));
                continue;
            }

            if ($level !== 'category' && $data['parent'] === '') {
                $this->addError($summary, $rowNumber, $name, trans('admin.Parent reference is missing.'));
                continue;
            }

            if ($level !== 'category' && mb_strlen($data['parent'], 'UTF-8') > 100) {
                $this->addError($summary, $rowNumber, $name, trans('admin.The :field may not be greater than :max characters.', ['field' => 'refparentid', 'max' => 100]));
                continue;
            }

            $nameAr = $data['name_ar'] !== '' ? $data['name_ar'] : $data['name_en'];
            $nuid = $data['nuid'] !== '' ? $data['nuid'] : null;

            try {
                $result = DB::transaction(function () use ($level, $data, $nameAr, $nuid) {
                    if ($level === 'category') {
                        return $this->upsertCategory($data['id'], $nuid, $data['name_en'], $nameAr);
                    }

                    if ($level === 'parentcollection') {
                        $category = Category::where('external_id', $data['parent'])->first();

                        if (!$category) {
                            return 'missing-category';
                        }

                        return $this->upsertParentCollection($category->id, $data['id'], $nuid, $data['name_en'], $nameAr);
                    }

                    $parentCollection = ParentCollection::where('external_id', $data['parent'])->first();

                    if (!$parentCollection) {
                        return 'missing-parent-collection';
                    }

                    return $this->upsertCollection($parentCollection->id, $data['id'], $nuid, $data['name_en'], $nameAr);
                });
            } catch (\Throwable $e) {
                $this->addError($summary, $rowNumber, $name, $e->getMessage());
                continue;
            }

            if ($result === 'missing-category' || $result === 'missing-parent-collection') {
                $this->addError($summary, $rowNumber, $name, trans('admin.Parent not found for refparentid :id', ['id' => $data['parent']]));
                continue;
            }

            if ($result === 'created') {
                $summary['created']++;
            } else {
                $summary['updated']++;
            }
        }

        return $summary;
    }

    private function upsertCategory($externalId, $externalNuid, $nameEn, $nameAr)
    {
        $category = Category::withTrashed()->where('external_id', $externalId)->first();
        $action = $category ? 'updated' : 'created';

        if (!$category) {
            $category = new Category();
        } elseif ($category->trashed()) {
            $category->restore();
        }

        $category->fill([
            'status'        => 1,
            'external_id'   => $externalId,
            'external_nuid' => $externalNuid,
            'en'            => ['name' => $nameEn],
            'ar'            => ['name' => $nameAr],
        ])->save();

        return $action;
    }

    private function upsertParentCollection($categoryId, $externalId, $externalNuid, $nameEn, $nameAr)
    {
        $parentCollection = ParentCollection::withTrashed()->where('external_id', $externalId)->first();
        $action = $parentCollection ? 'updated' : 'created';

        if (!$parentCollection) {
            $parentCollection = new ParentCollection();
        } elseif ($parentCollection->trashed()) {
            $parentCollection->restore();
        }

        $parentCollection->fill([
            'category_id'   => $categoryId,
            'status'        => 1,
            'external_id'   => $externalId,
            'external_nuid' => $externalNuid,
            'en'            => ['name' => $nameEn],
            'ar'            => ['name' => $nameAr],
        ])->save();

        return $action;
    }

    private function upsertCollection($parentCollectionId, $externalId, $externalNuid, $nameEn, $nameAr)
    {
        $collection = Collection::withTrashed()->where('external_id', $externalId)->first();
        $action = $collection ? 'updated' : 'created';

        if (!$collection) {
            $collection = new Collection();
        } elseif ($collection->trashed()) {
            $collection->restore();
        }

        $collection->fill([
            'parent_collection_id' => $parentCollectionId,
            'status'               => 1,
            'external_id'          => $externalId,
            'external_nuid'        => $externalNuid,
            'en'                   => ['name' => $nameEn],
            'ar'                   => ['name' => $nameAr],
        ])->save();

        return $action;
    }

    private function normalizeRow(array $row, array $aliases)
    {
        $normalizedKeys = [];

        foreach ($row as $key => $value) {
            $normalizedKeys[$this->normalizeKey($key)] = $value;
        }

        $data = [
            'id'      => '',
            'nuid'    => '',
            'name_en' => '',
            'name_ar' => '',
            'parent'  => '',
        ];

        foreach ($aliases as $field => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $normalizedKeys)) {
                    $data[$field] = $normalizedKeys[$key];
                    break;
                }
            }
        }

        $data['id'] = $this->normalizeIdentifier($data['id']);
        $data['nuid'] = $this->normalizeIdentifier($data['nuid']);
        $data['parent'] = $this->normalizeIdentifier($data['parent']);
        $data['name_en'] = trim((string) $data['name_en']);
        $data['name_ar'] = trim((string) $data['name_ar']);

        return $data;
    }

    private function normalizeKey($key)
    {
        $key = preg_replace('/^\xEF\xBB\xBF/', '', (string) $key);

        return trim(mb_strtolower($key, 'UTF-8'));
    }

    /**
     * Keep external ids as plain strings even when Excel sends numbers.
     */
    private function normalizeIdentifier($value)
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) && is_finite($value) && floor($value) == $value) {
            return (string) (int) $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return trim((string) $value);
    }

    private function addError(array &$summary, $rowNumber, $name, $message)
    {
        $summary['failed']++;
        $summary['errors'][] = [
            'row'     => $rowNumber,
            'name'    => (string) $name,
            'message' => $message,
        ];
    }
}
