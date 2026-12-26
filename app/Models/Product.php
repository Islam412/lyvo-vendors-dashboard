<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    public $guarded = [];

    protected $casts = [
        'price'       => 'float',
        'quantity'    => 'integer',
        'status'      => 'integer',
        'sale_status' => 'integer',
        'variants'    => 'integer',
        'sort_index'  => 'integer',
        'external_upload_changes'      => 'array',
        'external_upload_requested_at' => 'datetime',
        'external_upload_completed_at' => 'datetime',
    ];

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 0;

    public const SALE_STATUS_NOT_ON_SALE = 0;
    public const SALE_STATUS_ON_SALE = 1;

    public const EXTERNAL_UPLOAD_PENDING = 'pending';
    public const EXTERNAL_UPLOAD_ACTION_CREATE = 'create';
    public const EXTERNAL_UPLOAD_ACTION_UPDATE = 'update';

    //relations
    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function translations()
    {
        return $this->hasMany(ProductTranslation::class);
    }

    public function collections()
    {
        return $this->belongsToMany(Collection::class, 'collection_product')->withTimestamps();
    }

    public function videos()
    {
        return $this->hasMany(ProductVideo::class)->orderBy('sort_order');
    }

    public function imageImports()
    {
        return $this->hasMany(ProductImageImport::class);
    }

    public function externalUploadCompletedBy()
    {
        return $this->belongsTo(User::class, 'external_upload_completed_by');
    }

    //scopes
    public function scopeForVendor($query, $vendorId)
    {
        return $query->where('vendor_id', $vendorId);
    }

    public function scopeAvailable($query)
    {
        return $query->whereHas('vendor', function ($vendor) {
            $vendor->where('status', Vendor::STATUS_ACTIVE);
        });
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopePendingExternalUpload($query)
    {
        return $query->where('external_upload_status', self::EXTERNAL_UPLOAD_PENDING);
    }

    public function scopeExternalUploadCreate($query)
    {
        return $query->pendingExternalUpload()
            ->where('external_upload_action', self::EXTERNAL_UPLOAD_ACTION_CREATE);
    }

    public function scopeExternalUploadUpdate($query)
    {
        return $query->pendingExternalUpload()
            ->where('external_upload_action', self::EXTERNAL_UPLOAD_ACTION_UPDATE);
    }

    public function scopeHasPendingImageImports($query)
    {
        return $query->whereHas('imageImports', function ($imageImports) {
            $imageImports->whereIn('status', [
                ProductImageImport::STATUS_PENDING,
                ProductImageImport::STATUS_PROCESSING,
            ]);
        });
    }

    public function scopeHasFailedImageImports($query)
    {
        return $query->whereHas('imageImports', function ($imageImports) {
            $imageImports->where('status', ProductImageImport::STATUS_FAILED);
        });
    }

    //helpers
    public function translationFor($locale)
    {
        if ($this->relationLoaded('translations')) {
            return $this->translations->firstWhere('locale', $locale);
        }

        return $this->translations()->where('locale', $locale)->first();
    }

    /**
     * Title in the requested locale, falling back to the primary title.
     */
    public function localizedTitle($locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        if ($locale === config('app.fallback_locale', 'en')) {
            return $this->title;
        }

        $translation = $this->translationFor($locale);

        if ($translation && trim((string) $translation->title) !== '') {
            return $translation->title;
        }

        return $this->title;
    }

    /**
     * Description in the requested locale, falling back to the primary description.
     */
    public function localizedDescription($locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        if ($locale === config('app.fallback_locale', 'en')) {
            return $this->description;
        }

        $translation = $this->translationFor($locale);

        if ($translation && trim((string) $translation->description) !== '') {
            return $translation->description;
        }

        return $this->description;
    }

    public function getImageUrl()
    {
        $disk = Storage::disk('public');
        $path = $this->image;

        if (!$path || !$disk->exists($path)) {
            $primary = $this->primaryImage;

            if (!$primary || !$primary->path || !$disk->exists($primary->path)) {
                $primary = $this->images()->get()->first(function ($image) use ($disk) {
                    return $image->path && $disk->exists($image->path);
                });
            }

            $path = $primary ? $primary->path : null;
        }

        return $path ? asset('storage/' . $path) : null;
    }

    public function isActive()
    {
        return (int) $this->status === self::STATUS_ACTIVE;
    }

    public function isPendingExternalUpload(): bool
    {
        return $this->external_upload_status === self::EXTERNAL_UPLOAD_PENDING;
    }

    public function isPendingExternalUploadCreate(): bool
    {
        return $this->isPendingExternalUpload()
            && $this->external_upload_action === self::EXTERNAL_UPLOAD_ACTION_CREATE;
    }

    public function isPendingExternalUploadUpdate(): bool
    {
        return $this->isPendingExternalUpload()
            && $this->external_upload_action === self::EXTERNAL_UPLOAD_ACTION_UPDATE;
    }

    /**
     * Readable list of the fields that changed while the product is pending.
     *
     * @return array<int, string>
     */
    public function externalUploadChangeLabels(): array
    {
        $labels = [
            'sku'            => trans('admin.SKU'),
            'title'          => trans('admin.Title'),
            'title_ar'       => trans('admin.Arabic title'),
            'description'    => trans('admin.Description'),
            'description_ar' => trans('admin.Arabic description'),
            'price'          => trans('admin.Price'),
            'quantity'       => trans('admin.Quantity'),
            'status'         => trans('admin.Status'),
            'customer'       => trans('admin.Customer'),
            'type'           => trans('admin.Type'),
            'sale_status'    => trans('admin.Sale Status'),
            'variants'       => trans('admin.Variants'),
            'currency'       => trans('admin.Currency code'),
            'sort_index'     => trans('admin.Sort by Index'),
            'collections'    => trans('admin.Collections'),
            'images'         => trans('admin.Images'),
            'videos'         => trans('admin.Videos'),
            'translations'   => trans('admin.Translations'),
            'import'         => trans('admin.Imported'),
        ];

        $result = [];
        foreach ((array) ($this->external_upload_changes ?? []) as $change) {
            if (isset($labels[$change])) {
                $result[] = $labels[$change];
            }
        }

        return array_values(array_unique($result));
    }

    public function statusBadge()
    {
        return $this->isActive()
            ? '<span class="badge badge-success">' . trans('admin.Active') . '</span>'
            : '<span class="badge badge-danger">' . trans('admin.Inactive') . '</span>';
    }

    public function quantityBadge()
    {
        if ($this->quantity <= 0) {
            return '<span class="badge badge-danger">' . trans('admin.out of stock') . '</span>';
        }

        if ($this->quantity <= 5) {
            return '<span class="badge badge-warning">' . $this->quantity . ' ' . trans('admin.in stock') . '</span>';
        }

        return '<span class="badge badge-success">' . $this->quantity . ' ' . trans('admin.in stock') . '</span>';
    }
}
