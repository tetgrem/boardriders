<?php

declare(strict_types=1);

namespace App\Services\Catalog75;

use App\Services\Catalog71\Catalog71Products;
use App\Services\Pricing\CheckoutOrderReturnSigner;
use App\Services\Pricing\SupplierPriceService;
use App\Services\Pricing73\Pricing73Audit;
use App\Services\Pricing73\Pricing73Commands;
use App\Services\Warehouse72\Warehouse72Audit;
use App\Services\Warehouse72\Warehouse72Documents;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class Catalog7543Editor
{
    private const TABLE =
        'checkout_catalog_editor_operations7543';

    public function __construct(
        private readonly Catalog71Products $catalog,
        private readonly CheckoutOrderReturnSigner $signer,
        private readonly Pricing73Audit $pricingAudit,
        private readonly Pricing73Commands $pricing,
        private readonly SupplierPriceService $supplierPrices,
        private readonly Warehouse72Audit $warehouseAudit,
        private readonly Warehouse72Documents $warehouse,
    ) {}

    private function priceListId(): ?int
    {
        $id = DB::table('price_lists as pl')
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

        return $id === null ? null : (int) $id;
    }

    /*
     * Данные для формы создания и редактирования.
     */

    public function read(?int $productId = null): array
    {
        $this->catalog->actor();

        $product = $productId === null
            ? null
            : $this->catalog->show($productId);

        $ids = array_column(
            $product['variants'] ?? [],
            'id'
        );

        $listId = $this->priceListId();

        $pricingEnabled =
            config('pricing73.enabled') === true;

        $canPrice =
            $pricingEnabled
            && Gate::allows('pricing73.manage');

        $canViewPrice =
            $pricingEnabled
            && (
                $canPrice
                || Gate::allows('pricing73.view')
            );

        $canStock =
            config('warehouse72.enabled') === true
            && Gate::allows('warehouse72.manage');

        $canViewStock =
            config('warehouse72.enabled') === true
            && (
                $canStock
                || Gate::allows('warehouse72.view')
            );

        $prices = [];

        if ($canViewPrice && $listId !== null) {
            $prices = DB::table('variant_prices')
                ->where('price_list_id', $listId)
                ->whereIn('variant_id', $ids)
                ->get([
                    'variant_id',
                    'price_minor',
                    'compare_at_minor',
                    'revision',
                ])
                ->map(fn ($row): array => [
                    'variant_id' => (int) $row->variant_id,

                    'price_minor' =>
                        (int) $row->price_minor,

                    'compare_at_minor' =>
                        $row->compare_at_minor === null
                            ? null
                            : (int) $row->compare_at_minor,

                    'revision' => (int) $row->revision,
                ])
                ->all();
        }

        $suppliers = [];
        $costs = [];

        if ($canPrice) {
            $suppliers = DB::table('suppliers')
                ->where('is_active', true)
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                ])
                ->all();

            $costs = DB::table('supplier_prices')
                ->where('currency_code', 'UAH')
                ->whereIn('variant_id', $ids)
                ->get([
                    'variant_id',
                    'supplier_id',
                    'cost_minor',
                    'tax_mode',
                    'min_order_quantity',
                    'revision',
                ])
                ->map(fn ($row): array => [
                    'variant_id' => (int) $row->variant_id,
                    'supplier_id' => (int) $row->supplier_id,
                    'cost_minor' => (int) $row->cost_minor,
                    'tax_mode' => $row->tax_mode,
                    'min_order_quantity' =>
                        (int) $row->min_order_quantity,
                    'revision' => (int) $row->revision,
                ])
                ->all();
        }

        $warehouses = $canStock
            ? DB::table('warehouses')
                ->where('is_active', true)
                ->where('kind', 'owned')
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                ])
                ->all()
            : [];

        $stocks = $canViewStock
            ? DB::table('inventory_stocks as s')
                ->join(
                    'warehouses as w',
                    'w.id',
                    '=',
                    's.warehouse_id'
                )
                ->where('w.is_active', true)
                ->where('w.kind', 'owned')
                ->whereIn('s.variant_id', $ids)
                ->groupBy('s.variant_id')
                ->select('s.variant_id')
                ->selectRaw(
                    'SUM(s.on_hand_qty) AS on_hand'
                )
                ->selectRaw(
                    'SUM(s.reserved_qty) AS reserved'
                )
                ->get()
                ->map(fn ($row): array => [
                    'variant_id' => (int) $row->variant_id,
                    'on_hand' => (int) $row->on_hand,
                    'reserved' => (int) $row->reserved,
                ])
                ->all()
            : [];

        return [
            'product' => $product,

            'context' => [
                'can_price' =>
                    $canPrice && $listId !== null,

                'can_supplier_price' => $canPrice,

                'can_stock' => $canStock,
                'can_view_price' => $canViewPrice,
                'can_view_stock' => $canViewStock,

                'prices' => $prices,
                'supplier_prices' => $costs,
                'suppliers' => $suppliers,
                'warehouses' => $warehouses,
                'stocks' => $stocks,
            ],
        ];
    }

    /*
     * Единое атомарное сохранение.
     */

    public function save(array $data): array
    {
        $actor = $this->catalog->actor();

        $key = strtolower($data['operation_key']);

        unset($data['operation_key']);

        $hash = hash(
            'sha256',
            $this->signer->json($data)
        );

        $changes = $data['changes'];
        $commerce = $data['commerce'];

        if ($changes === [] && $commerce === []) {
            throw new DomainException(
                'Нет изменений для сохранения'
            );
        }

        foreach ($commerce as $line) {
            if (
                isset($line['price'])
                || isset($line['supplier'])
            ) {
                $this->pricingAudit->actor(true);
            }

            if ((int) ($line['quantity'] ?? 0) > 0) {
                $this->warehouseAudit->actor(true);
            }
        }

        $newFiles = [];

        try {
            return DB::transaction(function () use (
                $actor,
                $key,
                $hash,
                $data,
                $changes,
                $commerce,
                &$newFiles
            ): array {
                $this->catalog->writeLock();

                /*
                 * Повтор операции после обрыва соединения.
                 */

                $old = DB::table(self::TABLE)
                    ->where('operation_key', $key)
                    ->first();

                if ($old !== null) {
                    $event = [
                        'operation_key' =>
                            strtolower($old->operation_key),

                        'actor_id' => (int) $old->actor_id,
                        'product_id' => (int) $old->product_id,
                        'request_hash' => $old->request_hash,

                        'created_at' => CarbonImmutable::parse(
                            $old->created_at
                        )->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    ];

                    if (!hash_equals(
                        $old->event_hmac,
                        $this->signature($event)
                    )) {
                        throw new RuntimeException(
                            'Catalog editor signature mismatch'
                        );
                    }

                    if (
                        $event['actor_id'] !== $actor
                        || $event['request_hash'] !== $hash
                    ) {
                        throw new DomainException(
                            'Ключ сохранения уже использован'
                        );
                    }

                    return [
                        ...$this->read($event['product_id']),
                        'replayed' => true,
                    ];
                }

                $id = isset($data['product_id'])
                    ? (int) $data['product_id']
                    : null;

                $revision = (int) $data['expected_revision'];

                /*
                 * Создание: внутренний черновик существует
                 * только в рамках общей транзакции.
                 */

                if ($id === null) {
                    if ($revision !== 0) {
                        throw new DomainException(
                            'Invalid new product revision'
                        );
                    }

                    $uk = null;

                    foreach ($changes as $change) {
                        if (
                            $change['action'] === 'translation'
                            && $change['data']['locale'] === 'uk'
                        ) {
                            $uk = $change['data'];
                        }

                        if (
                            $change['action'] === 'status'
                            && $change['data']['status'] === 'archived'
                        ) {
                            throw new DomainException(
                                'Новый товар нельзя сразу архивировать'
                            );
                        }
                    }

                    if ($uk === null) {
                        throw new DomainException(
                            'Введите название товара на украинском'
                        );
                    }

                    $created = $this->catalog->create([
                        'name' => $uk['name'],
                        'slug' => $uk['slug'] ?? null,
                    ]);

                    $id = (int) $created['id'];

                    $revision =
                        (int) $created['revision'];
                }

                /*
                 * Все изменения каталога и коммерческие
                 * операции выполняются до проверки публикации.
                 */

                $this->catalog->changeBatch(
                    $id,
                    $revision,
                    $changes,

                    function (
                        int $productId,
                        array $events
                    ) use (
                        $commerce,
                        $data,
                        $key
                    ): array {
                        return $this->saveCommerce(
                            $productId,
                            $events,
                            $commerce,
                            $data['warehouse_id'] ?? null,
                            $key
                        );
                    },

                    function (string $path) use (
                        &$newFiles
                    ): void {
                        $newFiles[] = $path;
                    }
                );

                $event = [
                    'operation_key' => $key,
                    'actor_id' => $actor,
                    'product_id' => $id,
                    'request_hash' => $hash,

                    'created_at' => CarbonImmutable::now('UTC')
                        ->format('Y-m-d\TH:i:s.u\Z'),
                ];

                DB::table(self::TABLE)->insert([
                    ...$event,
                    'event_hmac' => $this->signature($event),
                ]);

                return [
                    ...$this->read($id),
                    'replayed' => false,
                ];
            });

        } catch (Throwable $exception) {
            /*
             * После отката удаляем только новые файлы,
             * которые больше не связаны с записями БД.
             */

            if ($newFiles !== []) {
                try {
                    DB::transaction(function () use ($newFiles): void {
                        $this->catalog->writeLock();

                        foreach (array_unique($newFiles) as $path) {
                            if (!DB::table('product_images')
                                ->where('path', $path)
                                ->exists()) {
                                Storage::disk('public')
                                    ->delete($path);
                            }
                        }
                    });
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            throw $exception;
        }
    }

    private function saveCommerce(
        int $productId,
        array $events,
        array $lines,
        mixed $warehouseId,
        string $key
    ): array {
        $newIds = [];

        foreach ($events as $event) {
            if ($event['action'] === 'variant_create') {
                $newIds[] =
                    (int) $event['payload']['variant_id'];
            }
        }

        $productVariantIds = DB::table('product_variants')
            ->where('product_id', $productId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $seen = [];
        $priceLines = [];
        $costLines = [];
        $stockLines = [];

        foreach ($lines as $line) {
            $existing = isset($line['variant_id']);
            $new = isset($line['new_index']);

            if ($existing === $new) {
                throw new DomainException(
                    'Некорректная ссылка на SKU'
                );
            }

            $variantId = $existing
                ? (int) $line['variant_id']
                : ($newIds[(int) $line['new_index']] ?? 0);

            if (
                !in_array(
                    $variantId,
                    $productVariantIds,
                    true
                )
                || isset($seen[$variantId])
            ) {
                throw new DomainException(
                    'Недоступный или повторяющийся SKU'
                );
            }

            $seen[$variantId] = true;

            if (isset($line['price'])) {
                $price = $line['price'];

                $amount = (int) $price['price_minor'];

                $compare = isset($price['compare_at_minor'])
                    ? (int) $price['compare_at_minor']
                    : null;

                if (
                    $compare !== null
                    && $compare <= $amount
                ) {
                    throw new DomainException(
                        'Старая цена должна быть выше текущей'
                    );
                }

                $priceLines[] = [
                    'variant_id' => $variantId,
                    'price_minor' => $amount,
                    'compare_at_minor' => $compare,

                    'expected_revision' =>
                        (int) $price['expected_revision'],
                ];
            }

            if (isset($line['supplier'])) {
                $costLines[] = [
                    'variant_id' => $variantId,
                    ...$line['supplier'],
                ];
            }

            $quantity = (int) ($line['quantity'] ?? 0);

            if ($quantity > 0) {
                $stockLines[] = [
                    'variant_id' => $variantId,
                    'quantity' => $quantity,
                ];
            }
        }

        /*
         * Розничные цены через существующий Pricing73.
         */

        if ($priceLines !== []) {
            $this->pricingAudit->actor(true);

            $listId = $this->priceListId();

            if ($listId === null) {
                throw new DomainException(
                    'Прайс-лист UA_RETAIL недоступен'
                );
            }

            foreach (array_chunk(
                         $priceLines,
                         max(1, (int) config(
                             'pricing73.max_price_lines',
                             100
                         ))
                     ) as $chunk) {
                $this->pricing->submit(
                    (string) Str::uuid(),
                    'prices_save',
                    [
                        'price_list_id' => $listId,
                        'lines' => $chunk,
                    ]
                );
            }
        }

        /*
         * Закупочные цены.
         * Не смешиваем их с розничными ценами.
         */

        if ($costLines !== []) {
            $this->pricingAudit->actor(true);

            foreach ($costLines as $line) {
                $this->supplierPrices->setPrice(
                    (int) $line['supplier_id'],
                    (int) $line['variant_id'],
                    'UAH',
                    (int) $line['cost_minor'],
                    $line['tax_mode'],
                    (int) $line['min_order_quantity'],
                    'CAT7543-' . $key,
                    (string) Str::uuid(),
                    (int) $line['expected_revision']
                );
            }
        }

        /*
         * Складские поступления.
         */

        if ($stockLines !== []) {
            $this->warehouseAudit->actor(true);

            if ($warehouseId === null) {
                throw new DomainException(
                    'Выберите склад для поступления'
                );
            }

            foreach (array_chunk(
                         $stockLines,
                         max(1, (int) config(
                             'warehouse72.max_document_lines',
                             50
                         ))
                     ) as $index => $chunk) {
                $this->warehouse->submit([
                    'operation_key' => (string) Str::uuid(),
                    'kind' => 'receipt',
                    'warehouse_id' => (int) $warehouseId,

                    'reference' =>
                        'CAT7543-' . $key . '-' . $index,

                    'note' =>
                        'Надходження через редактор товару #'
                        . $productId,

                    'lines' => $chunk,
                ]);
            }
        }

        /*
         * В общий каталог-аудит не записываем закупочные
         * суммы, чтобы не раскрывать их другим ролям.
         */

        return [
            'price_count' => count($priceLines),
            'supplier_price_count' => count($costLines),
            'stock_line_count' => count($stockLines),
            'operation_key' => $key,
        ];
    }

    private function signature(array $event): string
    {
        return $this->signer->digest([
            'domain' => 'boardriders-catalog-editor7543-v1',
            ...$event,
        ]);
    }
}
