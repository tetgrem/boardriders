<?php

declare(strict_types=1);

namespace App\Services\Catalog75;

use App\Services\Catalog71\Catalog71Products;
use App\Services\Pricing\CheckoutOrderReturnSigner;
use App\Services\Pricing73\Pricing73Audit;
use App\Services\Pricing73\Pricing73Commands;
use App\Services\Warehouse72\Warehouse72Audit;
use App\Services\Warehouse72\Warehouse72Documents;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class Catalog7543Creation
{
    public function __construct(
        private readonly Catalog71Products $catalog,
        private readonly CheckoutOrderReturnSigner $signer,
        private readonly Pricing73Audit $pricingAudit,
        private readonly Pricing73Commands $pricing,
        private readonly Warehouse72Audit $warehouseAudit,
        private readonly Warehouse72Documents $warehouse,
    ) {}

    public function create(array $data): array
    {
        $actor = $this->catalog->actor();

        $key = strtolower($data['operation_key']);

        unset($data['operation_key']);

        $variants = $data['variants'];

        $hasPrices = false;
        $hasStock = false;

        foreach ($variants as $variant) {
            $price = isset($variant['price_minor'])
                ? (int) $variant['price_minor']
                : null;

            $compare = isset($variant['compare_at_minor'])
                ? (int) $variant['compare_at_minor']
                : null;

            if ($compare !== null
                && ($price === null || $compare <= $price)) {
                throw new DomainException(
                    'Старая цена должна быть выше текущей'
                );
            }

            if ($price !== null) {
                $hasPrices = true;
            }

            if ((int) ($variant['quantity'] ?? 0) > 0) {
                $hasStock = true;
            }
        }

        /*
         * Не обходим существующие права доступа.
         */

        if ($hasPrices) {
            $this->pricingAudit->actor(true);
        }

        if ($hasStock) {
            $this->warehouseAudit->actor(true);

            if (empty($data['warehouse_id'])) {
                throw new DomainException(
                    'Выберите склад для начального поступления'
                );
            }
        }

        $requestHash = hash(
            'sha256',
            $this->signer->json($data)
        );

        return DB::transaction(function () use (
            $actor,
            $key,
            $data,
            $variants,
            $requestHash,
            $hasPrices
        ): array {

            /*
             * Защита от параллельного повторения запроса.
             */

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['catalog7543-create:' . $key]
            );

            $existing = DB::table(
                'checkout_catalog_operations7543'
            )
                ->where('operation_key', $key)
                ->first();

            if ($existing !== null) {
                $event = $this->eventFromRow($existing);

                if (!hash_equals(
                    (string) $existing->event_hmac,
                    $this->signature($event)
                )) {
                    throw new RuntimeException(
                        'Product creation signature mismatch'
                    );
                }

                if ($event['actor_id'] !== $actor
                    || $event['request_hash'] !== $requestHash) {
                    throw new DomainException(
                        'Ключ создания товара уже использован'
                    );
                }

                return [
                    'product' => $this->catalog->show(
                        $event['product_id']
                    ),
                    'replayed' => true,
                ];
            }

            $priceListId = null;

            if ($hasPrices) {
                $priceListId = DB::table('price_lists as pl')
                    ->join(
                        'currencies as c',
                        'c.code',
                        '=',
                        'pl.currency_code'
                    )
                    ->where('pl.code', 'UA_RETAIL')
                    ->where('pl.type', 'retail')
                    ->where('pl.currency_code', 'UAH')
                    ->where('pl.is_active', true)
                    ->where('c.is_active', true)
                    ->value('pl.id');

                if ($priceListId === null) {
                    throw new DomainException(
                        'Розничный прайс-лист UA_RETAIL недоступен'
                    );
                }
            }

            /*
             * 1. Создаём внутренний черновик.
             *
             * Он не будет виден другим транзакциям,
             * пока вся операция не завершится.
             */

            $translation = [
                ...$data['translation'],
                'locale' => 'uk',
            ];

            $product = $this->catalog->create([
                'name' => $translation['name'],
                'slug' => $translation['slug'] ?? null,
            ]);

            $id = (int) $product['id'];

            /*
             * 2. Основная информация и характеристики.
             */

            $changes = [
                [
                    'action' => 'details',
                    'data' => $data['details'],
                ],
                [
                    'action' => 'translation',
                    'data' => $translation,
                ],
            ];

            foreach ($data['attributes'] ?? [] as $attribute) {
                $changes[] = [
                    'action' => 'attribute',
                    'data' => $attribute,
                ];
            }

            /*
             * 3. Создаём варианты с автоматическими SKU.
             */

            foreach ($variants as $index => $variant) {
                $changes[] = [
                    'action' => 'variant_create',
                    'data' => [
                        'sku' => $variant['sku'] ?? null,
                        'barcode' => $variant['barcode'] ?? null,
                        'weight_grams' =>
                            $variant['weight_grams'] ?? null,

                        'sort_order' => $index,

                        'option_ids' => $variant['option_ids'],

                        'is_active' =>
                            (bool) ($variant['is_active'] ?? true),
                    ],
                ];
            }

            $product = $this->catalog->changeBatch(
                $id,
                (int) $product['revision'],
                $changes
            );

            /*
             * Соединяем варианты запроса
             * с созданными SKU по sort_order.
             */

            $createdVariants = collect($product['variants'])
                ->keyBy('sort_order');

            if ($createdVariants->count() !== count($variants)) {
                throw new RuntimeException(
                    'Created variant count mismatch'
                );
            }

            $priceLines = [];
            $stockLines = [];

            foreach ($variants as $index => $variant) {
                $created = $createdVariants->get($index);

                if ($created === null) {
                    throw new RuntimeException(
                        'Created SKU mapping failed'
                    );
                }

                $variantId = (int) $created['id'];

                if (isset($variant['price_minor'])) {
                    $priceLines[] = [
                        'variant_id' => $variantId,
                        'price_minor' =>
                            (int) $variant['price_minor'],

                        'compare_at_minor' =>
                            isset($variant['compare_at_minor'])
                                ? (int) $variant['compare_at_minor']
                                : null,

                        'expected_revision' => 0,
                    ];
                }

                $quantity = (int) ($variant['quantity'] ?? 0);

                if ($quantity > 0) {
                    $stockLines[] = [
                        'variant_id' => $variantId,
                        'quantity' => $quantity,
                    ];
                }
            }

            /*
             * 4. Устанавливаем цены через Pricing73.
             *
             * Сохраняются история цен и аудит.
             */

            if ($priceLines !== []) {
                $this->pricing->submit(
                    (string) Str::uuid(),
                    'prices_save',
                    [
                        'price_list_id' => (int) $priceListId,
                        'lines' => $priceLines,
                    ]
                );
            }

            /*
             * 5. Начальное поступление через Warehouse72.
             *
             * Никаких прямых изменений inventory_stocks.
             */

            if ($stockLines !== []) {
                $this->warehouse->submit([
                    'operation_key' => (string) Str::uuid(),
                    'kind' => 'receipt',

                    'warehouse_id' =>
                        (int) $data['warehouse_id'],

                    'reference' => 'CAT7543-' . $key,

                    'note' =>
                        'Початкове надходження товару #' . $id,

                    'lines' => $stockLines,
                ]);
            }

            /*
             * 6. Публикуем только после создания SKU,
             * цен и складских операций.
             */

            if ($data['status'] === 'active') {
                $product = $this->catalog->change(
                    $id,
                    'status',
                    (int) $product['revision'],
                    ['status' => 'active']
                );
            }

            /*
             * 7. Подписанный журнал создания товара.
             */

            $event = [
                'operation_key' => $key,
                'actor_id' => $actor,
                'product_id' => $id,
                'request_hash' => $requestHash,

                'created_at' => CarbonImmutable::now('UTC')
                    ->format('Y-m-d\TH:i:s.u\Z'),
            ];

            DB::table('checkout_catalog_operations7543')
                ->insert([
                    ...$event,
                    'event_hmac' => $this->signature($event),
                ]);

            return [
                'product' => $this->catalog->show($id),
                'replayed' => false,
            ];
        });
    }

    private function eventFromRow(object $row): array
    {
        return [
            'operation_key' =>
                strtolower((string) $row->operation_key),

            'actor_id' => (int) $row->actor_id,

            'product_id' => (int) $row->product_id,

            'request_hash' => (string) $row->request_hash,

            'created_at' => CarbonImmutable::parse(
                (string) $row->created_at
            )->utc()->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }

    private function signature(array $event): string
    {
        return $this->signer->digest([
            'domain' => 'boardriders-catalog7543-v1',
            ...$event,
        ]);
    }
}
