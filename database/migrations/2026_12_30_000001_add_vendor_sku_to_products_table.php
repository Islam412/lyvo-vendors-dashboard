<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store the vendor/client product SKU separately from the local SKU so it
     * can be sent to the external system as vendor_sku.
     */
    public function up()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('vendor_sku', 100)->nullable()->after('sku');
            $table->index('vendor_sku', 'products_vendor_sku_index');
        });

        // Existing products already use their local SKU as the vendor SKU.
        DB::table('products')
            ->whereNull('vendor_sku')
            ->update(['vendor_sku' => DB::raw('sku')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_vendor_sku_index');
            $table->dropColumn('vendor_sku');
        });
    }
};
