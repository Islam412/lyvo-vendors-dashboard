<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track every image URL imported with a product so downloads can run
     * asynchronously and be retried without re-importing products.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('product_image_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_import_id')->nullable()->constrained('product_imports')->nullOnDelete();
            $table->foreignId('product_image_id')->nullable()->constrained('product_images')->nullOnDelete();
            $table->text('source_url');
            $table->string('url_hash', 64);
            $table->unsignedInteger('position')->default(0);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'url_hash'], 'product_image_imports_product_url_unique');
            $table->index(['status', 'next_retry_at']);
            $table->index('product_import_id');
            $table->index('product_image_id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('product_image_imports');
    }
};
