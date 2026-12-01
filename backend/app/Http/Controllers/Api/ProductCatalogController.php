<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\Catalog75\CatalogAudiences751;

class ProductCatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {

        $params = $request->validate([
            'locale' => 'sometimes|in:uk,ru',
            'per_page' => 'sometimes|integer|between:1,60',
            'category_id' => 'sometimes|integer|min:1',
            'in_stock' => 'sometimes|boolean',
            'brand' => [
                'sometimes',
                'string',
                'max:120',
                'regex:/^[a-z0-9][a-z0-9-]*$/',
            ],
            'sort' => 'sometimes|in:newest,price_asc,price_desc',

            'q' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],

            'size_eu' => [
                'sometimes',
                'string',
                'max:16',
                'regex:/^[0-9]+(?:[.,][0-9]+)?$/D',
            ],

            'min_price_minor' => [
                'sometimes',
                'integer',
                'min:0',
                'max:100000000000',
            ],

            'max_price_minor' => [
                'sometimes',
                'integer',
                'min:0',
                'max:100000000000',
            ],

            'sale' => 'sometimes|boolean',

            'audience' => [
                'sometimes',
                'string',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
            ],
        ]);

        $locale = $params['locale'] ?? 'uk';
        $perPage = (int) ($params['per_page'] ?? 24);
        if (
            isset(
                $params['min_price_minor'],
                $params['max_price_minor']
            )
            && (int) $params['min_price_minor']
            > (int) $params['max_price_minor']
        ) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'max_price_minor' => [
                    'Maximum price must not be below minimum price.',
                ],
            ]);
        }

        $query = $this->baseQuery($locale, $params);

        CatalogAudiences751::applyPublic(
            $query,
            $params['audience'] ?? 'all'
        );

        $search = trim((string) ($params['q'] ?? ''));

        if ($search !== '') {
            $pattern = '%' . str_replace(
                    ['!', '%', '_'],
                    ['!!', '!%', '!_'],
                    $search
                ) . '%';

            $query->where(function (Builder $sub) use ($pattern): void {
                $sub->whereRaw(
                    "uk.name ILIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "localized.name ILIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "b.name ILIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "uk.slug ILIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereRaw(
                    "localized.slug ILIKE ? ESCAPE '!'",
                    [$pattern]
                )->orWhereExists(function ($translation) use ($pattern): void {
                    $translation->selectRaw('1')
                        ->from('product_translations as search_tr')
                        ->whereColumn('search_tr.product_id', 'p.id')
                        ->whereIn('search_tr.locale', ['uk', 'ru'])
                        ->whereRaw(
                            "search_tr.name ILIKE ? ESCAPE '!'",
                            [$pattern]
                        );
                })->orWhereExists(
                    $this->variantsQuery()
                        ->selectRaw('1')
                        ->whereColumn('v.product_id', 'p.id')
                        ->whereRaw(
                            "v.sku ILIKE ? ESCAPE '!'",
                            [$pattern]
                        )
                );
            });
        }

        if (isset($params['brand'])) {
            $query->where('b.slug', $params['brand']);
        }

        if (isset($params['category_id'])) {
            if (isset($params['category_id'])) {
                $categoryId = (int) $params['category_id'];

                $query->whereRaw(<<<'SQL'
                EXISTS (
                    WITH RECURSIVE category_tree(id) AS (
                        SELECT id
                        FROM categories
                        WHERE id = ?
                          AND is_active = TRUE

                        UNION

                        SELECT child.id
                        FROM categories AS child
                        INNER JOIN category_tree AS parent
                            ON parent.id = child.parent_id
                        WHERE child.is_active = TRUE
                    )

                    SELECT 1
                    FROM product_categories AS pc_filter
                    JOIN category_tree AS tree
                        ON tree.id = pc_filter.category_id
                    WHERE pc_filter.product_id = p.id
                )
            SQL, [$categoryId]);
            }
        }

        if ($request->boolean('in_stock')) {
            $query->where('summary.available_qty', '>', 0);
        }

        $sort = $params['sort'] ?? 'newest';

        switch ($sort) {
            case 'price_asc':
                $query
                    ->orderBy('summary.min_price_minor', 'asc')
                    ->orderBy('p.id', 'asc');
                break;

            case 'price_desc':
                $query
                    ->orderBy('summary.min_price_minor', 'desc')
                    ->orderBy('p.id', 'desc');
                break;

            default:
                $query->orderBy('p.id', 'desc');
                break;
        }

        $page = $query->cursorPaginate($perPage);

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (object $row) => $this->productData($row, $locale))
                ->values(),
            'meta' => [
                'locale' => $locale,
                'per_page' => $perPage,
                'has_more' => $page->hasMorePages(),
                'next_cursor' => $page->nextCursor()?->encode(),
                'previous_cursor' => $page->previousCursor()?->encode(),
            ],
        ]);

    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $params = $request->validate([
            'locale' => 'sometimes|in:uk,ru',
        ]);

        $locale = $params['locale'] ?? 'uk';

        $product = $this->baseQuery($locale)
            ->whereRaw(
                'COALESCE(localized.slug, uk.slug) = ?',
                [$slug]
            )
            ->first();

        if ($product === null) {
            return response()->json([
                'message' => 'Товар не знайдено.',
            ], 404);
        }

        $data = $this->productData($product, $locale);

        $data['images'] = DB::table('product_images')
            ->where('product_id', $product->id)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(
                fn (object $image) => $this->imageData(
                    $image,
                    $locale,
                    $product->name
                )
            )
            ->values()
            ->all();

        $data['description'] = $product->description;
        $data['seo'] = [
            'title' => $product->seo_title,
            'description' => $product->seo_description,
        ];

        $data['variants'] = $this->variantsQuery()
            ->where('v.product_id', $product->id)
            ->orderBy('v.sort_order')
            ->orderBy('v.id')
            ->get()
            ->map(fn (object $v) => [
                'id' => (int) $v->id,
                'sku' => $v->sku,
                'barcode' => $v->barcode,
                'price' => [
                    'amount_minor' => (int) $v->price_minor,
                    'compare_at_minor' =>
                        $v->compare_at_minor === null
                            ? null
                            : (int) $v->compare_at_minor,
                    'currency' => $v->currency_code,
                ],
                'campaign' => $v->campaign_id === null
                    ? null
                    : [
                        'id' => (int) $v->campaign_id,
                        'name' => $v->campaign_name,
                        'badge' => $v->campaign_badge,
                        'ends_at' => $v->campaign_ends_at,
                        'base_price_minor' =>
                            (int) $v->base_price_minor,
                    ],
                'stock' => [
                    'available' => max(
                        0,
                        (int) $v->available_qty
                    ),
                    'in_stock' => (int) $v->available_qty > 0,
                ],
            ])
            ->values();

