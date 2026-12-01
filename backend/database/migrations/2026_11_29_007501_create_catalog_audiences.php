<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_audiences', function (Blueprint $table): void {
            $table->id();

            $table->string('slug', 64)->unique();

            $table->string('name', 120);
            $table->string('name_ru', 120);

            $table->boolean('is_active')->default(false);

            $table->unsignedInteger('sort_order')->default(0);

            $table->unsignedInteger('catalog_revision')->default(0);

            $table->timestampsTz();

            $table->index(
                ['is_active', 'sort_order', 'id'],
                'catalog_audiences_public_idx'
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE catalog_audiences
            ADD CONSTRAINT catalog_audiences_shape CHECK (
                slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'
                AND slug NOT IN (
                    'all', 'products', 'brands', 'cart',
                    'checkout', 'account', 'login', 'register',
                    'favorites', 'search', 'sale', 'admin',
                    'api', 'orders', 'profile', 'wishlist',
                    'delivery', 'returns', 'contacts', 'about'
                )
                AND length(btrim(name)) > 0
                AND length(btrim(name_ru)) > 0
                AND sort_order BETWEEN 0 AND 1000000
                AND catalog_revision BETWEEN 0 AND 2147483646
            )
        SQL);

        Schema::create(
            'product_audiences',
            function (Blueprint $table): void {
                $table->foreignId('product_id')
                    ->constrained('products')
                    ->cascadeOnDelete();

                $table->foreignId('audience_id')
                    ->constrained('catalog_audiences')
                    ->restrictOnDelete();

                $table->primary([
                    'product_id',
                    'audience_id',
                ]);

                $table->index(
                    ['audience_id', 'product_id'],
                    'product_audiences_reverse_idx'
                );
            }
        );

        // Extend the existing signed catalog audit.
        DB::statement(<<<'SQL'
            ALTER TABLE checkout_catalog_events71
            DROP CONSTRAINT catalog71_event_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE checkout_catalog_events71
            ADD CONSTRAINT catalog71_event_check CHECK (
                entity_type IN (
                    'product',
                    'brand',
                    'category',
                    'audience'
                )
                AND entity_id > 0
                AND revision > 0
                AND event_hmac ~ '^[a-f0-9]{64}$'
            )
        SQL);

        $now = now();

        DB::table('catalog_audiences')->insert([
            [
                'slug' => 'men',
                'name' => 'Чоловікам',
                'name_ru' => 'Мужчинам',
                'is_active' => true,
                'sort_order' => 10,
                'catalog_revision' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'women',
                'name' => 'Жінкам',
                'name_ru' => 'Женщинам',
                'is_active' => true,
                'sort_order' => 20,
                'catalog_revision' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'kids',
                'name' => 'Дітям',
                'name_ru' => 'Детям',
                'is_active' => false,
                'sort_order' => 30,
                'catalog_revision' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        if (
            DB::table('product_audiences')->exists()
            || DB::table('checkout_catalog_events71')
                ->where('entity_type', 'audience')
                ->exists()
            || DB::table('checkout_catalog_events71')
                ->where('payload_json', 'like', '%"audience_ids"%')
                ->exists()
        ) {
            throw new RuntimeException(
                'Cannot remove existing audience history'
            );
        }

        Schema::dropIfExists('product_audiences');
        Schema::dropIfExists('catalog_audiences');

        DB::statement(<<<'SQL'
            ALTER TABLE checkout_catalog_events71
            DROP CONSTRAINT catalog71_event_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE checkout_catalog_events71
            ADD CONSTRAINT catalog71_event_check CHECK (
                entity_type IN ('product', 'brand', 'category')
                AND entity_id > 0
                AND revision > 0
                AND event_hmac ~ '^[a-f0-9]{64}$'
            )
        SQL);
    }
};
