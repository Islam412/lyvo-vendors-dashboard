<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track vendor-created / vendor-edited products that need to be uploaded
     * manually to the external system.
     */
    public function up()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('external_upload_status', 20)->nullable()->after('external_collection_id');
            $table->string('external_upload_action', 20)->nullable()->after('external_upload_status');
            $table->json('external_upload_changes')->nullable()->after('external_upload_action');
            $table->timestamp('external_upload_requested_at')->nullable()->after('external_upload_changes');
            $table->timestamp('external_upload_completed_at')->nullable()->after('external_upload_requested_at');
            $table->foreignId('external_upload_completed_by')->nullable()->after('external_upload_completed_at')
                ->constrained('users')->nullOnDelete();

            $table->index('external_upload_status', 'products_external_upload_status_index');
            $table->index(['external_upload_status', 'external_upload_action'], 'products_external_upload_action_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['external_upload_completed_by']);
            $table->dropIndex('products_external_upload_status_index');
            $table->dropIndex('products_external_upload_action_index');
            $table->dropColumn([
                'external_upload_status',
                'external_upload_action',
                'external_upload_changes',
                'external_upload_requested_at',
                'external_upload_completed_at',
                'external_upload_completed_by',
            ]);
        });
    }
};
