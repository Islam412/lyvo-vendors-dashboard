<?php

namespace App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Collection extends Model implements TranslatableContract
{
    use HasFactory, Translatable, SoftDeletes;

    protected $table = 'collections';

    public $translatedAttributes = ['name'];

    protected $guarded = [];

    //relations
    public function parentCollection()
    {
        return $this->belongsTo(ParentCollection::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'collection_product')->withTimestamps();
    }

    //scopes
    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    //helpers
    public function statusBadge()
    {
        return $this->status
            ? '<span class="badge badge-success">' . trans('admin.Active') . '</span>'
            : '<span class="badge badge-danger">' . trans('admin.Inactive') . '</span>';
    }

    public function getPath()
    {
        $parts = [];

        $parentCollection = $this->relationLoaded('parentCollection')
            ? $this->parentCollection
            : $this->parentCollection()->first();

        if ($parentCollection) {
            $category = $parentCollection->relationLoaded('category')
                ? $parentCollection->category
                : $parentCollection->category()->first();

            if ($category) {
                $categoryName = $category->translate(app()->getLocale())->name ?? $category->name;
                if ($categoryName) {
                    $parts[] = $categoryName;
                }
            }

            $parentName = $parentCollection->translate(app()->getLocale())->name ?? $parentCollection->name;
            if ($parentName) {
                $parts[] = $parentName;
            }
        }

        $name = $this->translate(app()->getLocale())->name ?? $this->name;
        if ($name) {
            $parts[] = $name;
        }

        return implode(' / ', $parts);
    }
}
