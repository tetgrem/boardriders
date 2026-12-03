<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create(
            'checkout_catalog_editor_operations7543',
            function (Blueprint $table): void {
                $table->uuid('operation_key')->primary();

                $table->foreignId('actor_id')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->foreignId('product_id')
                    ->constrained('products')
                    ->restrictOnDelete();

                $table->char('request_hash', 64);
                $table->char('event_hmac', 64);

                $table->timestampTz('created_at', 6);

                $table->index('product_id');
            }
        );

        DB::statement(<<<'SQL'
            ALTER TABLE checkout_catalog_editor_operations7543
            ADD CONSTRAINT catalog_editor7543_hash_check CHECK (
                request_hash ~ '^[a-f0-9]{64}$'
                AND event_hmac ~ '^[a-f0-9]{64}$'
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER catalog_editor7543_immutable
            BEFORE UPDATE OR DELETE
            ON checkout_catalog_editor_operations7543
            FOR EACH ROW
            EXECUTE FUNCTION boardriders_catalog71_immutable()
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER catalog_editor7543_no_truncate
            BEFORE TRUNCATE
            ON checkout_catalog_editor_operations7543
            FOR EACH STATEMENT
            EXECUTE FUNCTION boardriders_catalog71_immutable()
        SQL);
    }

    public function down(): void
    {
        if (
            DB::table('checkout_catalog_editor_operations7543')
                ->exists()
        ) {
            throw new RuntimeException(
                'Cannot remove existing catalog editor history'
            );
        }

        Schema::dropIfExists(
            'checkout_catalog_editor_operations7543'
        );
    }
};
