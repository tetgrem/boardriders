import type { Metadata } from "next";
import { Suspense } from "react";
import { notFound } from "next/navigation";

import CatalogBrowse75
    from "@/components/catalog/CatalogBrowse75";

import {
    getCatalogBrands,
    getCatalogDirectory75,
    getCatalogPage,
    type Locale,
} from "@/lib/catalog";

import {
    catalogParams75,
    readCatalog75,
} from "@/lib/catalog75";

import {
    requireAudience752,
} from "@/lib/storefrontServer752";

type QueryParams = Record<
    string,
    string | string[] | undefined
>;

export type StorefrontCatalogProps752 = {
    params: Promise<{
        locale: string;
        audience?: string;
        category?: string;
    }>;

    searchParams: Promise<QueryParams>;
};

function querySource(
    query: QueryParams,
): URLSearchParams {
    const result = new URLSearchParams();

    for (
        const [key, value]
        of Object.entries(query)
        ) {
        if (typeof value === "string") {
            result.set(key, value);
        }
    }

    return result;
}

async function context752(
    params: StorefrontCatalogProps752["params"],
) {
    const values = await params;

    if (
        values.locale !== "uk"
        && values.locale !== "ru"
    ) {
        notFound();
    }

    const locale: Locale = values.locale;

    const audience = await requireAudience752(
        locale,
        values.audience ?? "all",
    );

    return {
        locale,
        audience,
        categorySlug: values.category,
    };
}

export async function catalogMetadata752({
                                             params,
                                             searchParams,
                                         }: StorefrontCatalogProps752): Promise<Metadata> {
    const {
        locale,
        audience,
        categorySlug,
    } = await context752(params);

    const filters = readCatalog75(
        querySource(await searchParams)
    );

    const uk = locale === "uk";

    let title = filters.sale
        ? (uk ? "Розпродаж" : "Распродажа")
        : (uk ? "Каталог товарів" : "Каталог товаров");

    if (categorySlug) {
        const directory =
            await getCatalogDirectory75(
                locale,
                audience.slug,
            );

        const category = directory.categories.find(
            (item) => item.slug === categorySlug
        );

        if (!category) {
            notFound();
        }

        title = filters.sale
            ? `${title} — ${category.name}`
            : category.name;
    }

    if (audience.slug !== "all") {
        title += ` — ${audience.name}`;
    }

    return {
        title: `${title} — BOARDRIDERS`,

        description: uk
            ? `${title}. Спортивний одяг, взуття та спорядження BOARDRIDERS.`
            : `${title}. Спортивная одежда, обувь и снаряжение BOARDRIDERS.`,

        robots: {
            index: !filters.q,
            follow: true,
        },
    };
}

export default function StorefrontCatalog752(
    props: StorefrontCatalogProps752,
) {
    return (
        <Suspense fallback={<CatalogLoading752 />}>
            <CatalogContent752 {...props} />
        </Suspense>
    );
}

async function CatalogContent752({
                                     params,
                                     searchParams,
                                 }: StorefrontCatalogProps752) {
    const {
        locale,
        audience,
        categorySlug,
    } = await context752(params);

    const filters = {
        ...readCatalog75(
            querySource(await searchParams)
        ),

        // URL розділу є джерелом істини.
        audience: audience.slug,
    };

    const [brands, directory] =
        await Promise.all([
            getCatalogBrands(audience.slug),

            getCatalogDirectory75(
                locale,
                audience.slug,
            ),
        ]);

    if (categorySlug) {
        const category = directory.categories.find(
            (item) => item.slug === categorySlug
        );

        if (!category) {
            notFound();
        }

        filters.categoryId = category.id;
    }

    const page = await getCatalogPage(
        locale,
        filters,
    );

    return (
        <CatalogBrowse75
            key={
                locale
                + ":"
                + catalogParams75(filters).toString()
                + ":"
                + (categorySlug ?? "")
            }

            locale={locale}
            brands={brands}
            directory={directory}
            initialFilters={filters}
            initialPage={page}
            audienceName={audience.name}
            categorySlug={categorySlug}
        />
    );
}

function CatalogLoading752() {
    return (
        <main className="store75-container py-10">
            <div className="mb-8 h-10 w-64 animate-pulse bg-neutral-100" />

            <div className="store75-product-grid">
                {Array.from(
                    { length: 6 },
                    (_, index) => (
                        <div
                            key={index}
                            className="store75-skeleton"
                        >
                            <div />
                            <span />
                            <span />
                        </div>
                    )
                )}
            </div>
        </main>
    );
}