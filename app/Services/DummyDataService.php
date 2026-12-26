<?php

namespace App\Services;

use Database\Seeders\LaratrustSeeder;
use Database\Seeders\MultivendorSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generates the built-in demo dataset (vendors, products, placeholder images
 * and taxonomy) for testing the dashboard without network access.
 */
class DummyDataService
{
    protected SystemResetService $resetService;

    public function __construct(SystemResetService $resetService)
    {
        $this->resetService = $resetService;
    }

    /**
     * @return array{success:bool,message:?string,created:array<string,int>,reset_report:?array,counts:array<string,int>}
     */
    public function generate(bool $replaceExisting = false, ?int $protectUserId = null): array
    {
        $resetReport = null;

        if ($replaceExisting) {
            $result = $this->resetService->reset($this->resetService->groupKeys(), $protectUserId);

            if (empty($result['success'])) {
                return [
                    'success'      => false,
                    'message'      => $result['message'],
                    'created'      => [],
                    'reset_report' => null,
                    'counts'       => $this->counts(),
                ];
            }

            $resetReport = $result['report'];
        }

        $before = $this->counts();

        // Make sure all product permissions exist so the demo vendor accounts
        // can log in and use the dashboard right away.
        (new LaratrustSeeder())->run();

        // Build placeholder images locally instead of downloading remote photos.
        (new MultivendorSeeder(false))->run();
        (new TaxonomySeeder())->run();

        $after = $this->counts();
        $created = [];

        foreach ($after as $key => $count) {
            $created[$key] = max(0, $count - ($before[$key] ?? 0));
        }

        return [
            'success'      => true,
            'message'      => null,
            'created'      => $created,
            'reset_report' => $resetReport,
            'counts'       => $after,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $tables = [
            'vendors'            => 'vendors',
            'products'           => 'products',
            'categories'         => 'categories',
            'parent_collections' => 'parent_collections',
            'collections'        => 'collections',
        ];

        $counts = [];

        foreach ($tables as $key => $table) {
            $counts[$key] = Schema::hasTable($table) ? DB::table($table)->count() : 0;
        }

        return $counts;
    }
}
