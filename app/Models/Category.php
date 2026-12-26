<?php

namespace App\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model implements TranslatableContract
{
    use HasFactory, Translatable, SoftDeletes;

    protected $table = 'categories';

    public $translatedAttributes = ['name'];

    protected $guarded = [];

    //relations
    public function parentCollections()
    {
        return $this->hasMany(ParentCollection::class);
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
        return $this->translate(app()->getLocale())->name ?? $this->name;
    }
}