// Отримуємо ID усіх SKU поточного товару.
        $variantIds = $data['variants']->pluck('id')->all();

        $sizeMap = collect();

        if ($variantIds !== []) {
            $sizeMap = DB::table('variant_attribute_values as vav')
                ->join(
                    'attributes as a',
                    'a.id',
                    '=',
                    'vav.attribute_id'
                )
                ->join('attribute_options as opt', function ($join) {
                    $join->on('opt.id', '=', 'vav.option_id')
                        ->on('opt.attribute_id', '=', 'vav.attribute_id');
                })
                ->leftJoin(
                    'attribute_option_translations as tr_uk',
                    function ($join) {
                        $join->on(
                            'tr_uk.attribute_option_id',
                            '=',
                            'opt.id'
                        )->where('tr_uk.locale', '=', 'uk');
                    }
                )
                ->leftJoin(
                    'attribute_option_translations as tr',
                    function ($join) use ($locale) {
                        $join->on(
                            'tr.attribute_option_id',
                            '=',
                            'opt.id'
                        )->where('tr.locale', '=', $locale);
                    }
                )
                ->whereIn('vav.variant_id', $variantIds)
                ->where('a.code', 'shoe_size_eu')
                ->where('a.is_variant', true)
                ->where('a.is_active', true)
                ->where('opt.is_active', true)
                ->select([
                    'vav.variant_id',
                    'opt.code as size_code',
                ])
                ->selectRaw(
                    'COALESCE(tr.name, tr_uk.name, opt.code) AS size_label'
                )
                ->get()
                ->keyBy('variant_id');
        }

