import type { Metadata } from "next";

import { Suspense } from "react";
import { notFound } from "next/navigation";

import CatalogBrowse75
    from "@/components/catalog/CatalogBrowse75";

import {
    getCatalogBrands,
    getCatalogDirectory75,
    getCatalogPage,
} from "@/lib/catalog";

import {
    catalogParams75,
    readCatalog75,
} from "@/lib/catalog75";

type QueryParams = Record<
    string,
    string | string[] | undefined
>;

type Props = {
    params: Promise<{
        locale: string;
    }>;

    searchParams: Promise<QueryParams>;
};

function querySource(
    query: QueryParams
): URLSearchParams {
    const result = new URLSearchParams();

    for (const [key, value] of Object.entries(query)) {
        if (typeof value === "string") {
            result.set(key, value);
        }
    }

    return result;
}

export async function generateMetadata({
                                           params,
                                           searchParams,
                                       }: Props): Promise<Metadata> {
    const { locale } = await params;

    const query = readCatalog75(
        querySource(await searchParams)
    );

    const uk = locale === "uk";

    return {
        title: query.sale
            ? (uk
                ? "Розпродаж — BOARDRIDERS"
                : "Распродажа — BOARDRIDERS")
            : (uk
                ? "Каталог товарів — BOARDRIDERS"
                : "Каталог товаров — BOARDRIDERS"),

        description: uk
            ? "Каталог BOARDRIDERS: спортивний одяг, взуття та спорядження."
            : "Каталог BOARDRIDERS: спортивная одежда, обувь и снаряжение.",

        robots: {
            index: !query.q,
            follow: true,
        },
    };
}

export default function ProductsPage(props: Props) {
    return (
        <Suspense fallback={<CatalogLoading75/>}>
            <CatalogContent75 {...props}/>
        </Suspense>
    );
}

async function CatalogContent75({
                                    params,
                                    searchParams,
                                }: Props) {
    const [{ locale }, query] = await Promise.all([
        params,
        searchParams,
    ]);

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const filters = readCatalog75(
        querySource(query)
    );

    const [
        page,
        brands,
        directory,
    ] = await Promise.all([
        getCatalogPage(locale, filters),
        getCatalogBrands(),
        getCatalogDirectory75(locale),
    ]);

    return (
        <CatalogBrowse75
            key={
                locale + ":"
                + catalogParams75(filters).toString()
            }
            locale={locale}
            brands={brands}
            directory={directory}
            initialFilters={filters}
            initialPage={page}
        />
    );
}

function CatalogLoading75() {
    return (
        <main className="store75-container py-10">
            <div className="mb-8 h-10 w-64 animate-pulse bg-neutral-100"/>

            <div className="store75-product-grid">
                {Array.from({ length: 6 }, (_, index) => (
                    <div
                        key={index}
                        className="store75-skeleton"
                    >
                        <div/>
                        <span/>
                        <span/>
                    </div>
                ))}
            </div>
        </main>
    );
}