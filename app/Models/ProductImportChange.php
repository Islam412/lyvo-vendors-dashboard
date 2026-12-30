<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductImportChange extends Model
{
    use HasFactory;

    protected $table = 'product_import_changes';

    public $guarded = [];

    protected $casts = [
        'before'         => 'array',
        'after'          => 'array',
        'row_number'     => 'integer',
        'product_id'     => 'integer',
        'rolled_back_at' => 'datetime',
    ];

    //relations
    public function import()
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    //helpers
    public function beforeTitle()
    {
        if (!empty($this->before['product']['title'])) {
            return $this->before['product']['title'];
        }

        if (!empty($this->after['product']['title'])) {
            return $this->after['product']['title'];
        }

        return null;
    }

    public function afterTitle()
    {
        if (!empty($this->after['product']['title'])) {
            return $this->after['product']['title'];
        }

        return $this->beforeTitle();
    }

    /**
     * Human friendly list of product field changes stored in the snapshots.
     */
    public function changedFields()
    {
        $beforeProduct = (array) ($this->before['product'] ?? []);
        $afterProduct = (array) ($this->after['product'] ?? []);

        $productFields = [
            'title'        => 'Title',
            'description'  => 'Description',
            'sku'          => 'SKU',
            'vendor_sku'   => 'Vendor SKU',
            'price'        => 'Price',
            'quantity'     => 'Quantity',
            'status'       => 'Status',
            'image'        => 'Image',
            'external_id'  => 'External ID',
            'external_sku' => 'External SKU',
            'external_collection_id' => 'External Collection ID',
        ];

        $diffs = [];

        foreach ($productFields as $field => $label) {
            $before = $beforeProduct[$field] ?? null;
            $after = $afterProduct[$field] ?? null;

            if ($this->valuesDiffer($before, $after)) {
                $diffs[] = [
                    'key'    => $field,
                    'label'  => $label,
                    'locale' => null,
                    'before' => $before,
                    'after'  => $after,
                ];
            }
        }

        $beforeTranslations = $this->translationsByLocale($this->before);
        $afterTranslations = $this->translationsByLocale($this->after);

        $locales = array_unique(array_merge(array_keys($beforeTranslations), array_keys($afterTranslations)));

        foreach ($locales as $locale) {
            foreach (['title' => 'Title', 'description' => 'Description'] as $field => $label) {
                $before = $beforeTranslations[$locale][$field] ?? null;
                $after = $afterTranslations[$locale][$field] ?? null;

                if ($this->valuesDiffer($before, $after)) {
                    $diffs[] = [
                        'key'    => $field . '_' . $locale,
                        'label'  => $label,
                        'locale' => strtoupper((string) $locale),
                        'before' => $before,
                        'after'  => $after,
                    ];
                }
            }
        }

        return $diffs;
    }

    /**
     * Before/after counts for related data (translations, images, videos, collections).
     */
    public function relatedSummary()
    {
        $before = (array) ($this->before ?: []);
        $after = (array) ($this->after ?: []);

        $sections = [
            'translations'       => 'Translations',
            'images'             => 'Images',
            'videos'             => 'Videos',
            'collections'        => 'Collections',
        ];

        $summary = [];

        foreach ($sections as $key => $label) {
            $beforeRows = (array) ($before[$key] ?? []);
            $afterRows = (array) ($after[$key] ?? []);

            $summary[] = [
                'key'     => $key,
                'label'   => $label,
                'before'  => count($beforeRows),
                'after'   => count($afterRows),
                'changed' => $this->normalizedRelated($key, $beforeRows) !== $this->normalizedRelated($key, $afterRows),
            ];
        }

        return $summary;
    }

    protected function translationsByLocale($snapshot)
    {
        $rows = (array) (($snapshot ?: [])['translations'] ?? []);
        $byLocale = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $locale = (string) ($row['locale'] ?? '');

            if ($locale === '') {
                continue;
            }

            $byLocale[$locale] = $row;
        }

        return $byLocale;
    }

    protected function normalizedRelated($key, array $rows)
    {
        if ($key === 'collections' || $key === 'parent_collections') {
            $ids = array_map('intval', $rows);
            sort($ids);

            return $ids;
        }

        $defaults = [
            'translations' => ['locale', 'title', 'description'],
            'images'       => ['path', 'original_name', 'mime_type', 'size', 'is_primary', 'sort_order', 'source_url'],
            'videos'       => ['url', 'provider', 'video_id', 'sort_order'],
        ];

        $fields = $defaults[$key] ?? [];
        $normalized = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $item = [];

            foreach ($fields as $field) {
                $value = $row[$field] ?? null;
                $item[$field] = is_scalar($value) || $value === null ? (string) $value : $value;
            }

            $normalized[] = $item;
        }

        return $normalized;
    }

    protected function valuesDiffer($before, $after)
    {
        $normalize = function ($value) {
            if ($value === null) {
                return '';
            }

            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            if (is_numeric($value)) {
                return (string) (0 + $value);
            }

            return trim((string) $value);
        };

        return $normalize($before) !== $normalize($after);
    }
}
