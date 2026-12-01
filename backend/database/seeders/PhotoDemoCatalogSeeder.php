<?php

namespace Database\Seeders;

use App\Services\Inventory\InventoryService;
use App\Services\Pricing\PriceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Services\Catalog75\CatalogAudiences751;
use Illuminate\Support\Str;
use RuntimeException;

/** Local-only photo demo catalog. Original photos and their credits are recorded in descriptions. */
class PhotoDemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('PhotoDemoCatalogSeeder дозволено запускати лише локально.');
        }

        foreach (['uk', 'ru'] as $locale) {
            if (! DB::table('languages')->where('code', $locale)->exists()) {
                throw new RuntimeException(
                    "Мова {$locale} відсутня у languages. Спершу заповніть довідник мов."
                );
            }
        }

        $priceList = DB::table('price_lists')
            ->where('code', 'UA_RETAIL')
            ->where('currency_code', 'UAH')
            ->where('is_active', true)
            ->first();

        if ($priceList === null) {
            throw new RuntimeException(
                'Не знайдено активний UA_RETAIL (UAH). Запустіть PricingFoundationSeeder.'
            );
        }

        $categories = [
            'shoes' => ['Взуття', 'Обувь'],
            'tshirts' => ['Футболки', 'Футболки'],
            'hoodies' => ['Худі', 'Худи'],
            'jackets' => ['Куртки', 'Куртки'],
            'jeans' => ['Джинси', 'Джинсы'],
            'backpacks' => ['Рюкзаки', 'Рюкзаки'],
            'caps' => ['Кепки', 'Кепки'],
        ];

        // Illustrative demo listings, not real stock or retail offers.
        $products = [
            ['nike-airforce-white', 'Nike', 'shoes', 'Кросівки Nike Air Force 1 White', 'Кроссовки Nike Air Force 1 White', 'shoe_size_eu', ['40', '41', '42', '43', '44'], 349900, 429900, ['men', 'women'], 'Air Force 1.JPG', 'Xanor', 'https://creativecommons.org/publicdomain/zero/1.0/'],
            ['nike-airforce-brown', 'Nike', 'shoes', 'Кросівки Nike Air Force 1 Brown', 'Кроссовки Nike Air Force 1 Brown', 'shoe_size_eu', ['36', '37', '38', '39', '40'], 389900, null, ['women'], 'Nike Air Force 1 Browns.jpg', 'Erik Drost', 'https://creativecommons.org/licenses/by/2.0/'],
            ['adidas-cleats', 'Adidas', 'shoes', 'Бутси Adidas', 'Бутсы Adidas', 'shoe_size_eu', ['40', '41', '42', '43', '44'], 219900, 279900, ['men'], 'Zapatillas.jpg', 'Eli sancho', 'https://creativecommons.org/publicdomain/zero/1.0/'],
            ['adidas-sneaker', 'Adidas', 'shoes', 'Кросівки Adidas Classic', 'Кроссовки Adidas Classic', 'shoe_size_eu', ['39', '40', '41', '42', '43'], 299900, null, ['men', 'women'], 'An Adidas shoe.jpg', 'Patrik Ragnar (dentarg)', 'https://creativecommons.org/licenses/by/2.0/'],
            ['vans-classic', 'Vans', 'shoes', 'Кеди Vans Classic', 'Кеды Vans Classic', 'shoe_size_eu', ['37', '38', '39', '40', '41', '42'], 259900, 319900, ['men', 'women'], 'Vans classic.jpg', 'Marcel Klinger', 'https://creativecommons.org/licenses/by-sa/3.0/'],
            ['converse-white', 'Converse', 'shoes', 'Кеди Converse Chuck Taylor White', 'Кеды Converse Chuck Taylor White', 'shoe_size_eu', ['36', '37', '38', '39', '40'], 289900, null, ['women'], 'ConverseWhiteChucks.jpg', 'Alx 91', 'https://creativecommons.org/licenses/by-sa/2.5/'],
            ['street-hoodie', 'Demo Studio', 'hoodies', 'Худі Street', 'Худи Street', 'clothing_size', ['S', 'M', 'L', 'XL'], 189900, 249900, ['men'], 'Hoodie m7agar.jpg', 'YoussefTahoun', 'https://creativecommons.org/publicdomain/zero/1.0/'],
            ['everyday-sweatshirt', 'Demo Studio', 'hoodies', 'Світшот Everyday', 'Свитшот Everyday', 'clothing_size', ['XS', 'S', 'M', 'L'], 159900, null, ['women'], 'Sweatshirt.jpg', 'Ravi312', 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ['urban-backpack', 'Demo Studio', 'backpacks', 'Рюкзак Urban', 'Рюкзак Urban', null, ['ONE'], 149900, 199900, ['men', 'women'], 'Backpack.jpg', 'BackpackandGear', 'public domain'],
            ['denim-jacket', 'Demo Studio', 'jackets', 'Джинсова куртка Denim', 'Джинсовая куртка Denim', 'clothing_size', ['XS', 'S', 'M', 'L'], 269900, null, ['women'], 'Jean jacket.jpg', 'NikosLikomitros', 'https://creativecommons.org/publicdomain/zero/1.0/'],
            ['dark-jeans', 'Demo Studio', 'jeans', 'Джинси Dark Blue', 'Джинсы Dark Blue', 'clothing_size', ['30', '32', '34', '36'], 199900, 259900, ['men'], 'Jeans1.jpg', 'Ravi312', 'https://creativecommons.org/licenses/by-sa/4.0/'],
            ['adidas-cap', 'Adidas', 'caps', 'Кепка Adidas Baseball', 'Кепка Adidas Baseball', null, ['ONE'], 89900, null, ['men', 'women'], 'Adidas Baseball cap.JPG', 'Oxyman', 'https://creativecommons.org/licenses/by/2.5/'],
        ];

        // Download and validate every photo before changing any catalog records.
        $photos = [];
        foreach ($products as $item) {
            $photos[$item[0]] = $this->preparePhoto($item[0], $item[10]);
        }

        $totals = DB::transaction(function () use ($categories, $products, $photos): array {
            DB::select('SELECT pg_advisory_xact_lock(710071)');
            $audienceIds = DB::table('catalog_audiences')
                ->whereIn('slug', ['men', 'women'])
                ->where('is_active', true)
                ->pluck('id', 'slug');
            if ($audienceIds->count() !== 2) {
                throw new RuntimeException('Активуйте men та women у довіднику аудиторій.');
            }
            $warehouseId = $this->warehouseId();
            $categoryIds = [];

            foreach ($categories as $key => [$uk, $ru]) {
                $categoryIds[$key] = $this->categoryId($key, $uk, $ru);
            }

            $inventory = app(InventoryService::class);
            $prices = app(PriceService::class);
            $variantCount = 0;
            $productCount = 0;

            foreach ($products as $productIndex => $item) {
                [$key, $brand, $category, $uk, $ru, $attribute, $sizes, $price, $oldPrice, $audiences, $file, $author, $license] = $item;
                // A completed transaction already contains every record. Do not touch
                // an existing product, even if it has since been changed manually.
                if (DB::table('product_translations')->where('locale', 'uk')
                    ->where('slug', 'demo-photo-' . $key . '-uk')->exists()) {
                    continue;
                }
                $credit = 'Photo: ' . $author . ' | '
                    . 'https://commons.wikimedia.org/wiki/File:' . rawurlencode(str_replace(' ', '_', $file))
                    . ' | ' . $license . ' | Photo from Wikimedia Commons; resized rendition where applicable.';
                $brandId = $this->brandId($brand);
                $productId = $this->productId($key, $brandId, 'ДЕМО: ' . $uk, 'ДЕМО: ' . $ru, $credit);
                CatalogAudiences751::syncProduct($productId, array_map(
                    static fn (string $slug): int => (int) $audienceIds[$slug],
                    $audiences
                ));
                DB::table('product_images')->insert([
                    'product_id' => $productId,
                    'path' => $photos[$key],
                    'alt_uk' => $uk,
                    'alt_ru' => $ru,
                    'is_primary' => true,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->linkCategory($productId, $categoryIds[$category]);
                $productCount++;

                foreach ($sizes as $sizeIndex => $size) {
                    $sku = 'DEMO-PHOTO-' . strtoupper($key) . '-' . $size;
                    $variantId = $this->variantId($productId, $sku, $sizeIndex);
                    $variantCount++;

                    if ($attribute !== null) {
                        $this->assignOption($variantId, $attribute, $size);
                    }

                    // Do not overwrite any previously assigned price.
                    if (! DB::table('variant_prices')
                        ->where('variant_id', $variantId)
                        ->where('price_list_id', DB::table('price_lists')->where('code', 'UA_RETAIL')->value('id'))
                        ->exists()) {
                        $prices->setPrice(
                            $variantId, 'UA_RETAIL', $price, $oldPrice,
                            'DEMO-PHOTO-CATALOG', (string) Str::uuid(), 0
                        );
                    }

                    // A few sizes deliberately have zero stock to test disabled sizes.
                    $quantity = ($productIndex + $sizeIndex) % 5 === 0
                        ? 0
                        : 2 + (($productIndex + $sizeIndex) % 6);

                    // Never replenish previously seeded or manually changed stock.
                    if ($quantity > 0 && ! DB::table('inventory_stocks')
                            ->where('warehouse_id', $warehouseId)
                            ->where('variant_id', $variantId)
                            ->exists()) {
                        $inventory->receiveOnce(
                            $warehouseId,
                            $variantId,
                            $quantity,
                            'DEMO-PHOTO-RECEIPT-' . $sku,
                            (string) Str::uuid()
                        );
                    }
                }
            }

            // Archive only the known legacy seed products with no photos and
            // no admin revision. Never hard-delete products or alter orders/stock.
            $legacySlugs = array_map(
                static fn (string $key): string => 'demo-bdr-' . $key . '-uk',
                ['nike-runner', 'adidas-street', 'vans-classic', 'converse-high',
                    'quiksilver-tee', 'nike-hoodie', 'tnf-jacket', 'levis-jeans',
                    'dc-backpack', 'newera-cap']
            );
            $archived = DB::table('products')
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->where('catalog_revision', 0)
                ->whereIn('id', DB::table('product_translations')
                    ->where('locale', 'uk')->whereIn('slug', $legacySlugs)->select('product_id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('product_images')
                    ->whereColumn('product_images.product_id', 'products.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('checkout_catalog_events71')
                    ->where('entity_type', 'product')->whereColumn('entity_id', 'products.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('product_variants')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('sku', 'not like', 'DEMO-BDR-%'))
                ->update(['status' => 'archived', 'updated_at' => now()]);
            return [$productCount, $variantCount, $archived];
        }, 3);

        $this->command?->info(
            "Демо-каталог готовий: {$totals[0]} товарів, {$totals[1]} SKU. Повторний запуск не дублює записи."
        );
        $this->command?->info("Архівовано старих DEMO без фото: {$totals[2]}.");
        $this->command?->warn('Тільки локальні демонстраційні товари; не реальні товарні пропозиції.');
    }

    private function preparePhoto(string $key, string $file): string
    {
        $disk = Storage::disk('public');
        $path = 'products/demo-photo/' . $key . '.jpg';
        if ($disk->exists($path)) {
            $existing = $disk->get($path);
            if (is_string($existing) && $this->validJpeg($existing)) {
                return $path;
            }
            throw new RuntimeException("Некоректний існуючий файл: {$path}");
        }

        // Use Wikimedia's published 1280px rendition for the oversized photo.
        // Other originals have been checked against the existing limits.
        $name = str_replace(' ', '_', $file);
        $hash = md5($name);
        $relative = $hash[0] . '/' . substr($hash, 0, 2) . '/' . rawurlencode($name);

        $url = $file === 'Nike Air Force 1 Browns.jpg'
            ? 'https://thumb.wikimedia.org/wikipedia/commons/thumb/'
                . $relative . '/1280px-' . rawurlencode($name)
            : 'https://upload.wikimedia.org/wikipedia/commons/' . $relative;

        $response = Http::withHeaders([
            'User-Agent' => 'BoardridersLocalDemo/1.1 (https://github.com/tetgrem/boardriders)',
        ])->connectTimeout(15)->timeout(90)->retry(3, 2000)->get($url)->throw();

        $bytes = $response->body();
        if (! $this->validJpeg($bytes)) {
            $info = @getimagesizefromstring($bytes);
            $dimensions = $info === false ? 'unknown' : $info[0] . 'x' . $info[1];
            throw new RuntimeException(
                "Не вдалося отримати JPEG: {$file} ("
                . strlen($bytes) . " bytes, {$dimensions})"
            );
        }
        if (! $disk->put($path, $bytes)) {
            throw new RuntimeException("Не вдалося зберегти фото: {$path}");
        }
        return $path;
    }

    private function validJpeg(string $bytes): bool
    {
        if (strlen($bytes) < 1000 || strlen($bytes) > 20 * 1024 * 1024) {
            return false;
        }
        $info = @getimagesizefromstring($bytes);
        return $info !== false && $info[2] === IMAGETYPE_JPEG
            && $info[0] > 0 && $info[1] > 0
            && $info[0] * $info[1] <= 40000000;
    }

    private function warehouseId(): int
    {
        $id = DB::table('warehouses')->where('code', 'DEMO-BDR-WH')->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('warehouses')->insertGetId([
            'code' => 'DEMO-BDR-WH',
            'name' => 'Демонстраційний склад BOARDRIDERS',
            'kind' => 'owned',
            'country_code' => 'UA',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function brandId(string $name): int
    {
        $slug = Str::slug($name);
        $id = DB::table('brands')->where('slug', $slug)->value('id');
        $id ??= DB::table('brands')->where('name', $name)->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('brands')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function categoryId(string $key, string $uk, string $ru): int
    {
        $slugUk = 'demo-bdr-' . $key . '-uk';
        $id = DB::table('category_translations')
            ->where('locale', 'uk')
            ->where('slug', $slugUk)
            ->value('category_id');

        if ($id === null) {
            $id = DB::table('categories')->insertGetId([
                'parent_id' => null,
                'sort_order' => 900,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['uk' => [$uk, $slugUk], 'ru' => [$ru, 'demo-bdr-' . $key . '-ru']] as $locale => [$name, $slug]) {
            if (! DB::table('category_translations')
                ->where('category_id', $id)->where('locale', $locale)->exists()) {
                DB::table('category_translations')->insert([
                    'category_id' => $id,
                    'locale' => $locale,
                    'name' => $name,
                    'slug' => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return (int) $id;
    }

    private function productId(string $key, int $brandId, string $uk, string $ru, string $credit): int
    {
        $slugUk = 'demo-photo-' . $key . '-uk';
        $id = DB::table('product_translations')
            ->where('locale', 'uk')->where('slug', $slugUk)->value('product_id');

        if ($id === null) {
            $id = DB::table('products')->insertGetId([
                'brand_id' => $brandId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['uk' => [$uk, $slugUk], 'ru' => [$ru, 'demo-photo-' . $key . '-ru']] as $locale => [$name, $slug]) {
            if (! DB::table('product_translations')
                ->where('product_id', $id)->where('locale', $locale)->exists()) {
                DB::table('product_translations')->insert([
                    'product_id' => $id,
                    'locale' => $locale,
                    'name' => $name,
                    'slug' => $slug,
                    'short_description' => 'Демонстраційний товар BOARDRIDERS / демонстрационный товар.',
                    'description' => 'Демо-картка для тестування каталогу. Це не реальна товарна пропозиція. ' . $credit,
                    'seo_title' => $name,
                    'seo_description' => 'Демонстраційний товар інтернет-магазину BOARDRIDERS.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return (int) $id;
    }

    private function linkCategory(int $productId, int $categoryId): void
    {
        if (! DB::table('product_categories')
            ->where('product_id', $productId)
            ->where('category_id', $categoryId)
            ->exists()) {
            DB::table('product_categories')->insert([
                'product_id' => $productId,
                'category_id' => $categoryId,
                'is_primary' => true,
            ]);
        }
    }

    private function variantId(int $productId, string $sku, int $sortOrder): int
    {
        $variant = DB::table('product_variants')->where('sku', $sku)->first();

        if ($variant !== null) {
            if ((int) $variant->product_id !== $productId) {
                throw new RuntimeException("SKU {$sku} вже належить іншому товару.");
            }
            return (int) $variant->id;
        }

        return (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => $sku,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignOption(int $variantId, string $attributeCode, string $optionCode): void
    {
        $attribute = DB::table('attributes')->where('code', $attributeCode)->first();
        if ($attribute === null || $attribute->type !== 'select' || ! $attribute->is_variant) {
            throw new RuntimeException("Не знайдено коректний атрибут {$attributeCode}.");
        }

        $option = DB::table('attribute_options')
            ->where('attribute_id', $attribute->id)
            ->where('code', $optionCode)
            ->first();

        if ($option === null) {
            $optionId = DB::table('attribute_options')->insertGetId([
                'attribute_id' => $attribute->id,
                'code' => $optionCode,
                'sort_order' => is_numeric($optionCode) ? (int) $optionCode : 100,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $optionId = (int) $option->id;
        }

        foreach (['uk', 'ru'] as $locale) {
            if (! DB::table('attribute_option_translations')
                ->where('attribute_option_id', $optionId)->where('locale', $locale)->exists()) {
                DB::table('attribute_option_translations')->insert([
                    'attribute_option_id' => $optionId,
                    'locale' => $locale,
                    'name' => $optionCode,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $existing = DB::table('variant_attribute_values')
            ->where('variant_id', $variantId)
            ->where('attribute_id', $attribute->id)
            ->value('option_id');

        if ($existing !== null) {
            if ((int) $existing !== $optionId) {
                throw new RuntimeException("Розмір SKU {$variantId} змінений вручну; нічого не перезаписано.");
            }
            return;
        }

        DB::table('variant_attribute_values')->insert([
            'variant_id' => $variantId,
            'attribute_id' => $attribute->id,
            'option_id' => $optionId,
        ]);
    }
}
