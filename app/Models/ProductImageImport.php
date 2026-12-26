<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductImageImport extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    /**
     * Delays before each automatic retry (minutes).
     *
     * Attempt 1 is the initial download; the following 5 attempts happen at
     * 1m, 5m, 15m, 1h and 6h. After the 6th attempt fails the image is final.
     */
    public const RETRY_DELAYS_MINUTES = [1, 5, 15, 60, 360];

    public const MAX_ATTEMPTS = 6;

    protected $table = 'product_image_imports';

    public $guarded = [];

    protected $casts = [
        'attempts'       => 'integer',
        'position'       => 'integer',
        'next_retry_at'  => 'datetime',
        'last_attempt_at' => 'datetime',
        'completed_at'   => 'datetime',
    ];

    //relations
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productImport()
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }

    public function productImage()
    {
        return $this->belongsTo(ProductImage::class, 'product_image_id');
    }

    //scopes
    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeProcessing($query)
    {
        return $query->where('status', self::STATUS_PROCESSING);
    }

    public function scopeInProgress($query)
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_PROCESSING]);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    //helpers
    public static function urlHash($url): string
    {
        return hash('sha256', trim((string) $url));
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }

    public function hasAttemptsRemaining(): bool
    {
        return (int) $this->attempts < self::MAX_ATTEMPTS;
    }

    /**
     * Delay (minutes) to apply after the current attempt count.
     */
    public function retryDelayMinutes(): ?int
    {
        if ((int) $this->attempts >= self::MAX_ATTEMPTS) {
            return null;
        }

        $index = max(0, (int) $this->attempts - 1);

        return self::RETRY_DELAYS_MINUTES[$index] ?? null;
    }

    public function statusLabel(): string
    {
        $labels = [
            self::STATUS_PENDING    => trans('admin.Pending'),
            self::STATUS_PROCESSING => trans('admin.Processing'),
            self::STATUS_COMPLETED  => trans('admin.Completed'),
            self::STATUS_FAILED     => trans('admin.Failed'),
        ];

        return $labels[$this->status] ?? (string) $this->status;
    }
}
