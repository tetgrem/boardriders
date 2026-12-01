<?php

declare(strict_types=1);

namespace App\Services\Catalog75;

use App\Services\Catalog71\Catalog71Audit;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CatalogAudiences751
{
    public const MAX_AUDIENCES = 100;

    private const RESERVED_SLUGS = [
        'all',
        'products',
        'brands',
        'cart',
        'checkout',
        'account',
        'login',
        'register',
        'favorites',
        'search',
        'sale',
        'admin',
        'api',
        'orders',
        'profile',
        'wishlist',
        'delivery',
        'returns',
        'contacts',
        'about',
    ];

    public function __construct(
        private readonly Catalog71Audit $audit
    ) {}

    public static function adminList(): array
    {
        return DB::table('catalog_audiences')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'slug',
                'name',
                'name_ru',
                'is_active',
                'sort_order',
                'catalog_revision',
            ])
            ->all();
    }

    public static function publicList(
        string $locale
    ): array {
        return DB::table('catalog_audiences')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,

                'slug' => (string) $row->slug,

                'name' => $locale === 'ru'
                    ? (string) $row->name_ru
                    : (string) $row->name,

                'sort_order' => (int) $row->sort_order,
            ])
            ->all();
    }

    public function save(
        array $data,
        int $actor
    ): array {
        return DB::transaction(function () use (
            $data,
            $actor
        ): array {
            // Use the existing catalog write lock.
            DB::select(
                'SELECT pg_advisory_xact_lock(710071)'
            );

            $id = isset($data['id'])
                ? (int) $data['id']
                : null;

            $expected =
                (int) $data['expected_revision'];

            $slug = (string) $data['slug'];

            $name = trim((string) $data['name']);

            $nameRu = trim((string) $data['name_ru']);

            if (
                strlen($slug) > 64
                || !preg_match(
                    '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                    $slug
                )
                || in_array(
                    $slug,
                    self::RESERVED_SLUGS,
                    true
                )
            ) {
                throw new DomainException(
                    'Invalid or reserved audience slug'
                );
            }

            if (
                $name === ''
                || $nameRu === ''
                || mb_strlen($name) > 120
                || mb_strlen($nameRu) > 120
            ) {
                throw new DomainException(
                    'Invalid audience name'
                );
            }

            $current = 0;

            if ($id !== null) {
                $row = DB::table('catalog_audiences')
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->first();

                if ($row === null) {
                    abort(404, 'Audience not found');
                }

                $current =
                    (int) $row->catalog_revision;

                $this->audit->assertRevision(
                    'audience',
                    $id,
                    $current
                );

                if (
                    $current !== $expected
                    || $current >= 2147483646
                ) {
                    throw new DomainException(
                        'Audience changed. Refresh the page'
                    );
                }

                // Preserve permanent public URLs.
                if ($slug !== $row->slug) {
                    throw new DomainException(
                        'Existing audience slug cannot be changed'
                    );
                }
            } else {
                if ($expected !== 0) {
                    throw new DomainException(
                        'Invalid new audience revision'
                    );
                }

                if (
                    DB::table('catalog_audiences')->count()
                    >= self::MAX_AUDIENCES
                ) {
                    throw new DomainException(
                        'Audience directory size limit reached'
                    );
                }
            }

            $duplicate = DB::table('catalog_audiences')
                ->where('slug', $slug);

            if ($id !== null) {
                $duplicate->where('id', '<>', $id);
            }

            if ($duplicate->exists()) {
                throw new DomainException(
                    'Audience slug already exists'
                );
            }

            $revision = $current + 1;

            $values = [
                'slug' => $slug,
                'name' => $name,
                'name_ru' => $nameRu,

                'is_active' =>
                    (bool) $data['is_active'],

                'sort_order' =>
                    (int) ($data['sort_order'] ?? 0),

                'catalog_revision' => $revision,
                'updated_at' => now(),
            ];

            $created = $id === null;

            if ($created) {
                $id = (int) DB::table(
                    'catalog_audiences'
                )->insertGetId([
                    ...$values,
                    'created_at' => now(),
                ]);
            } else {
                DB::table('catalog_audiences')
                    ->where('id', $id)
                    ->update($values);
            }

            $this->audit->append(
                'audience',
                $id,
                $revision,
                $actor,
                $created ? 'created' : 'updated',
                [
                    'slug' => $slug,
                    'name' => $name,
                    'name_ru' => $nameRu,

                    'is_active' =>
                        $values['is_active'],

                    'sort_order' =>
                        $values['sort_order'],
                ]
            );

            return [
                'id' => $id,
                'revision' => $revision,
                'kind' => 'audience',
            ];
        }, 3);
    }

    public static function productIds(
        int $productId
    ): array {
        return DB::table('product_audiences')
            ->where('product_id', $productId)
            ->orderBy('audience_id')
            ->pluck('audience_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public static function syncProduct(
        int $productId,
        array $audienceIds
    ): array {
        // Called inside the existing catalog transaction.
        $ids = array_values(array_unique(
            array_map('intval', $audienceIds)
        ));

        sort($ids, SORT_NUMERIC);

        if (
            count($ids) > self::MAX_AUDIENCES
            || in_array(0, $ids, true)
        ) {
            throw new DomainException(
                'Invalid product audiences'
            );
        }

        if (
            DB::table('catalog_audiences')
                ->whereIn('id', $ids)
                ->count() !== count($ids)
        ) {
            throw new DomainException(
                'Audience does not exist'
            );
        }

        DB::table('product_audiences')
            ->where('product_id', $productId)
            ->delete();

        if ($ids !== []) {
            DB::table('product_audiences')->insert(
                array_map(
                    static fn (int $id): array => [
                        'product_id' => $productId,
                        'audience_id' => $id,
                    ],
                    $ids
                )
            );
        }

        return $ids;
    }

    public static function applyPublic(
        Builder $query,
        string $slug
    ): Builder {
        if ($slug === 'all') {
            return $query;
        }

        $id = DB::table('catalog_audiences')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->value('id');

        if ($id === null) {
            abort(404, 'Audience not available');
        }

        return $query->whereExists(
            function (Builder $sub) use ($id): void {
                $sub->selectRaw('1')
                    ->from('product_audiences as pa')
                    ->join(
                        'catalog_audiences as audience',
                        'audience.id',
                        '=',
                        'pa.audience_id'
                    )
                    ->whereColumn(
                        'pa.product_id',
                        'p.id'
                    )
                    ->where('pa.audience_id', $id)
                    ->where('audience.is_active', true);
            }
        );
    }
}
