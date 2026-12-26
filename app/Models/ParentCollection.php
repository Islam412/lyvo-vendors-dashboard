<?php

namespace App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParentCollection extends Model implements TranslatableContract
{
    use HasFactory, Translatable, SoftDeletes;

    protected $table = 'parent_collections';

    public $translatedAttributes = ['name'];

    protected $guarded = [];

    //relations
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function collections()
    {
        return $this->hasMany(Collection::class);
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

        $category = $this->relationLoaded('category') ? $this->category : $this->category()->first();

        if ($category) {
            $categoryName = $category->translate(app()->getLocale())->name ?? $category->name;
            if ($categoryName) {
                $parts[] = $categoryName;
            }
        }

        $name = $this->translate(app()->getLocale())->name ?? $this->name;
        if ($name) {
            $parts[] = $name;
        }

        return implode(' / ', $parts);
    }
}
