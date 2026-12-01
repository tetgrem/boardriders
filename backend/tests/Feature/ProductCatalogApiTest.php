<?php

namespace Tests\Feature;

use App\Services\Inventory\InventoryService;
use App\Services\Pricing\PriceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductCatalogApiTest extends TestCase
{
    use DatabaseTransactions;

    private int $productId;
    private int $categoryId;
    private string $ukSlug;
    private string $ruSlug;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            config('database.default') !== 'pgsql'
            || DB::connection()->getDatabaseName() !== 'boardriders_test'
        ) {
            throw new RuntimeException(
                'Only boardriders_test is allowed.'
            );
        }

        $now = now();
        $this->prepareTestLanguages();
        $suffix = Str::lower((string) Str::uuid());
        $this->ukSlug = 'test-krosivky-' . $suffix;
        $this->ruSlug = 'test-krossovki-' . $suffix;

        DB::table('currencies')->insertOrIgnore([
            'code' => 'UAH',
            'name' => 'Українська гривня',
            'symbol' => '₴',
            'minor_units' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('price_lists')->insertOrIgnore([
            'code' => 'UA_RETAIL',
            'name' => 'Роздрібні ціни — Україна',
            'country_code' => 'UA',
            'currency_code' => 'UAH',
            'type' => 'retail',
            'is_default' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $brandId = DB::table('brands')->insertGetId([
            'name' => 'Test Boardriders Brand',
            'slug' => 'test-brand-' . $suffix,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->categoryId = DB::table('categories')->insertGetId([
            'parent_id' => null,
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([
                     ['uk', 'Кросівки', 'test-vzuttya-' . $suffix],
                     ['ru', 'Кроссовки', 'test-obuv-' . $suffix],
                 ] as [$locale, $name, $slug]) {
            DB::table('category_translations')->insert([
                'category_id' => $this->categoryId,
                'locale' => $locale,
                'name' => $name,
                'slug' => $slug,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->productId = DB::table('products')->insertGetId([
            'brand_id' => $brandId,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ([
                     [
                         'uk',
                         'Тестові кросівки',
                         $this->ukSlug,
                         'Опис українською',
                     ],
                     [
                         'ru',
                         'Тестовые кроссовки',
                         $this->ruSlug,
                         'Описание на русском',
                     ],
                 ] as [$locale, $name, $slug, $description]) {
            DB::table('product_translations')->insert([
                'product_id' => $this->productId,
                'locale' => $locale,
                'name' => $name,
                'slug' => $slug,
                'short_description' => $description,
                'description' => $description,
                'seo_title' => $name,
                'seo_description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('product_categories')->insert([
            'product_id' => $this->productId,
            'category_id' => $this->categoryId,
            'is_primary' => true,
        ]);

        $variantId = DB::table('product_variants')
            ->insertGetId([
                'product_id' => $this->productId,
                'sku' => 'PUBLIC-TEST-' . $suffix,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        app(PriceService::class)->setPrice(
            $variantId,
            'UA_RETAIL',
            249990,
            299990,
            'PUBLIC-CATALOG-TEST',
            (string) Str::uuid(),
            0
        );

        $warehouseId = DB::table('warehouses')->insertGetId([
            'code' => 'CAT-WH-' . $suffix,
            'name' => 'Тестовий склад каталогу',
            'kind' => 'owned',
            'country_code' => 'UA',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $inventory = app(InventoryService::class);

        $inventory->receiveOnce(
            $warehouseId,
            $variantId,
            5,
            'PUBLIC-CATALOG-RECEIPT',
            (string) Str::uuid()
        );

        $inventory->reserveForOrder(
            $warehouseId,
            $variantId,
            2,
            'PUBLIC-CATALOG-RESERVE',
            (string) Str::uuid()
        );
    }

    public function test_uk_list_contains_brand_category_price_and_available_stock(): void
    {
        $response = $this->getJson(
            '/api/v1/catalog/products?locale=uk'
            . '&category_id=' . $this->categoryId
            . '&in_stock=1'
        )->assertOk();

        $response
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.name',
                'Тестові кросівки'
            )
            ->assertJsonPath(
                'data.0.slug',
                $this->ukSlug
            )
            ->assertJsonPath(
                'data.0.brand.name',
                'Test Boardriders Brand'
            )
            ->assertJsonPath(
                'data.0.primary_category.name',
                'Кросівки'
            )
            ->assertJsonPath(
                'data.0.price_from.amount_minor',
                249990
            )
            ->assertJsonPath(
                'data.0.price_from.currency',
                'UAH'
            )
            ->assertJsonPath(
                'data.0.stock.available',
                3
            )
            ->assertJsonPath(
                'data.0.stock.in_stock',
                true
            );
    }

    public function test_russian_detail_contains_translations_and_priced_variants(): void
    {
        $this->getJson(
            '/api/v1/catalog/products/'
            . $this->ruSlug
            . '?locale=ru'
        )
            ->assertOk()
            ->assertJsonPath(
                'data.name',
                'Тестовые кроссовки'
            )
            ->assertJsonPath(
                'data.primary_category.name',
                'Кроссовки'
            )
            ->assertJsonPath(
                'data.description',
                'Описание на русском'
            )
            ->assertJsonPath(
                'data.variants.0.price.amount_minor',
                249990
            )
            ->assertJsonPath(
                'data.variants.0.price.compare_at_minor',
                299990
            )
            ->assertJsonPath(
                'data.variants.0.stock.available',
                3
            )
            ->assertJsonMissingPath(
                'data.supplier_prices'
            );
    }

    public function test_draft_product_is_hidden(): void
    {
        DB::table('products')
            ->where('id', $this->productId)
            ->update(['status' => 'draft']);

        $this->getJson(
            '/api/v1/catalog/products/' . $this->ukSlug
        )->assertNotFound();

        $this->getJson(
            '/api/v1/catalog/products?category_id='
            . $this->categoryId
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_missing_russian_translation_falls_back_to_ukrainian(): void
    {
        DB::table('product_translations')
            ->where('product_id', $this->productId)
            ->where('locale', 'ru')
            ->delete();

        $this->getJson(
            '/api/v1/catalog/products/'
            . $this->ukSlug
            . '?locale=ru'
        )
            ->assertOk()
            ->assertJsonPath(
                'data.name',
                'Тестові кросівки'
            )
            ->assertJsonPath(
                'data.slug',
                $this->ukSlug
            );
    }

    public function test_invalid_locale_and_page_size_are_rejected(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?locale=en'
        )->assertUnprocessable();

        $this->getJson(
            '/api/v1/catalog/products?per_page=1000'
        )->assertUnprocessable();
    }
    private function prepareTestLanguages(): void
    {
        $columns = Schema::getColumnListing('languages');

        $languages = [
            'uk' => 'Українська',
            'ru' => 'Русский',
        ];

        foreach ($languages as $code => $name) {
            $data = ['code' => $code];

            $availableValues = [
                'name' => $name,
                'native_name' => $name,
                'is_active' => true,
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            foreach ($availableValues as $column => $value) {
                if (in_array($column, $columns, true)) {
                    $data[$column] = $value;
                }
            }

            DB::table('languages')->insertOrIgnore($data);
        }
    }

    public function test_product_gallery_returns_main_image_first(): void
    {
        $now = now();

        DB::table('product_images')->insert([
            [
                'product_id' => $this->productId,
                'path' => "products/{$this->productId}/side.jpg",
                'alt_uk' => 'Вигляд збоку',
                'alt_ru' => 'Вид сбоку',
                'is_primary' => false,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'product_id' => $this->productId,
                'path' => "products/{$this->productId}/main.jpg",
                'alt_uk' => 'Головне фото',
                'alt_ru' => 'Главное фото',
                'is_primary' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->getJson(
            '/api/v1/catalog/products/'
            . $this->ukSlug
            . '?locale=uk'
        )
            ->assertOk()
            ->assertJsonCount(2, 'data.images')
            ->assertJsonPath(
                'data.image.alt',
                'Головне фото'
            )
            ->assertJsonPath(
                'data.images.0.is_primary',
                true
            )
            ->assertJsonPath(
                'data.images.0.alt',
                'Головне фото'
            );

        $this->getJson(
            '/api/v1/catalog/products/'
            . $this->ruSlug
            . '?locale=ru'
        )
            ->assertOk()
            ->assertJsonPath(
                'data.image.alt',
                'Главное фото'
            )
            ->assertJsonPath(
                'data.images.0.alt',
                'Главное фото'
            );
    }

    public function test_product_without_images_returns_empty_gallery(): void
    {
        $this->getJson(
            '/api/v1/catalog/products/' . $this->ukSlug
        )
            ->assertOk()
            ->assertJsonPath('data.image', null)
            ->assertJsonCount(0, 'data.images');
    }


    public function test_shoe_sizes_are_linked_to_variants_and_stock(): void
    {
        app(\Database\Seeders\ShoeSizeEuSeeder::class)->run();

        $firstVariantId = (int) DB::table('product_variants')
            ->where('product_id', $this->productId)
            ->value('id');

        // EU 42: є 3 доступні одиниці.
        $this->assignEuSize($firstVariantId, '42');

        // EU 43: ціна є, але складського залишку немає.
        $secondVariantId = DB::table('product_variants')
            ->insertGetId([
                'product_id' => $this->productId,
                'sku' => 'SIZE-43-' . Str::uuid(),
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        app(PriceService::class)->setPrice(
            $secondVariantId,
            'UA_RETAIL',
            259990,
            null,
            'SIZE-TEST-43',
            (string) Str::uuid(),
            0
        );

        $this->assignEuSize($secondVariantId, '43');

        $this->getJson(
            '/api/v1/catalog/products/'
            . $this->ukSlug
            . '?locale=uk'
        )
            ->assertOk()
            ->assertJsonCount(2, 'data.variants')
            ->assertJsonPath(
                'data.variants.0.size_eu.code',
                '42'
            )
            ->assertJsonPath(
                'data.variants.0.size_eu.system',
                'EU'
            )
            ->assertJsonPath(
                'data.variants.0.stock.available',
                3
            )
            ->assertJsonPath(
                'data.variants.1.size_eu.code',
                '43'
            )
            ->assertJsonPath(
                'data.variants.1.stock.available',
                0
            )
            ->assertJsonPath(
                'data.sizes_eu.0.code',
                '42'
            )
            ->assertJsonPath(
                'data.sizes_eu.0.available',
                3
            )
            ->assertJsonPath(
                'data.sizes_eu.1.code',
                '43'
            )
            ->assertJsonPath(
                'data.sizes_eu.1.in_stock',
                false
            );
    }

    public function test_variant_without_size_returns_null(): void
    {
        $this->getJson(
            '/api/v1/catalog/products/' . $this->ukSlug
        )
            ->assertOk()
            ->assertJsonPath(
                'data.variants.0.size_eu',
                null
            )
            ->assertJsonCount(0, 'data.sizes_eu');
    }
    public function test_storefront75_live_search_by_product_name(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'locale' => 'uk',
                'q' => 'Тестові кросівки',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );
    }

    public function test_storefront75_search_by_russian_name(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'locale' => 'uk',
                'q' => 'Тестовые кроссовки',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.name',
                'Тестові кросівки'
            );
    }

    public function test_storefront75_search_by_brand(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'q' => 'boardriders BRAND',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );
    }

    public function test_storefront75_search_by_sku(): void
    {
        $sku = DB::table('product_variants')
            ->where('product_id', $this->productId)
            ->value('sku');

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'q' => strtolower($sku),
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );
    }

    public function test_storefront75_search_returns_empty_result(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'q' => 'missing-' . Str::uuid(),
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_storefront75_search_escapes_sql_wildcards(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'q' => '%',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_storefront75_search_does_not_expose_drafts(): void
    {
        DB::table('products')
            ->where('id', $this->productId)
            ->update([
                'status' => 'draft',
            ]);

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'q' => 'Тестові кросівки',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_storefront75_minimum_price_filter(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'min_price_minor' => 250000,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'min_price_minor' => 249990,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_storefront75_maximum_price_filter(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'max_price_minor' => 249989,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'max_price_minor' => 249990,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_storefront75_invalid_price_range_is_rejected(): void
    {
        $this->getJson(
            '/api/v1/catalog/products'
            . '?min_price_minor=500000'
            . '&max_price_minor=100000'
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'max_price_minor',
            ]);
    }

    public function test_storefront75_sale_uses_effective_discount(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'sale' => 1,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.price_from.amount_minor',
                249990
            )
            ->assertJsonPath(
                'data.0.price_from.compare_at_minor',
                299990
            );
    }

    public function test_storefront75_regular_price_is_not_sale(): void
    {
        $variantId = (int) DB::table('product_variants')
            ->where('product_id', $this->productId)
            ->value('id');

        $price = DB::table('variant_prices as vp')
            ->join(
                'price_lists as pl',
                'pl.id',
                '=',
                'vp.price_list_id'
            )
            ->where('vp.variant_id', $variantId)
            ->where('pl.code', 'UA_RETAIL')
            ->first(['vp.revision']);

        app(PriceService::class)->setPrice(
            $variantId,
            'UA_RETAIL',
            249990,
            null,
            'STOREFRONT75-REGULAR',
            (string) Str::uuid(),
            (int) $price->revision
        );

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'sale' => 1,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_storefront75_category_includes_children(): void
    {
        $parentId = DB::table('categories')
            ->insertGetId([
                'parent_id' => null,
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('categories')
            ->where('id', $this->categoryId)
            ->update([
                'parent_id' => $parentId,
            ]);

        $this->getJson(
            '/api/v1/catalog/products?category_id='
            . $parentId
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );
    }

    public function test_storefront75_inactive_category_is_hidden(): void
    {
        DB::table('categories')
            ->where('id', $this->categoryId)
            ->update([
                'is_active' => false,
            ]);

        $this->getJson(
            '/api/v1/catalog/products?category_id='
            . $this->categoryId
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $response = $this->getJson(
            '/api/v1/catalog/filters?locale=uk'
        )->assertOk();

        $ids = collect(
            $response->json('data.categories')
        )->pluck('id');

        $this->assertFalse(
            $ids->contains($this->categoryId)
        );
    }

    public function test_storefront75_size_and_stock_match_same_variant(): void
    {
        app(\Database\Seeders\ShoeSizeEuSeeder::class)->run();

        $firstVariantId = (int) DB::table('product_variants')
            ->where('product_id', $this->productId)
            ->value('id');

        $this->assignEuSize($firstVariantId, '42');

        $secondVariantId = DB::table('product_variants')
            ->insertGetId([
                'product_id' => $this->productId,
                'sku' => 'STOREFRONT75-' . Str::uuid(),
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        app(PriceService::class)->setPrice(
            $secondVariantId,
            'UA_RETAIL',
            259990,
            null,
            'STOREFRONT75-SIZE',
            (string) Str::uuid(),
            0
        );

        $this->assignEuSize($secondVariantId, '43');

        // Размер 42 есть на складе.
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'size_eu' => '42',
                'in_stock' => 1,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.stock.available',
                3
            );

        // Размер 43 имеет цену, но отсутствует на складе.
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'size_eu' => '43',
                'in_stock' => 1,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Без фильтра наличия размер 43 отображается.
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'size_eu' => '43',
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.price_from.amount_minor',
                259990
            )
            ->assertJsonPath(
                'data.0.stock.in_stock',
                false
            );

        // Нельзя взять размер одного SKU и цену другого.
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'category_id' => $this->categoryId,
                'size_eu' => '43',
                'max_price_minor' => 250000,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_storefront75_filter_directory_is_localized(): void
    {
        app(\Database\Seeders\ShoeSizeEuSeeder::class)->run();

        $response = $this->getJson(
            '/api/v1/catalog/filters?locale=ru'
        )->assertOk();

        $category = collect(
            $response->json('data.categories')
        )->firstWhere(
            'id',
            $this->categoryId
        );

        $this->assertNotNull($category);

        $this->assertSame(
            'Кроссовки',
            $category['name']
        );

        $this->assertTrue(
            collect(
                $response->json('data.sizes_eu')
            )->contains('code', '42')
        );
    }
    private function assignEuSize(
        int $variantId,
        string $size
    ): void {
        $attributeId = (int) DB::table('attributes')
            ->where('code', 'shoe_size_eu')
            ->value('id');

        $optionId = DB::table('attribute_options')
            ->where('attribute_id', $attributeId)
            ->where('code', $size)
            ->value('id');

        if ($optionId === null) {
            throw new \RuntimeException(
                'EU size option is missing: ' . $size
            );
        }

        DB::table('variant_attribute_values')->insert([
            'variant_id' => $variantId,
            'attribute_id' => $attributeId,
            'option_id' => $optionId,
        ]);
    }
    private function assignAudience751(
        string $slug
    ): int {
        $id = (int) DB::table('catalog_audiences')
            ->where('slug', $slug)
            ->value('id');

        if ($id === 0) {
            throw new \RuntimeException(
                'Missing audience: ' . $slug
            );
        }

        DB::table('product_audiences')->insert([
            'product_id' => $this->productId,
            'audience_id' => $id,
        ]);

        return $id;
    }

    public function test_audience751_public_directory_hides_kids(): void
    {
        $this->getJson(
            '/api/v1/catalog/audiences?locale=uk'
        )
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'men')
            ->assertJsonPath('data.0.name', 'Чоловікам')
            ->assertJsonPath('data.1.slug', 'women')
            ->assertJsonPath('data.1.name', 'Жінкам');

        $this->getJson(
            '/api/v1/catalog/audiences?locale=ru'
        )
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Мужчинам')
            ->assertJsonPath('data.1.name', 'Женщинам');
    }

    public function test_audience751_male_product_not_in_female_catalog(): void
    {
        $this->assignAudience751('men');

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'men',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'women',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_audience751_unisex_product_in_both_catalogs(): void
    {
        $this->assignAudience751('men');
        $this->assignAudience751('women');

        foreach (['men', 'women', 'all'] as $audience) {
            $this->getJson(
                '/api/v1/catalog/products?'
                . http_build_query([
                    'audience' => $audience,
                    'category_id' => $this->categoryId,
                ])
            )
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath(
                    'data.0.id',
                    $this->productId
                )
                ->assertJsonPath(
                    'data.0.price_from.amount_minor',
                    249990
                );
        }

        $this->assertDatabaseHas('products', [
            'id' => $this->productId,
        ]);
    }

    public function test_audience751_unassigned_product_is_in_general_catalog(): void
    {
        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'all',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');

        foreach (['men', 'women'] as $audience) {
            $this->getJson(
                '/api/v1/catalog/products?'
                . http_build_query([
                    'audience' => $audience,
                    'category_id' => $this->categoryId,
                ])
            )
                ->assertOk()
                ->assertJsonCount(0, 'data');
        }
    }

    public function test_audience751_disabled_and_unknown_audiences_unavailable(): void
    {
        $this->assignAudience751('kids');

        $this->getJson(
            '/api/v1/catalog/products?audience=kids'
        )->assertNotFound();

        $this->getJson(
            '/api/v1/catalog/brands?audience=kids'
        )->assertNotFound();

        $this->getJson(
            '/api/v1/catalog/filters?audience=kids'
        )->assertNotFound();

        $this->getJson(
            '/api/v1/catalog/products?audience=unknown-section'
        )->assertNotFound();

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'all',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_audience751_activation_preserves_assignments(): void
    {
        $id = $this->assignAudience751('kids');

        $this->getJson(
            '/api/v1/catalog/products?audience=kids'
        )->assertNotFound();

        // Isolated public read-model fixture.
        DB::table('catalog_audiences')
            ->where('id', $id)
            ->update([
                'is_active' => true,
            ]);

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'kids',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );

        DB::table('catalog_audiences')
            ->where('id', $id)
            ->update([
                'is_active' => false,
            ]);

        $this->assertDatabaseHas(
            'product_audiences',
            [
                'product_id' => $this->productId,
                'audience_id' => $id,
            ]
        );
    }

    public function test_audience751_custom_audience_works_without_code_changes(): void
    {
        $id = DB::table('catalog_audiences')
            ->insertGetId([
                'slug' => 'outdoor',
                'name' => 'Активний відпочинок',
                'name_ru' => 'Активный отдых',
                'is_active' => true,
                'sort_order' => 40,
                'catalog_revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('product_audiences')->insert([
            'product_id' => $this->productId,
            'audience_id' => $id,
        ]);

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                'audience' => 'outdoor',
                'category_id' => $this->categoryId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.id',
                $this->productId
            );

        $response = $this->getJson(
            '/api/v1/catalog/audiences?locale=uk'
        )->assertOk();

        $this->assertTrue(
            collect($response->json('data'))
                ->contains('slug', 'outdoor')
        );
    }

    public function test_audience751_brands_and_categories_are_scoped(): void
    {
        $this->assignAudience751('women');

        $brandId = (int) DB::table('products')
            ->where('id', $this->productId)
            ->value('brand_id');

        $womenBrands = $this->getJson(
            '/api/v1/catalog/brands?audience=women'
        )->assertOk();

        $this->assertTrue(
            collect($womenBrands->json('data'))
                ->contains('id', $brandId)
        );

        $menBrands = $this->getJson(
            '/api/v1/catalog/brands?audience=men'
        )->assertOk();

        $this->assertFalse(
            collect($menBrands->json('data'))
                ->contains('id', $brandId)
        );

        $womenCategories = $this->getJson(
            '/api/v1/catalog/filters?audience=women'
        )->assertOk();

        $this->assertTrue(
            collect(
                $womenCategories->json('data.categories')
            )->contains('id', $this->categoryId)
        );

        $menCategories = $this->getJson(
            '/api/v1/catalog/filters?audience=men'
        )->assertOk();

        $this->assertFalse(
            collect(
                $menCategories->json('data.categories')
            )->contains('id', $this->categoryId)
        );
    }

    public function test_audience751_sale_search_and_stock_respect_audience(): void
    {
        $this->assignAudience751('women');

        $filters = [
            'category_id' => $this->categoryId,
            'sale' => 1,
            'in_stock' => 1,
            'q' => 'Тестові кросівки',
        ];

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                ...$filters,
                'audience' => 'women',
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.price_from.compare_at_minor',
                299990
            );

        $this->getJson(
            '/api/v1/catalog/products?'
            . http_build_query([
                ...$filters,
                'audience' => 'men',
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

}
