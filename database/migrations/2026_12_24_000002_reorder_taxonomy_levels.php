<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reorder the taxonomy to match the external source hierarchy:
     *
     *   categories -> parent_collections -> collections -> products
     *
     * Before this migration the middle level was stored in `collections` and
     * the leaf level in `parent_collections`. Existing rows are moved across
     * while keeping their ids and product links intact.
     */
    public function up()
    {
        if (!Schema::hasTable('collections') || !Schema::hasColumn('collections', 'category_id')) {
            return;
        }

        $oldCollections = DB::table('collections')->orderBy('id')->get();
        $oldCollectionTranslations = DB::table('collections_translations')->orderBy('id')->get();
        $oldParentCollections = DB::table('parent_collections')->orderBy('id')->get();
        $oldParentCollectionTranslations = DB::table('parent_collections_translations')->orderBy('id')->get();
        $oldProductLinks = DB::table('parent_collection_product')->orderBy('parent_collection_id')->orderBy('product_id')->get();

        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('parent_collection_product');
        Schema::dropIfExists('parent_collections_translations');
        Schema::dropIfExists('parent_collections');
        Schema::dropIfExists('collections_translations');
        Schema::dropIfExists('collections');

        $this->createTaxonomyTables(true);

        foreach ($oldCollections as $row) {
            DB::table('parent_collections')->insert([
                'id'            => $row->id,
                'category_id'   => $row->category_id,
                'status'        => $row->status,
                'external_id'   => $row->external_id ?? null,
                'external_nuid' => $row->external_nuid ?? null,
                'deleted_at'    => $row->deleted_at ?? null,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        foreach ($oldCollectionTranslations as $row) {
            DB::table('parent_collections_translations')->insert([
                'id'                  => $row->id,
                'parent_collection_id'=> $row->collection_id,
                'locale'              => $row->locale,
                'name'                => $row->name,
                'created_at'          => $row->created_at ?? null,
                'updated_at'          => $row->updated_at ?? null,
            ]);
        }

        foreach ($oldParentCollections as $row) {
            DB::table('collections')->insert([
                'id'                  => $row->id,
                'parent_collection_id'=> $row->collection_id,
                'status'              => $row->status,
                'external_id'         => $row->external_id ?? null,
                'external_nuid'       => $row->external_nuid ?? null,
                'deleted_at'          => $row->deleted_at ?? null,
                'created_at'          => $row->created_at ?? null,
                'updated_at'          => $row->updated_at ?? null,
            ]);
        }

        foreach ($oldParentCollectionTranslations as $row) {
            DB::table('collections_translations')->insert([
                'id'            => $row->id,
                'collection_id' => $row->parent_collection_id,
                'locale'        => $row->locale,
                'name'          => $row->name,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        foreach ($oldProductLinks as $row) {
            DB::table('collection_product')->insert([
                'collection_id' => $row->parent_collection_id,
                'product_id'    => $row->product_id,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the taxonomy reorder.
     */
    public function down()
    {
        if (!Schema::hasTable('collections') || !Schema::hasColumn('collections', 'parent_collection_id')) {
            return;
        }

        $newParentCollections = DB::table('parent_collections')->orderBy('id')->get();
        $newParentCollectionTranslations = DB::table('parent_collections_translations')->orderBy('id')->get();
        $newCollections = DB::table('collections')->orderBy('id')->get();
        $newCollectionTranslations = DB::table('collections_translations')->orderBy('id')->get();
        $newProductLinks = DB::table('collection_product')->orderBy('collection_id')->orderBy('product_id')->get();

        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('collections_translations');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('parent_collections_translations');
        Schema::dropIfExists('parent_collections');

        $this->createTaxonomyTables(false);

        foreach ($newParentCollections as $row) {
            DB::table('collections')->insert([
                'id'            => $row->id,
                'category_id'   => $row->category_id,
                'status'        => $row->status,
                'external_id'   => $row->external_id ?? null,
                'external_nuid' => $row->external_nuid ?? null,
                'deleted_at'    => $row->deleted_at ?? null,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        foreach ($newParentCollectionTranslations as $row) {
            DB::table('collections_translations')->insert([
                'id'            => $row->id,
                'collection_id' => $row->parent_collection_id,
                'locale'        => $row->locale,
                'name'          => $row->name,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        foreach ($newCollections as $row) {
            DB::table('parent_collections')->insert([
                'id'            => $row->id,
                'collection_id' => $row->parent_collection_id,
                'status'        => $row->status,
                'external_id'   => $row->external_id ?? null,
                'external_nuid' => $row->external_nuid ?? null,
                'deleted_at'    => $row->deleted_at ?? null,
                'created_at'    => $row->created_at ?? null,
                'updated_at'    => $row->updated_at ?? null,
            ]);
        }

        foreach ($newCollectionTranslations as $row) {
            DB::table('parent_collections_translations')->insert([
                'id'                  => $row->id,
                'parent_collection_id'=> $row->collection_id,
                'locale'              => $row->locale,
                'name'                => $row->name,
                'created_at'          => $row->created_at ?? null,
                'updated_at'          => $row->updated_at ?? null,
            ]);
        }

        foreach ($newProductLinks as $row) {
            DB::table('parent_collection_product')->insert([
                'parent_collection_id' => $row->collection_id,
                'product_id'           => $row->product_id,
                'created_at'           => $row->created_at ?? null,
                'updated_at'           => $row->updated_at ?? null,
            ]);
        }

        Schema::enableForeignKeyConstraints();
    }

    private function createTaxonomyTables(bool $newOrder)
    {
        if ($newOrder) {
            Schema::create('parent_collections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
                $table->tinyInteger('status')->default(1)->comment('1->active, 0-> un active');
                $table->string('external_id', 100)->nullable()->unique();
                $table->string('external_nuid', 100)->nullable();
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::create('parent_collections_translations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('parent_collection_id');
                $table->string('locale')->index();
                $table->string('name');
                $table->timestamps();

                $table->unique(['parent_collection_id', 'locale'], 'parent_coll_trans_pc_locale_unique');
                $table->foreign('parent_collection_id')->references('id')->on('parent_collections')->onDelete('cascade');
            });

            Schema::create('collections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parent_collection_id')->constrained('parent_collections')->cascadeOnDelete();
                $table->tinyInteger('status')->default(1)->comment('1->active, 0-> un active');
                $table->string('external_id', 100)->nullable()->unique();
                $table->string('external_nuid', 100)->nullable();
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::create('collections_translations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('collection_id');
                $table->string('locale')->index();
                $table->string('name');
                $table->timestamps();

                $table->unique(['collection_id', 'locale']);
                $table->foreign('collection_id')->references('id')->on('collections')->onDelete('cascade');
            });

            Schema::create('collection_product', function (Blueprint $table) {
                $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['collection_id', 'product_id'], 'collection_product_unique');
            });

            return;
        }

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->tinyInteger('status')->default(1)->comment('1->active, 0-> un active');
            $table->string('external_id', 100)->nullable()->unique();
            $table->string('external_nuid', 100)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('collections_translations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('collection_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->timestamps();

            $table->unique(['collection_id', 'locale']);
            $table->foreign('collection_id')->references('id')->on('collections')->onDelete('cascade');
        });

        Schema::create('parent_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->tinyInteger('status')->default(1)->comment('1->active, 0-> un active');
            $table->string('external_id', 100)->nullable()->unique();
            $table->string('external_nuid', 100)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('parent_collections_translations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('parent_collection_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->timestamps();

            $table->unique(['parent_collection_id', 'locale'], 'parent_coll_trans_pc_locale_unique');
            $table->foreign('parent_collection_id')->references('id')->on('parent_collections')->onDelete('cascade');
        });

        Schema::create('parent_collection_product', function (Blueprint $table) {
            $table->foreignId('parent_collection_id')->constrained('parent_collections')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['parent_collection_id', 'product_id'], 'parent_coll_product_unique');
        });
    }
};
