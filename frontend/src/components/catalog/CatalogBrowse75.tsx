"use client";

import Link from "next/link";

import { useRouter } from "next/navigation";

import {
    storefrontHome752,
    storefrontCategory752,
} from "@/lib/storefront752";

import {
    useEffect,
    useRef,
    useState,
} from "react";

import ProductCard from "./ProductCard";
import CatalogSort753 from "./CatalogSort753";
import CatalogFilters from "./CatalogFilters";
import StoreSearch75 from "./StoreSearch75";

import type {
    CatalogBrand,
    CatalogDirectory75,
    CatalogFilters as Filters,
    CatalogPage,
    Locale,
} from "@/lib/catalog";

import {
    catalogParams75,
    catalogUrl75,
} from "@/lib/catalog75";

type Props = {
    locale: Locale;
    brands: CatalogBrand[];
    directory: CatalogDirectory75;
    initialFilters: Filters;
    initialPage: CatalogPage;
    audienceName?: string;
    categorySlug?: string;
};

export default function CatalogBrowse75({
                                            locale,
                                            brands,
                                            directory,
                                            initialFilters,
                                            initialPage,
                                            audienceName,
                                            categorySlug,
                                        }: Props) {
    const uk = locale === "uk";

    const router = useRouter();

    const audience =
        initialFilters.audience ?? "all";

    function browseUrl(next: Filters): string {
        if (
            categorySlug
            && next.categoryId === initialFilters.categoryId
        ) {
            const params = catalogParams75(next);

            params.delete("audience");
            params.delete("category_id");

            const path = storefrontCategory752(
                locale,
                audience,
                categorySlug,
            );

            const query = params.toString();

            return `${path}${query ? `?${query}` : ""}`;
        }

        return catalogUrl75(locale, {
            ...next,
            audience,
        });
    }

    const [filters, setFilters] =
        useState<Filters>(initialFilters);

    const filtersRef = useRef(initialFilters);

    const changedRef = useRef(false);

    const [query, setQuery] = useState(
        initialFilters.q ?? ""
    );

    const [page, setPage] =
        useState<CatalogPage | null>(initialPage);

    const [loading, setLoading] =
        useState(false);

    const [error, setError] =
        useState<string | null>(null);

    const [revision, setRevision] =
        useState(0);

    const [filterOpen, setFilterOpen] =
        useState(false);

    const [filterReset, setFilterReset] =
        useState(0);

    const requestKey =
        catalogParams75(filters).toString();

    function apply(
        patch: Partial<Filters>,
        replace = false
    ) {
        const next: Filters = {
            ...(replace
                ? {}
                : filtersRef.current),

            ...patch,

            // Аудиторія не змінюється фільтрами.
            audience,

            // Нові фільтри починаються з першої сторінки.
            cursor: undefined,
        };

        const before =
            catalogParams75(
                filtersRef.current
            ).toString();

        const after =
            catalogParams75(next).toString();

        if (before === after) return;

// При переході до іншої категорії виходимо
// зі сторінки конкретної категорії.
        if (
            categorySlug
            && next.categoryId !== initialFilters.categoryId
        ) {
            router.replace(
                catalogUrl75(locale, next),
                { scroll: false },
            );

            return;
        }

        changedRef.current = true;

        filtersRef.current = next;

        setFilters(next);
        setPage(null);
        setError(null);
        setLoading(true);

        window.history.replaceState(
            null,
            "",
            browseUrl(next)
        );
    }

    function reset() {
        setQuery("");

        setFilterReset(
            (old) => old + 1
        );

        apply({
            sort: "newest",
        }, true);
    }

    useEffect(() => {
        if (!changedRef.current) return;

        const controller = new AbortController();

        let live = true;

        const params =
            new URLSearchParams(requestKey);

        params.set("locale", locale);
        params.set("per_page", "24");

        setLoading(true);
        setError(null);

        fetch(
            `/api/storefront75/catalog?${params}`,
            {
                cache: "no-store",
                signal: controller.signal,
            }
        )
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error("Catalog unavailable");
                }

                return await response.json() as CatalogPage;
            })
            .then((result) => {
                if (live) {
                    setPage(result);
                }
            })
            .catch(() => {
                if (live && !controller.signal.aborted) {
                    setError(
                        uk
                            ? "Не вдалося завантажити товари."
                            : "Не удалось загрузить товары."
                    );
                }
            })
            .finally(() => {
                if (live) {
                    setLoading(false);
                }
            });

        return () => {
            live = false;
            controller.abort();
        };
    }, [requestKey, locale, uk, revision]);

    const category = directory.categories.find(
        (item) => item.id === filters.categoryId
    );

    const brand = brands.find(
        (item) => item.slug === filters.brand
    );

    const title = filters.q
        ? (uk ? "Результати пошуку" : "Результаты поиска")
        : filters.sale
            ? (uk ? "Розпродаж" : "Распродажа")
            : category?.name
            ?? brand?.name
            ?? (uk ? "Каталог товарів" : "Каталог товаров");

    const waiting =
        query.trim() !== (filters.q ?? "");

    return (
        <main className="store75-catalog">
            <div className="store75-container">

                <nav className="store75-breadcrumb">
                    <Link href={storefrontHome752(locale, audience)}>
                        {uk ? "Головна" : "Главная"}
                    </Link>

                    <span>/</span>

                    <Link href={catalogUrl75(locale, { audience })}>
                        {uk ? "Каталог" : "Каталог"}
                    </Link>

                    {(category || brand || filters.sale || filters.q) && (
                        <>
                            <span>/</span>
                            <span>{title}</span>
                        </>
                    )}
                </nav>

                <div className="store75-catalog-head">
                    <div>
                        <small>
                            BOARDRIDERS
                            {audience !== "all" && audienceName
                                ? ` · ${audienceName}`
                                : ""}
                        </small>

                        <h1>{title}</h1>

                        {filters.q && (
                            <p>
                                «{filters.q}»
                            </p>
                        )}
                    </div>

                </div>

                <div className="store75-catalog-search">

                    <StoreSearch75
                        locale={locale}
                        value={query}
                        applied={filters.q ?? ""}
                        onChange={setQuery}
                        onSearch={(value) => {
                            apply({
                                q: value || undefined,
                            });
                        }}
                    />

                    <button
                        type="button"
                        className="store75-mobile-filter"
                        aria-expanded={filterOpen}
                        onClick={() =>
                            setFilterOpen((old) => !old)
                        }
                    >
                        {uk ? "Фільтри" : "Фильтры"}
                        {" "}
                        {filterOpen ? "−" : "+"}
                    </button>

                </div>

                <div className="store75-catalog-layout">

                    <div className={
                        `store75-sidebar ${filterOpen ? "is-open" : ""}`
                    }>
                        <CatalogFilters
                            key={filterReset}
                            locale={locale}
                            brands={brands}
                            directory={directory}
                            filters={filters}
                            onChange={apply}
                            onReset={reset}
                        />
                    </div>

                    <section
                        className="store75-catalog-content"
                        aria-label={uk ? "Товари" : "Товары"}
                        aria-busy={loading || waiting}
                    >
                        <div className="store753-catalog-toolbar">
    <span
        className="store753-results-count"
        role="status"
        aria-live="polite"
    >
        {loading || waiting
            ? (uk
                ? "Оновлюємо..."
                : "Обновляем...")
            : (
                `${uk
                    ? "На сторінці"
                    : "На странице"}: ${page?.data.length ?? 0}`
            )}
    </span>

                            <CatalogSort753
                                locale={locale}
                                value={filters.sort ?? "newest"}
                                onChange={(sort) => {
                                    apply({ sort });
                                }}
                            />
                        </div>

                        {error && (
                            <div className="store75-empty">
                                <p className="store75-error">
                                    {error}
                                </p>

                                <button
                                    type="button"
                                    className="store75-black-button"
                                    onClick={() =>
                                        setRevision((old) => old + 1)
                                    }
                                >
                                    {uk ? "Повторити" : "Повторить"}
                                </button>
                            </div>
                        )}

                        {(loading || waiting) && (
                            <div className="store75-product-grid">
                                {Array.from(
                                    { length: 6 },
                                    (_, index) => (
                                        <div
                                            key={index}
                                            className="store75-skeleton"
                                        >
                                            <div/>
                                            <span/>
                                            <span/>
                                        </div>
                                    )
                                )}
                            </div>
                        )}

                        {!loading
                            && !waiting
                            && !error
                            && page?.data.length === 0
                            && (
                                <div className="store75-empty">
                                    <h2>
                                        {uk
                                            ? "Товарів не знайдено"
                                            : "Товары не найдены"}
                                    </h2>

                                    <p>
                                        {uk
                                            ? "Змініть пошуковий запит або фільтри."
                                            : "Измените поисковый запрос или фильтры."}
                                    </p>

                                    <button
                                        type="button"
                                        className="store75-black-button"
                                        onClick={reset}
                                    >
                                        {uk
                                            ? "Скинути фільтри"
                                            : "Сбросить фильтры"}
                                    </button>
                                </div>
                            )}

                        {!loading && !waiting && !error && (
                            <div className="store75-product-grid">
                                {page?.data.map((product) => (
                                    <ProductCard
                                        key={product.id}
                                        product={product}
                                        locale={locale}
                                    />
                                ))}
                            </div>
                        )}

                        {!loading
                            && !waiting
                            && !error
                            && page
                            && (
                                page.meta.previous_cursor
                                || page.meta.next_cursor
                            )
                            && (
                                <nav className="store75-pagination">

                                    {page.meta.previous_cursor ? (
                                        <Link
                                            href={browseUrl({
                                                ...filters,
                                                cursor: page.meta.previous_cursor,
                                            })}
                                            className="store75-outline-button"
                                        >
                                            ← {uk ? "Назад" : "Назад"}
                                        </Link>
                                    ) : <span/>}

                                    {page.meta.next_cursor && (
                                        <Link
                                            href={browseUrl({
                                                ...filters,
                                                cursor: page.meta.next_cursor,
                                            })}
                                            className="store75-black-button"
                                        >
                                            {uk ? "Далі" : "Далее"} →
                                        </Link>
                                    )}

                                </nav>
                            )}

                    </section>

                </div>

            </div>
        </main>
    );
}