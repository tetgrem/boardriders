<?php

declare(strict_types=1);

namespace App\Services\Catalog75;

use App\Services\Catalog71\Catalog71Products;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Catalog754ProductList
{
    public function __construct(
        private readonly Catalog71Products $catalog
    ) {}

    public function page(array $filters): array
    {
        $this->catalog->actor();

        $limit = (int) ($filters['limit'] ?? 25);
        $page = (int) ($filters['page'] ?? 1);

        $base = DB::table('products as p')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('product_translations as tr', function ($join): void {
                $join->on('tr.product_id', '=', 'p.id')
                    ->where('tr.locale', 'uk');
            })
            ->whereNull('p.deleted_at');

        /*
         * Загальна статистика каталогу.
         */

        $summary = DB::table('products as p')
            ->whereNull('p.deleted_at')
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(*) FILTER (
                    WHERE status = 'active'
                ) AS active,
                COUNT(*) FILTER (
                    WHERE status = 'draft'
                ) AS draft,
                COUNT(*) FILTER (
                    WHERE status = 'archived'
                ) AS archived
            ")
            ->first();

        $outOfStock = DB::table('products as p')
            ->whereNull('p.deleted_at')
            ->where('p.status', 'active')
            ->whereNotExists($this->positiveStock())
            ->count();

        /*
         * Фільтрація.
         */

        if (($filters['status'] ?? 'all') !== 'all') {
            $base->where('p.status', $filters['status']);
        }

        if (isset($filters['brand_id'])) {
            $base->where(
                'p.brand_id',
                (int) $filters['brand_id']
            );
        }

        foreach ([
                     'category_id' => 'product_categories',
                     'audience_id' => 'product_audiences',
                 ] as $key => $table) {
            if (isset($filters[$key])) {
                $base->whereExists(
                    DB::table($table . ' as f')
                        ->selectRaw('1')
                        ->whereColumn('f.product_id', 'p.id')
                        ->where(
                            'f.' . $key,
                            (int) $filters[$key]
                        )
                );
            }
        }

        $stockStatus = $filters['stock_status'] ?? 'all';

        if ($stockStatus === 'in_stock') {
            $base->whereExists($this->positiveStock());
        }

        if ($stockStatus === 'out_of_stock') {
            $base->whereNotExists($this->positiveStock());
        }

        /*
         * Пошук за назвою, брендом, SKU та штрихкодом.
         */

        $search = trim((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            $pattern = '%' . str_replace(
                    ['\\', '%', '_'],
                    ['\\\\', '\\%', '\\_'],
                    $search
                ) . '%';

            $base->where(function (Builder $q) use ($pattern): void {
                $q->where('b.name', 'ilike', $pattern)
                    ->orWhereExists(
                        DB::table('product_translations as t')
                            ->selectRaw('1')
                            ->whereColumn('t.product_id', 'p.id')
                            ->where(function (Builder $x) use ($pattern): void {
                                $x->where('t.name', 'ilike', $pattern)
                                    ->orWhere('t.slug', 'ilike', $pattern);
                            })
                    )
                    ->orWhereExists(
                        DB::table('product_variants as v')
                            ->selectRaw('1')
                            ->whereColumn('v.product_id', 'p.id')
                            ->where(function (Builder $x) use ($pattern): void {
                                $x->where('v.sku', 'ilike', $pattern)
                                    ->orWhere('v.barcode', 'ilike', $pattern);
                            })
                    );
            });
        }

        /*
         * Пагінація.
         */

        $total = (clone $base)->count('p.id');

        $pageCount = max(
            1,
            (int) ceil($total / $limit)
        );

        $page = min($page, $pageCount);

        /*
         * Актуальні роздрібні ціни.
         *
         * Використовуємо existing effective price view,
         * щоб враховувати автоматичні акції 73.1.
         */

        $prices = DB::table('product_variants as v')
            ->join(
                'effective_variant_prices731 as ep',
                'ep.variant_id',
                '=',
                'v.id'
            )
            ->join(
                'price_lists as pl',
                'pl.id',
                '=',
                'ep.price_list_id'
            )
            ->join(
                'currencies as cu',
                'cu.code',
                '=',
                'pl.currency_code'
            )
            ->whereColumn('v.product_id', 'p.id')
            ->where('v.is_active', true)
            ->where('pl.code', 'UA_RETAIL')
            ->where('pl.is_active', true)
            ->where('cu.is_active', true);

        $variants = DB::table('product_variants as v')
            ->whereColumn('v.product_id', 'p.id');

        /*
         * Основна вибірка товарів.
         */

        $query = $base->select([
            'p.id',
            'p.status',
            'p.catalog_revision',
            'p.updated_at',
            'tr.name',
            'tr.slug',
            'b.name as brand_name',
        ])
            ->selectSub(
                (clone $variants)->selectRaw('COUNT(*)'),
                'variant_count'
            )
            ->selectSub(
                (clone $variants)
                    ->where('v.is_active', true)
                    ->selectRaw('COUNT(*)'),
                'active_variant_count'
            )
            ->selectSub(
                (clone $prices)->selectRaw('MIN(ep.price_minor)'),
                'min_price_minor'
            )
            ->selectSub(
                (clone $prices)->selectRaw('MAX(ep.price_minor)'),
                'max_price_minor'
            )
            ->selectSub(
                (clone $prices)
                    ->select('ep.compare_at_minor')
                    ->orderBy('ep.price_minor')
                    ->orderBy('v.id')
                    ->limit(1),
                'compare_at_minor'
            )
            ->selectSub(
                (clone $prices)->selectRaw('COUNT(*)'),
                'priced_variant_count'
            )
            ->selectSub(
                $this->stock()->selectRaw(
                    'COALESCE(SUM(s.on_hand_qty - s.reserved_qty), 0)'
                ),
                'available_qty'
            )
            ->selectSub(
                DB::table('product_images as i')
                    ->select('i.path')
                    ->whereColumn('i.product_id', 'p.id')
                    ->orderByDesc('i.is_primary')
                    ->orderBy('i.sort_order')
                    ->orderBy('i.id')
                    ->limit(1),
                'image_path'
            );

        /*
         * Сортування.
         */

        match ($filters['sort'] ?? 'newest') {
            'name_asc' =>
            $query->orderByRaw('tr.name ASC NULLS LAST'),

            'name_desc' =>
            $query->orderByRaw('tr.name DESC NULLS LAST'),

            'price_asc' =>
            $query->orderByRaw('min_price_minor ASC NULLS LAST'),

            'price_desc' =>
            $query->orderByRaw('min_price_minor DESC NULLS LAST'),

            'stock_asc' =>
            $query->orderBy('available_qty'),

            'stock_desc' =>
            $query->orderByDesc('available_qty'),

            'updated' =>
            $query->orderByDesc('p.updated_at'),

            default => $query,
        };

        $rows = $query
            ->orderByDesc('p.id')
            ->forPage($page, $limit)
            ->get();

        $ids = $rows->pluck('id')->all();

        /*
         * Категорії товарів.
         */

        $categories = DB::table('product_categories as pc')
            ->leftJoin(
                'category_translations as ct',
                function ($join): void {
                    $join->on(
                        'ct.category_id',
                        '=',
                        'pc.category_id'
                    )->where('ct.locale', 'uk');
                }
            )
            ->whereIn('pc.product_id', $ids)
            ->orderByDesc('pc.is_primary')
            ->orderBy('pc.category_id')
            ->get([
                'pc.product_id',
                'pc.category_id as id',
                'ct.name',
                'pc.is_primary',
            ])
            ->groupBy('product_id');

        /*
         * Аудиторії товарів.
         */

        $audiences = DB::table('product_audiences as pa')
            ->join(
                'catalog_audiences as a',
                'a.id',
                '=',
                'pa.audience_id'
            )
            ->whereIn('pa.product_id', $ids)
            ->orderBy('a.sort_order')
            ->orderBy('a.id')
            ->get([
                'pa.product_id',
                'a.id',
                'a.name',
                'a.is_active',
            ])
            ->groupBy('product_id');

        return [
            'items' => $rows->map(fn (object $r): array => [
                'id' => (int) $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'brand_name' => $r->brand_name,
                'status' => $r->status,
                'revision' => (int) $r->catalog_revision,
                'updated_at' => $r->updated_at,

                'variant_count' =>
                    (int) $r->variant_count,

                'active_variant_count' =>
                    (int) $r->active_variant_count,

                'priced_variant_count' =>
                    (int) $r->priced_variant_count,

                'min_price_minor' =>
                    $r->min_price_minor === null
                        ? null
                        : (int) $r->min_price_minor,

                'max_price_minor' =>
                    $r->max_price_minor === null
                        ? null
                        : (int) $r->max_price_minor,

                'compare_at_minor' =>
                    $r->compare_at_minor === null
                        ? null
                        : (int) $r->compare_at_minor,

                'available_qty' =>
                    (int) $r->available_qty,

                'image_url' =>
                    $r->image_path === null
                        ? null
                        : '/storage/' . $r->image_path,

                'categories' => $categories
                    ->get($r->id, collect())
                    ->map(fn ($c) => [
                        'id' => (int) $c->id,
                        'name' => $c->name,
                        'is_primary' => (bool) $c->is_primary,
                    ])
                    ->values()
                    ->all(),

                'audiences' => $audiences
                    ->get($r->id, collect())
                    ->map(fn ($a) => [
                        'id' => (int) $a->id,
                        'name' => $a->name,
                        'is_active' => (bool) $a->is_active,
                    ])
                    ->values()
                    ->all(),

            ])->all(),

            'total' => $total,
            'page' => $page,
            'page_count' => $pageCount,

            'summary' => [
                'total' => (int) $summary->total,
                'active' => (int) $summary->active,
                'draft' => (int) $summary->draft,
                'archived' => (int) $summary->archived,
                'active_out_of_stock' => (int) $outOfStock,
            ],
        ];
    }

    private function stock(): Builder
    {
        return DB::table('product_variants as v')
            ->join(
                'inventory_stocks as s',
                's.variant_id',
                '=',
                'v.id'
            )
            ->join(
                'warehouses as w',
                'w.id',
                '=',
                's.warehouse_id'
            )
            ->whereColumn('v.product_id', 'p.id')
            ->where('v.is_active', true)
            ->where('w.is_active', true);
    }

    private function positiveStock(): Builder
    {
        return $this->stock()
            ->selectRaw('1')
            ->whereColumn(
                's.on_hand_qty',
                '>',
                's.reserved_qty'
            );
    }
}