// Кожному SKU додаємо його власний розмір.
        $data['variants'] = $data['variants']
            ->map(function (array $variant) use ($sizeMap): array {
                $size = $sizeMap->get($variant['id']);

                $variant['size_eu'] = $size === null
                    ? null
                    : [
                        'system' => 'EU',
                        'code' => $size->size_code,
                        'label' => $size->size_label,
                    ];

                return $variant;
            })
            ->values();

// Зведений список розмірів для перемикача на сторінці.
        $data['sizes_eu'] = $data['variants']
            ->filter(
                fn (array $variant) => $variant['size_eu'] !== null
            )
            ->groupBy(
                fn (array $variant) => $variant['size_eu']['code']
            )
            ->map(function ($variants, $code): array {
                $available = $variants->sum(
                    fn (array $variant) => $variant['stock']['available']
                );

                return [
                    'code' => (string) $code,
                    'label' => $variants->first()['size_eu']['label'],
                    'available' => $available,
                    'in_stock' => $available > 0,
                ];
            })
            ->sortBy(fn (array $size) => (float) $size['code'])
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
        ]);
    }

    private function baseQuery(
        string $locale,
        array $filters = []
    ): Builder
    {
        $primaryCategory = DB::table('product_categories')
            ->select('product_id')
            ->selectRaw('MIN(category_id) AS category_id')
            ->where('is_primary', true)
            ->groupBy('product_id');

        return DB::table('products as p')
            ->join('product_translations as uk', function ($join) {
                $join->on('uk.product_id', '=', 'p.id')
                    ->where('uk.locale', '=', 'uk');
            })
            ->leftJoin(
                'product_translations as localized',
                function ($join) use ($locale) {
                    $join->on(
                        'localized.product_id',
                        '=',
                        'p.id'
                    )->where('localized.locale', '=', $locale);
                }
            )
            ->joinSub(
                $this->productSummaryQuery($filters),
                'summary',
                function ($join) {
                    $join->on(
                        'summary.product_id',
                        '=',
                        'p.id'
                    );
                }
            )
            ->leftJoin('brands as b', function ($join) {
                $join->on('b.id', '=', 'p.brand_id')
                    ->where('b.is_active', '=', true);
            })
            ->leftJoinSub(
                $primaryCategory,
                'pc_main',
                function ($join) {
                    $join->on(
                        'pc_main.product_id',
                        '=',
                        'p.id'
                    );
                }
            )
            ->leftJoin('categories as c', function ($join) {
                $join->on('c.id', '=', 'pc_main.category_id')
                    ->where('c.is_active', '=', true);
            })
            ->leftJoin(
                'category_translations as ct_uk',
                function ($join) {
                    $join->on(
                        'ct_uk.category_id',
                        '=',
                        'c.id'
                    )->where('ct_uk.locale', '=', 'uk');
                }
            )
            ->leftJoin(
                'category_translations as ct_localized',
                function ($join) use ($locale) {
                    $join->on(
                        'ct_localized.category_id',
                        '=',
                        'c.id'
                    )->where(
                        'ct_localized.locale',
                        '=',
                        $locale
                    );
                }
            )
            ->leftJoin('product_images as cover', function ($join) {
                $join->on('cover.product_id', '=', 'p.id')
                    ->where('cover.is_primary', '=', true);
            })
            ->whereIn('p.status', ['active', 'published'])
            ->whereNull('p.deleted_at')
            ->select([
                'p.id',
                'b.id as brand_id',
                'b.name as brand_name',
                'b.slug as brand_slug',
                'c.id as category_id',
                'summary.min_price_minor',
                'summary.suggested_variant_id',
                'summary.min_compare_at_minor',
                'summary.campaign_badge',
                'summary.currency_code',
                'summary.available_qty',
                'cover.path as cover_path',
                'cover.alt_uk as cover_alt_uk',
                'cover.alt_ru as cover_alt_ru',
            ])
            ->selectRaw(
                'COALESCE(localized.name, uk.name) AS name'
            )
            ->selectRaw(
                'COALESCE(localized.slug, uk.slug) AS slug'
            )
            ->selectRaw(
                'COALESCE(localized.short_description, uk.short_description) AS short_description'
            )
            ->selectRaw(
                'COALESCE(localized.description, uk.description) AS description'
            )
            ->selectRaw(
                'COALESCE(localized.seo_title, uk.seo_title) AS seo_title'
            )
            ->selectRaw(
                'COALESCE(localized.seo_description, uk.seo_description) AS seo_description'
            )
            ->selectRaw(
                'COALESCE(ct_localized.name, ct_uk.name) AS category_name'
            )
            ->selectRaw(
                'COALESCE(ct_localized.slug, ct_uk.slug) AS category_slug'
            );
    }

    private function productSummaryQuery(
        array $filters = []
    ): Builder
    {
        $variants = $this->variantsQuery();

        if (isset($filters['min_price_minor'])) {
            $variants->where(
                'vp.price_minor',
                '>=',
                (int) $filters['min_price_minor']
            );
        }

        if (isset($filters['max_price_minor'])) {
            $variants->where(
                'vp.price_minor',
                '<=',
                (int) $filters['max_price_minor']
            );
        }

        if (filter_var(
            $filters['sale'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        )) {
            $variants->whereColumn(
                'vp.compare_at_minor',
                '>',
                'vp.price_minor'
            );
        }

        if (isset($filters['size_eu'])) {
            $variants->whereExists(
                function ($sub) use ($filters): void {
                    $sub->selectRaw('1')
                        ->from('variant_attribute_values as size_value')
                        ->join(
                            'attributes as size_attribute',
                            'size_attribute.id',
                            '=',
                            'size_value.attribute_id'
                        )
                        ->join(
                            'attribute_options as size_option',
                            function ($join): void {
                                $join->on(
                                    'size_option.id',
                                    '=',
                                    'size_value.option_id'
                                )->on(
                                    'size_option.attribute_id',
                                    '=',
                                    'size_value.attribute_id'
                                );
                            }
                        )
                        ->whereColumn(
                            'size_value.variant_id',
                            'v.id'
                        )
                        ->where(
                            'size_attribute.code',
                            'shoe_size_eu'
                        )
                        ->where('size_attribute.is_variant', true)
                        ->where('size_attribute.is_active', true)
                        ->where('size_option.is_active', true)
                        ->where(
                            'size_option.code',
                            str_replace(',', '.', $filters['size_eu'])
                        );
                }
            );
        }

        if (filter_var(
            $filters['in_stock'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        )) {
            $variants->whereRaw(
                'COALESCE(stock.available_qty, 0) > 0'
            );
        }

        return $variants
            ->select('v.product_id')
            ->selectRaw(
                'MIN(vp.price_minor) AS min_price_minor'
            )
            ->selectRaw(
                '(ARRAY_AGG(
                    v.id
                    ORDER BY vp.price_minor ASC, v.id ASC
                ))[1] AS suggested_variant_id'
            )
            ->selectRaw(
                '(ARRAY_AGG(
                    vp.compare_at_minor
                    ORDER BY vp.price_minor ASC, v.id ASC
                ))[1] AS min_compare_at_minor'
            )
            ->selectRaw(
                '(ARRAY_AGG(
                    vp.campaign_badge
                    ORDER BY vp.price_minor ASC, v.id ASC
                ))[1] AS campaign_badge'
            )
            ->selectRaw(
                'MIN(pl.currency_code) AS currency_code'
            )
            ->selectRaw(
                'SUM(COALESCE(stock.available_qty, 0)) AS available_qty'
            )
            ->groupBy('v.product_id');
    }

    private function variantsQuery(): Builder
    {
        $stock = DB::table('inventory_stocks')
            ->select('variant_id')
            ->selectRaw(
                'SUM(GREATEST(on_hand_qty - reserved_qty, 0)) AS available_qty'
            )
            ->groupBy('variant_id');

        return DB::table('product_variants as v')
            ->join(
                'effective_variant_prices731 as vp',
                'vp.variant_id',
                '=',
                'v.id'
            )
            ->join('price_lists as pl', function ($join) {
                $join->on(
                    'pl.id',
                    '=',
                    'vp.price_list_id'
                )
                    ->where('pl.code', '=', 'UA_RETAIL')
                    ->where('pl.is_active', '=', true);
            })
            ->join('currencies as cu', function ($join) {
                $join->on(
                    'cu.code',
                    '=',
                    'pl.currency_code'
                )->where('cu.is_active', '=', true);
            })
            ->leftJoinSub(
                $stock,
                'stock',
                function ($join) {
                    $join->on(
                        'stock.variant_id',
                        '=',
                        'v.id'
                    );
                }
            )
            ->where('v.is_active', true)
            ->select([
                'v.id',
                'v.product_id',
                'v.sku',
                'v.barcode',
                'v.sort_order',
                'vp.price_minor',
                'vp.compare_at_minor',
                'vp.base_price_minor',
                'vp.campaign_id',
                'vp.campaign_name',
                'vp.campaign_badge',
                'vp.campaign_ends_at',
                'pl.currency_code',
            ])
            ->selectRaw(
                'COALESCE(stock.available_qty, 0) AS available_qty'
            );
    }

    private function productData(object $row, string $locale): array
    {
        return [
            'id' => (int) $row->id,

            'suggested_variant_id' =>
                (int) $row->suggested_variant_id,

            'name' => $row->name,
            'slug' => $row->slug,
            'short_description' => $row->short_description,
            'brand' => $row->brand_id === null ? null : [
                'id' => (int) $row->brand_id,
                'name' => $row->brand_name,
                'slug' => $row->brand_slug,
            ],
            'primary_category' =>
                $row->category_id === null ? null : [
                    'id' => (int) $row->category_id,
                    'name' => $row->category_name,
                    'slug' => $row->category_slug,
                ],
            'price_from' => [
                'amount_minor' =>
                    (int) $row->min_price_minor,

                ...($row->min_compare_at_minor === null
                    ? []
                    : [
                        'compare_at_minor' =>
                            (int) $row->min_compare_at_minor,
                    ]),

                'currency' => $row->currency_code,
            ],

            ...($row->campaign_badge === null
                ? []
                : [
                    'campaign_badge' => $row->campaign_badge,
                ]),
            'stock' => [
                'available' => max(
                    0,
                    (int) $row->available_qty
                ),
                'in_stock' =>
                    (int) $row->available_qty > 0,
            ],

            'image' => $row->cover_path === null
                ? null
                : [
                    'url' => $this->imageUrl($row->cover_path),
                    'alt' => (
                    $locale === 'ru'
                        ? ($row->cover_alt_ru ?: $row->cover_alt_uk)
                        : $row->cover_alt_uk
                    ) ?: $row->name,
                ],

        ];
    }

    private function imageUrl(string $path): string
    {
        return url(Storage::disk('public')->url($path));
    }

    private function imageData(
        object $image,
        string $locale,
        string $fallbackName
    ): array {
        $alt = $locale === 'ru'
            ? ($image->alt_ru ?: $image->alt_uk)
            : $image->alt_uk;

        return [
            'id' => (int) $image->id,
            'url' => $this->imageUrl($image->path),
            'alt' => $alt ?: $fallbackName,
            'is_primary' => (bool) $image->is_primary,
            'sort_order' => (int) $image->sort_order,
        ];
    }

    public function filters(Request $request): JsonResponse
    {
        $params = $request->validate([
            'locale' => 'sometimes|in:uk,ru',

            'audience' => [
                'sometimes',
                'string',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
            ],
        ]);

        $locale = $params['locale'] ?? 'uk';

        $categories = DB::select(<<<'SQL'
            WITH RECURSIVE tree AS (
                SELECT
                    c.id,
                    c.parent_id,
                    c.sort_order,
                    0 AS depth,
                    ARRAY[c.id] AS path
                FROM categories AS c
                WHERE c.parent_id IS NULL
                  AND c.is_active = TRUE

                UNION ALL

                SELECT
                    c.id,
                    c.parent_id,
                    c.sort_order,
                    tree.depth + 1,
                    tree.path || c.id
                FROM categories AS c
                JOIN tree ON tree.id = c.parent_id
                WHERE c.is_active = TRUE
                  AND NOT c.id = ANY(tree.path)
                  AND tree.depth < 32
            )

            SELECT
                tree.id,
                tree.parent_id,
                tree.depth,
                tree.sort_order,

                COALESCE(localized.name, uk.name) AS name,
                COALESCE(localized.slug, uk.slug) AS slug

            FROM tree

            JOIN category_translations AS uk
                ON uk.category_id = tree.id
                AND uk.locale = 'uk'

            LEFT JOIN category_translations AS localized
                ON localized.category_id = tree.id
                AND localized.locale = ?

            ORDER BY tree.sort_order, tree.id
        SQL, [$locale]);

        $audience = $params['audience'] ?? 'all';

        if ($audience !== 'all') {
            $products = $this->baseQuery($locale);

            CatalogAudiences751::applyPublic(
                $products,
                $audience
            );

            $usedCategories = DB::table(
                'product_categories'
            )
                ->whereIn(
                    'product_id',
                    $products
                        ->select('p.id')
                        ->distinct()
                )
                ->distinct()
                ->pluck('category_id');

            $parents = [];

            foreach ($categories as $category) {
                $parents[(int) $category->id] =
                    $category->parent_id === null
                        ? null
                        : (int) $category->parent_id;
            }

            $visible = [];

            foreach ($usedCategories as $categoryId) {
                $current = (int) $categoryId;
                $visited = [];

                // Keep visible ancestor categories.
                while (
                    array_key_exists($current, $parents)
                    && !isset($visited[$current])
                ) {
                    $visited[$current] = true;
                    $visible[$current] = true;

                    $parent = $parents[$current];

                    if ($parent === null) {
                        break;
                    }

                    $current = $parent;
                }
            }

            $categories = array_values(
                array_filter(
                    $categories,
                    static fn (object $row): bool =>
                    isset($visible[(int) $row->id])
                )
            );
        }

        $sizes = DB::table('attribute_options as opt')
            ->join(
                'attributes as a',
                'a.id',
                '=',
                'opt.attribute_id'
            )
            ->leftJoin(
                'attribute_option_translations as uk',
                function ($join): void {
                    $join->on(
                        'uk.attribute_option_id',
                        '=',
                        'opt.id'
                    )->where('uk.locale', 'uk');
                }
            )
            ->leftJoin(
                'attribute_option_translations as localized',
                function ($join) use ($locale): void {
                    $join->on(
                        'localized.attribute_option_id',
                        '=',
                        'opt.id'
                    )->where('localized.locale', $locale);
                }
            )
            ->where('a.code', 'shoe_size_eu')
            ->where('a.is_variant', true)
            ->where('a.is_active', true)
            ->where('opt.is_active', true)
            ->select('opt.code')
            ->selectRaw(
                'COALESCE(localized.name, uk.name, opt.code) AS label'
            )
            ->get()
            ->filter(
                static fn (object $row): bool =>
                    preg_match(
                        '/^[0-9]+(?:[.,][0-9]+)?$/D',
                        (string) $row->code
                    ) === 1
            )
            ->sortBy(
                static fn (object $row): float =>
                (float) str_replace(',', '.', $row->code)
            )
            ->values();

        return response()->json([
            'data' => [
                'categories' => array_map(
                    static fn (object $row): array => [
                        'id' => (int) $row->id,

                        'parent_id' => $row->parent_id === null
                            ? null
                            : (int) $row->parent_id,

                        'depth' => (int) $row->depth,
                        'sort_order' => (int) $row->sort_order,
                        'name' => $row->name,
                        'slug' => $row->slug,
                    ],
                    $categories
                ),

                'sizes_eu' => $sizes,
            ],
        ]);
    }

    public function audiences(
        Request $request
    ): JsonResponse {
        $params = $request->validate([
            'locale' => 'sometimes|in:uk,ru',
        ]);

        return response()->json([
            'data' => CatalogAudiences751::publicList(
                $params['locale'] ?? 'uk'
            ),
        ])->header('Cache-Control', 'no-store');
    }

    public function brands(
        Request $request
    ): JsonResponse {
        $params = $request->validate([
            'audience' => [
                'sometimes',
                'string',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
            ],
        ]);

        $audience =
            $params['audience'] ?? 'all';

        $query = DB::table('brands')
            ->where('is_active', true);

        if ($audience !== 'all') {
            $products = $this->baseQuery('uk');

            CatalogAudiences751::applyPublic(
                $products,
                $audience
            );

            $query->whereIn(
                'id',
                $products
                    ->select('b.id')
                    ->whereNotNull('b.id')
                    ->distinct()
            );
        }

        return response()->json([
            'data' => $query
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                    'slug',
                ]),
        ]);
    }
}
