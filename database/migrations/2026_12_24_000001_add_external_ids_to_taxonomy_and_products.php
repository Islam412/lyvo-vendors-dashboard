<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->unique()->after('id');
            $table->string('external_nuid', 100)->nullable()->after('external_id');
        });

        Schema::table('collections', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->unique()->after('id');
            $table->string('external_nuid', 100)->nullable()->after('external_id');
        });

        Schema::table('parent_collections', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->unique()->after('id');
            $table->string('external_nuid', 100)->nullable()->after('external_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('external_collection_id', 100)->nullable()->after('external_sku');
            $table->index('external_collection_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['external_collection_id']);
            $table->dropColumn('external_collection_id');
        });

        Schema::table('parent_collections', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['external_id', 'external_nuid']);
        });

        Schema::table('collections', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['external_id', 'external_nuid']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropColumn(['external_id', 'external_nuid']);
        });
    }
};
