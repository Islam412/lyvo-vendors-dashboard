<?php

namespace App\Jobs;

use App\Models\ProductImageImport;
use App\Services\ProductImageImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Downloads and attaches one imported product image.
 *
 * Retries are scheduled manually by ProductImageImportService (1m, 5m, 15m,
 * 1h, 6h) so the job itself only runs one attempt.
 */
class DownloadProductImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 180;

    public $imageImportId;

    public function __construct($imageImportId)
    {
        $this->imageImportId = (int) $imageImportId;
    }

    public function handle(ProductImageImportService $service)
    {
        $record = ProductImageImport::find($this->imageImportId);

        if (!$record) {
            return;
        }

        $service->process($record);
    }
}
