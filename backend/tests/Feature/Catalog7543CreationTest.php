<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\PricingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class Catalog7543CreationTest extends TestCase
{
    use RefreshDatabase;

    private const API =
        '/api/v1/admin/catalog71/products/complete';

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'pgsql'
            || DB::connection()->getDatabaseName()
            !== 'boardriders_test'
        ) {
            throw new \RuntimeException(
                'Requires PostgreSQL boardriders_test'
            );
        }

        config()->set('crm65.enabled', true);
        config()->set('catalog71.enabled', true);
        config()->set('pricing73.enabled', true);
        config()->set('warehouse72.enabled', true);

        $this->seed(LanguageSeeder::class);
        $this->seed(PricingFoundationSeeder::class);
    }

    private function staff(string $role = 'owner'): User
    {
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

        return $user;
    }

    private function category(): int
    {
        return (int) $this->postJson(
            '/api/v1/admin/catalog71/directories/category',
            [
                'name' => 'Тестова категорія',
                'slug' => 'test-' . Str::uuid(),
                'expected_revision' => 0,
                'is_active' => true,
                'parent_id' => null,
            ]
        )->assertOk()->json('id');
    }

    private function warehouse(): int
    {
        return (int) DB::table('warehouses')->insertGetId([
            'code' => 'WH-' . Str::uuid(),
            'name' => 'Test warehouse',
            'kind' => 'owned',
            'country_code' => 'UA',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function payload(): array
    {
        $category = $this->category();

        return [
            'operation_key' => (string) Str::uuid(),

            'status' => 'active',

            'translation' => [
                'name' => 'Тестові кросівки',
            ],

            'details' => [
                'brand_id' => null,
                'category_ids' => [$category],
                'primary_category_id' => $category,
                'audience_ids' => [],
            ],

            'attributes' => [],

            'warehouse_id' => $this->warehouse(),

            'variants' => [
                [
                    'option_ids' => [],
                    'price_minor' => 349900,
                    'compare_at_minor' => 429900,
                    'quantity' => 10,
                ],
            ],
        ];
    }

    public function test_product_can_be_created_and_published_atomically(): void
    {
        $this->staff();

        $data = $this->payload();

        $response = $this->postJson(
            self::API,
            $data
        )
            ->assertCreated()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('product.status', 'active')
            ->assertJsonPath(
                'product.variants.0.is_active',
                true
            )
            ->assertJsonCount(1, 'product.variants');

        $productId = (int) $response->json('product.id');

        $variantId = (int) $response->json(
            'product.variants.0.id'
        );

        $this->assertDatabaseHas('product_variants', [
            'id' => $variantId,
            'product_id' => $productId,
            'sku' => "BDR-{$productId}-{$variantId}",
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('variant_prices', [
            'variant_id' => $variantId,
            'price_minor' => 349900,
            'compare_at_minor' => 429900,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'variant_id' => $variantId,
            'warehouse_id' => $data['warehouse_id'],
            'on_hand_qty' => 10,
            'reserved_qty' => 0,
        ]);

        $this->assertDatabaseHas(
            'checkout_catalog_operations7543',
            [
                'operation_key' => $data['operation_key'],
                'product_id' => $productId,
            ]
        );

        $this->assertDatabaseCount(
            'checkout_pricing_admin_events73',
            1
        );

        $this->assertDatabaseCount(
            'checkout_warehouse_documents72',
            1
        );
    }

    public function test_repeated_request_does_not_duplicate_product_or_stock(): void
    {
        $this->staff();

        $data = $this->payload();

        $first = $this->postJson(self::API, $data)
            ->assertCreated();

        $id = $first->json('product.id');

        $this->postJson(self::API, $data)
            ->assertCreated()
            ->assertJsonPath('product.id', $id)
            ->assertJsonPath('replayed', true);

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertDatabaseCount('variant_prices', 1);
        $this->assertDatabaseCount('inventory_stocks', 1);

        $this->assertDatabaseHas('inventory_stocks', [
            'on_hand_qty' => 10,
        ]);

        $this->assertDatabaseCount(
            'checkout_catalog_operations7543',
            1
        );

        $this->assertDatabaseCount(
            'checkout_warehouse_documents72',
            1
        );

        $this->assertDatabaseCount(
            'checkout_pricing_admin_events73',
            1
        );
    }

    public function test_operation_key_cannot_be_reused_with_different_payload(): void
    {
        $this->staff();

        $data = $this->payload();

        $this->postJson(self::API, $data)
            ->assertCreated();

        $data['variants'][0]['quantity'] = 20;

        $this->postJson(self::API, $data)
            ->assertStatus(409);

        $this->assertDatabaseCount('products', 1);

        $this->assertDatabaseHas('inventory_stocks', [
            'on_hand_qty' => 10,
        ]);
    }

    public function test_publication_failure_rolls_back_prices_and_stock(): void
    {
        $this->staff();

        $data = $this->payload();

        $data['details']['category_ids'] = [];
        $data['details']['primary_category_id'] = null;

        $this->postJson(self::API, $data)
            ->assertStatus(409);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('variant_prices', 0);
        $this->assertDatabaseCount('variant_price_changes', 0);
        $this->assertDatabaseCount('inventory_stocks', 0);
        $this->assertDatabaseCount('inventory_receipts', 0);

        $this->assertDatabaseCount(
            'checkout_catalog_operations7543',
            0
        );

        $this->assertDatabaseCount(
            'checkout_pricing_admin_events73',
            0
        );

        $this->assertDatabaseCount(
            'checkout_warehouse_documents72',
            0
        );
    }

    public function test_active_product_requires_retail_price(): void
    {
        $this->staff();

        $data = $this->payload();

        unset(
            $data['variants'][0]['price_minor'],
            $data['variants'][0]['compare_at_minor']
        );

        $this->postJson(self::API, $data)
            ->assertStatus(409);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('inventory_stocks', 0);
    }

    public function test_invalid_compare_price_is_rejected(): void
    {
        $this->staff();

        $data = $this->payload();

        $data['variants'][0]['compare_at_minor'] = 10000;

        $this->postJson(self::API, $data)
            ->assertStatus(409);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_explicit_inactive_variant_is_preserved(): void
    {
        $this->staff();

        $data = $this->payload();

        $data['status'] = 'draft';

        $data['variants'][0]['is_active'] = false;

        $this->postJson(self::API, $data)
            ->assertCreated()
            ->assertJsonPath('product.status', 'draft')
            ->assertJsonPath(
                'product.variants.0.is_active',
                false
            );
    }

    public function test_manager_cannot_bypass_pricing_permissions(): void
    {
        $this->staff('manager');

        $data = $this->payload();

        $this->postJson(self::API, $data)
            ->assertForbidden();

        $this->assertDatabaseCount('products', 0);
    }

    public function test_manager_can_create_draft_without_prices(): void
    {
        $this->staff('manager');

        $data = $this->payload();

        $data['status'] = 'draft';

        $data['variants'] = [];

        $this->postJson(self::API, $data)
            ->assertCreated()
            ->assertJsonPath('product.status', 'draft')
            ->assertJsonCount(0, 'product.variants');
    }

    public function test_support_cannot_create_product(): void
    {
        $this->staff('support');

        $this->postJson(self::API, [])
            ->assertForbidden();
    }

    public function test_guest_cannot_create_product(): void
    {
        $this->postJson(self::API, [])
            ->assertUnauthorized();
    }

    public function test_invalid_operation_key_is_rejected(): void
    {
        $this->staff();

        $data = $this->payload();

        $data['operation_key'] = 'invalid';

        $this->postJson(self::API, $data)
            ->assertUnprocessable();

        $this->assertDatabaseCount('products', 0);
    }


    private const EDITOR_API =
        '/api/v1/admin/catalog71/editor-save';

    private function editorPayload(): array
    {
        $category = $this->category();

        $supplier = (int) DB::table('suppliers')->insertGetId([
            'code' => 'SUP-' . Str::uuid(),
            'name' => 'Test supplier',
            'country_code' => 'UA',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'operation_key' => (string) Str::uuid(),
            'product_id' => null,
            'expected_revision' => 0,
            'warehouse_id' => $this->warehouse(),

            'changes' => [
                [
                    'action' => 'translation',
                    'data' => [
                        'locale' => 'uk',
                        'name' => 'Тестовий товар 7543',
                    ],
                ],
                [
                    'action' => 'details',
                    'data' => [
                        'brand_id' => null,
                        'category_ids' => [$category],
                        'primary_category_id' => $category,
                        'audience_ids' => [],
                    ],
                ],
                [
                    'action' => 'variant_create',
                    'data' => [
                        'option_ids' => [],
                    ],
                ],
                [
                    'action' => 'image_upload',
                    'data' => [
                        'base64' =>
                            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD1sAAAAASUVORK5CYII=',

                        'alt_uk' => 'Тестове фото',
                    ],
                ],
                [
                    'action' => 'status',
                    'data' => [
                        'status' => 'active',
                    ],
                ],
            ],

            'commerce' => [
                [
                    'new_index' => 0,

                    'price' => [
                        'price_minor' => 349900,
                        'compare_at_minor' => 429900,
                        'expected_revision' => 0,
                    ],

                    'supplier' => [
                        'supplier_id' => $supplier,
                        'cost_minor' => 180000,
                        'tax_mode' => 'gross',
                        'min_order_quantity' => 1,
                        'expected_revision' => 0,
                    ],

                    'quantity' => 10,
                ],
            ],
        ];
    }

    private function editorOption(): int
    {
        $attribute = DB::table('attributes')
            ->insertGetId([
                'code' => 'test-' . Str::uuid(),
                'type' => 'select',
                'is_variant' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        return (int) DB::table('attribute_options')
            ->insertGetId([
                'attribute_id' => $attribute,
                'code' => 'test-option',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function test_editor_creates_complete_product(): void
    {
        $this->staff();

        Storage::fake('public');

        $data = $this->editorPayload();

        $response = $this->postJson(
            self::EDITOR_API,
            $data
        )
            ->assertOk()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('product.status', 'active')
            ->assertJsonPath(
                'product.variants.0.is_active',
                true
            )
            ->assertJsonCount(1, 'product.images');

        $product = $response->json('product.id');

        $variant = $response->json(
            'product.variants.0.id'
        );

        $this->assertDatabaseHas('variant_prices', [
            'variant_id' => $variant,
            'price_minor' => 349900,
            'compare_at_minor' => 429900,
        ]);

        $this->assertDatabaseHas('supplier_prices', [
            'variant_id' => $variant,
            'supplier_id' =>
                $data['commerce'][0]['supplier']['supplier_id'],
            'cost_minor' => 180000,
            'currency_code' => 'UAH',
            'revision' => 1,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'variant_id' => $variant,
            'warehouse_id' => $data['warehouse_id'],
            'on_hand_qty' => 10,
        ]);

        $this->assertDatabaseHas(
            'checkout_catalog_editor_operations7543',
            [
                'product_id' => $product,
                'operation_key' => $data['operation_key'],
            ]
        );

        Storage::disk('public')->assertExists(
            $response->json('product.images.0.path')
        );

        $this->assertDatabaseCount(
            'supplier_price_changes',
            1
        );
    }

    public function test_editor_complete_request_is_idempotent(): void
    {
        $this->staff();

        Storage::fake('public');

        $data = $this->editorPayload();

        $first = $this->postJson(
            self::EDITOR_API,
            $data
        )->assertOk();

        $this->postJson(self::EDITOR_API, $data)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath(
                'product.id',
                $first->json('product.id')
            );

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 1);
        $this->assertDatabaseCount('product_images', 1);
        $this->assertDatabaseCount('variant_prices', 1);
        $this->assertDatabaseCount('supplier_price_changes', 1);
        $this->assertDatabaseCount('inventory_receipts', 1);

        $this->assertDatabaseCount(
            'checkout_catalog_editor_operations7543',
            1
        );

        $data['commerce'][0]['quantity'] = 99;

        $this->postJson(
            self::EDITOR_API,
            $data
        )->assertStatus(409);

        $this->assertDatabaseHas('inventory_stocks', [
            'on_hand_qty' => 10,
        ]);
    }

    public function test_editor_failed_publication_removes_new_files(): void
    {
        $this->staff();

        Storage::fake('public');

        $data = $this->editorPayload();

        $data['changes'][1]['data']['category_ids'] = [];
        $data['changes'][1]['data']['primary_category_id'] = null;

        $this->postJson(
            self::EDITOR_API,
            $data
        )->assertStatus(409);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('product_images', 0);
        $this->assertDatabaseCount('variant_prices', 0);
        $this->assertDatabaseCount('supplier_prices', 0);
        $this->assertDatabaseCount('supplier_price_changes', 0);
        $this->assertDatabaseCount('inventory_receipts', 0);
        $this->assertDatabaseCount('inventory_stocks', 0);

        $this->assertDatabaseCount(
            'checkout_catalog_editor_operations7543',
            0
        );

        $this->assertSame(
            [],
            Storage::disk('public')->allFiles()
        );
    }

    public function test_editor_can_change_price_without_catalog_changes(): void
    {
        $this->staff();

        $created = $this->postJson(
            self::API,
            $this->payload()
        )->assertCreated();

        $product = $created->json('product');

        $variant = $product['variants'][0]['id'];

        $this->postJson(self::EDITOR_API, [
            'operation_key' => (string) Str::uuid(),
            'product_id' => $product['id'],
            'expected_revision' => $product['revision'],

            'changes' => [],

            'commerce' => [
                [
                    'variant_id' => $variant,

                    'price' => [
                        'price_minor' => 299900,
                        'compare_at_minor' => null,
                        'expected_revision' => 1,
                    ],
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('product.status', 'active')
            ->assertJsonPath(
                'product.revision',
                $product['revision'] + 1
            );

        $this->assertDatabaseHas('variant_prices', [
            'variant_id' => $variant,
            'price_minor' => 299900,
            'compare_at_minor' => null,
            'revision' => 2,
        ]);
    }

    public function test_editor_adds_active_sku_to_published_product(): void
    {
        $this->staff();

        $data = $this->payload();

        $created = $this->postJson(
            self::API,
            $data
        )->assertCreated();

        $product = $created->json('product');

        $option = $this->editorOption();

        $request = [
            'operation_key' => (string) Str::uuid(),
            'product_id' => $product['id'],
            'expected_revision' => $product['revision'],

            'warehouse_id' => $data['warehouse_id'],

            'changes' => [
                [
                    'action' => 'variant_create',

                    'data' => [
                        'option_ids' => [$option],
                        'is_active' => true,
                        'sort_order' => 1,
                    ],
                ],
            ],

            'commerce' => [
                [
                    'new_index' => 0,

                    'price' => [
                        'price_minor' => 319900,
                        'compare_at_minor' => null,
                        'expected_revision' => 0,
                    ],

                    'quantity' => 5,
                ],
            ],
        ];

        $response = $this->postJson(
            self::EDITOR_API,
            $request
        )
            ->assertOk()
            ->assertJsonPath('product.status', 'active')
            ->assertJsonCount(2, 'product.variants')
            ->assertJsonPath(
                'product.variants.1.is_active',
                true
            );

        $variant = $response->json(
            'product.variants.1.id'
        );

        $this->assertDatabaseHas('variant_prices', [
            'variant_id' => $variant,
            'price_minor' => 319900,
        ]);

        $this->assertDatabaseHas('inventory_stocks', [
            'variant_id' => $variant,
            'on_hand_qty' => 5,
        ]);

        $this->postJson(self::EDITOR_API, $request)
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertDatabaseCount('product_variants', 2);
    }

    public function test_editor_stale_price_revision_rolls_back_catalog(): void
    {
        $this->staff();

        $created = $this->postJson(
            self::API,
            $this->payload()
        )->assertCreated();

        $product = $created->json('product');

        $this->postJson(self::EDITOR_API, [
            'operation_key' => (string) Str::uuid(),
            'product_id' => $product['id'],
            'expected_revision' => $product['revision'],

            'changes' => [
                [
                    'action' => 'translation',
                    'data' => [
                        'locale' => 'uk',
                        'name' => 'Нова назва',
                    ],
                ],
            ],

            'commerce' => [
                [
                    'variant_id' =>
                        $product['variants'][0]['id'],

                    'price' => [
                        'price_minor' => 123400,
                        'compare_at_minor' => null,

                        // Existing price revision is 1.
                        'expected_revision' => 0,
                    ],
                ],
            ],
        ])->assertStatus(409);

        $this->assertDatabaseHas('products', [
            'id' => $product['id'],
            'catalog_revision' => $product['revision'],
        ]);

        $this->assertDatabaseHas('product_translations', [
            'product_id' => $product['id'],
            'locale' => 'uk',
            'name' => $product['translations'][0]['name'],
        ]);

        $this->assertDatabaseHas('variant_prices', [
            'variant_id' => $product['variants'][0]['id'],
            'price_minor' => 349900,
        ]);
    }

    public function test_editor_context_contains_commercial_data(): void
    {
        $this->staff();

        Storage::fake('public');

        $created = $this->postJson(
            self::EDITOR_API,
            $this->editorPayload()
        )->assertOk();

        $id = $created->json('product.id');

        $this->getJson(
            "/api/v1/admin/catalog71/products/{$id}/editor"
        )
            ->assertOk()
            ->assertJsonPath('product.id', $id)
            ->assertJsonPath('context.can_price', true)
            ->assertJsonPath('context.can_stock', true)
            ->assertJsonPath(
                'context.prices.0.price_minor',
                349900
            )
            ->assertJsonPath(
                'context.supplier_prices.0.cost_minor',
                180000
            )
            ->assertJsonPath(
                'context.stocks.0.on_hand',
                10
            );
    }

    public function test_editor_manager_cannot_save_restricted_prices(): void
    {
        $this->staff('manager');

        Storage::fake('public');

        $data = $this->editorPayload();

        $this->getJson(
            '/api/v1/admin/catalog71/editor'
        )
            ->assertOk()
            ->assertJsonPath('context.can_price', false)
            ->assertJsonPath(
                'context.can_supplier_price',
                false
            )
            ->assertJsonCount(
                0,
                'context.supplier_prices'
            );

        $this->postJson(
            self::EDITOR_API,
            $data
        )->assertForbidden();

        $this->assertDatabaseCount('products', 0);
    }

    public function test_editor_guest_cannot_access_editor(): void
    {
        $this->getJson(
            '/api/v1/admin/catalog71/editor'
        )->assertUnauthorized();

        $this->postJson(
            self::EDITOR_API,
            []
        )->assertUnauthorized();
    }

}
