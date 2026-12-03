<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Pricing\PriceService;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\PricingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class Catalog754ProductListTest extends TestCase
{
    use RefreshDatabase;

    private const API =
        '/api/v1/admin/catalog71/products?view=management';

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'pgsql'
            || DB::connection()->getDatabaseName() !== 'boardriders_test'
        ) {
            throw new \RuntimeException(
                'Requires PostgreSQL boardriders_test'
            );
        }

        config()->set('crm65.enabled', true);
        config()->set('catalog71.enabled', true);

        $this->seed(LanguageSeeder::class);
        $this->seed(PricingFoundationSeeder::class);
    }

    private function staff(
        string $role = 'manager'
    ): void {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        DB::table('checkout_crm_staff65')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken(
            $user->createToken(
                'crm65-dashboard',
                ['crm65:access']
            )->plainTextToken
        );
    }

    private function product(
        string $name,
        string $status = 'draft'
    ): int {
        $id = DB::table('products')->insertGetId([
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('product_translations')->insert([
            'product_id' => $id,
            'locale' => 'uk',
            'name' => $name,
            'slug' => 'test-' . Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) $id;
    }

    private function variant(
        int $product,
        bool $active,
        ?int $price = null,
        ?int $old = null,
        ?string $barcode = null
    ): int {
        $id = (int) DB::table('product_variants')
            ->insertGetId([
                'product_id' => $product,
                'sku' => 'TEST-' . Str::uuid(),
                'barcode' => $barcode,
                'is_active' => $active,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if ($price !== null) {
            app(PriceService::class)->setPrice(
                $id,
                'UA_RETAIL',
                $price,
                $old,
                'CATALOG754-TEST',
                (string) Str::uuid(),
                0
            );
        }

        return $id;
    }

    private function stock(
        int $variant,
        int $onHand,
        int $reserved,
        bool $activeWarehouse = true
    ): void {
        $warehouse = DB::table('warehouses')
            ->insertGetId([
                'code' => 'WH-' . Str::uuid(),
                'name' => 'Test warehouse',
                'kind' => 'owned',
                'is_active' => $activeWarehouse,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('inventory_stocks')->insert([
            'warehouse_id' => $warehouse,
            'variant_id' => $variant,
            'on_hand_qty' => $onHand,
            'reserved_qty' => $reserved,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_list_has_primary_photo_prices_and_free_stock(): void
    {
        $this->staff();

        $id = $this->product('Shoes', 'active');

        $first = $this->variant(
            $id,
            true,
            199900,
            259900,
            'CATALOG754BARCODE'
        );

        $second = $this->variant(
            $id,
            true,
            299900
        );

        $inactive = $this->variant(
            $id,
            false,
            99900
        );

        $this->stock($first, 10, 3);
        $this->stock($second, 5, 2);
        $this->stock($inactive, 90, 0);
        $this->stock($first, 20, 0, false);

        foreach ([
                     'other' => false,
                     'primary' => true,
                 ] as $name => $primary) {
            DB::table('product_images')->insert([
                'product_id' => $id,
                'path' => "products/test/{$name}.jpg",
                'is_primary' => $primary,
                'sort_order' => $primary ? 10 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->getJson(
            self::API . '&q=CATALOG754BARCODE'
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $id)
            ->assertJsonPath(
                'items.0.image_url',
                '/storage/products/test/primary.jpg'
            )
            ->assertJsonPath('items.0.variant_count', 3)
            ->assertJsonPath('items.0.active_variant_count', 2)
            ->assertJsonPath('items.0.priced_variant_count', 2)
            ->assertJsonPath('items.0.min_price_minor', 199900)
            ->assertJsonPath('items.0.max_price_minor', 299900)
            ->assertJsonPath('items.0.compare_at_minor', 259900)
            ->assertJsonPath('items.0.available_qty', 10);
    }

    public function test_filters_and_audience_with_empty_values(): void
    {
        $this->staff();

        $id = $this->product('First');

        $this->product('Second', 'archived');

        $audience = (int) DB::table('catalog_audiences')
            ->where('slug', 'men')
            ->value('id');

        DB::table('product_audiences')->insert([
            'product_id' => $id,
            'audience_id' => $audience,
        ]);

        $this->getJson(
            self::API
            . '&status=draft'
            . '&stock_status=out_of_stock'
            . '&audience_id=' . $audience
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $id)
            ->assertJsonPath('items.0.audiences.0.id', $audience)
            ->assertJsonPath('items.0.min_price_minor', null)
            ->assertJsonPath('items.0.image_url', null)
            ->assertJsonPath('items.0.available_qty', 0)
            ->assertJsonPath('summary.archived', 1);

        $this->getJson(
            self::API . '&stock_status=in_stock'
        )
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_price_sort_and_pagination_keep_null_prices_last(): void
    {
        $this->staff();

        $cheap = $this->product('Cheap');
        $expensive = $this->product('Expensive');
        $empty = $this->product('No price');

        $this->variant($cheap, true, 10000);
        $this->variant($expensive, true, 20000);

        $this->getJson(
            self::API . '&sort=price_asc&limit=1&page=1'
        )
            ->assertOk()
            ->assertJsonPath('items.0.id', $cheap)
            ->assertJsonPath('page_count', 3);

        $this->getJson(
            self::API . '&sort=price_asc&limit=1&page=2'
        )
            ->assertOk()
            ->assertJsonPath('items.0.id', $expensive);

        $this->getJson(
            self::API . '&sort=price_desc&limit=1&page=3'
        )
            ->assertOk()
            ->assertJsonPath('items.0.id', $empty);
    }

    public function test_validation_and_legacy_contract(): void
    {
        $this->staff();

        $id = $this->product('Old endpoint');

        $this->getJson(
            self::API . '&sort=invalid'
        )->assertUnprocessable();

        $this->getJson(
            self::API . '&page=0'
        )->assertUnprocessable();

        $this->getJson(
            '/api/v1/admin/catalog71/products'
        )
            ->assertOk()
            ->assertJsonPath('items.0.id', $id)
            ->assertJsonPath('next_before_id', null);
    }

    public function test_support_cannot_read_management_list(): void
    {
        $this->staff('support');

        $this->getJson(self::API)
            ->assertForbidden();
    }

    public function test_guest_cannot_read_management_list(): void
    {
        $this->getJson(self::API)
            ->assertUnauthorized();
    }
}
