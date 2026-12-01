import type { Metadata } from "next";

import Link from "next/link";

import { Suspense } from "react";
import { notFound } from "next/navigation";

import {
    getCatalogBrands,
    type Locale,
} from "@/lib/catalog";

import {
    catalogUrl75,
} from "@/lib/catalog75";

import {
    storefrontHome752,
} from "@/lib/storefront752";

import {
    requireAudience752,
} from "@/lib/storefrontServer752";

export type BrandsProps752 = {
    params: Promise<{
        locale: string;
        audience?: string;
    }>;
};

async function context752(
    params: BrandsProps752["params"],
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

    return { locale, audience };
}

export async function brandsMetadata752({
                                            params,
                                        }: BrandsProps752): Promise<Metadata> {
    const {
        locale,
        audience,
    } = await context752(params);

    const title =
        locale === "uk" ? "Бренди" : "Бренды";

    return {
        title:
            title
            + (
                audience.slug === "all"
                    ? ""
                    : ` — ${audience.name}`
            )
            + " — BOARDRIDERS",
    };
}

export default function StorefrontBrands752(
    props: BrandsProps752,
) {
    return (
        <Suspense fallback={
            <main className="store75-container py-12">
                <div className="h-10 w-48 animate-pulse bg-neutral-100" />
            </main>
        }>
            <BrandsContent752 {...props} />
        </Suspense>
    );
}

async function BrandsContent752({
                                    params,
                                }: BrandsProps752) {
    const {
        locale,
        audience,
    } = await context752(params);

    const uk = locale === "uk";

    const brands = await getCatalogBrands(
        audience.slug,
    );

    return (
        <main className="store75-container store75-brands-page">
            <nav className="store75-breadcrumb">
                <Link href={storefrontHome752(
                    locale,
                    audience.slug,
                )}>
                    {uk ? "Головна" : "Главная"}
                </Link>

                <span>/</span>

                <span>
                    {uk ? "Бренди" : "Бренды"}
                </span>
            </nav>

            <div className="store75-catalog-head">
                <div>
                    <small>
                        BOARDRIDERS
                        {audience.slug !== "all"
                            ? ` · ${audience.name}`
                            : ""}
                    </small>

                    <h1>
                        {uk
                            ? "Усі бренди"
                            : "Все бренды"}
                    </h1>
                </div>

                <span>
                    {uk ? "Брендів" : "Брендов"}:
                    {" "}{brands.length}
                </span>
            </div>

            {brands.length === 0 ? (
                <div className="store75-empty">
                    {uk
                        ? "Брендів поки немає."
                        : "Брендов пока нет."}
                </div>
            ) : (
                <div className="store75-brand-directory">
                    {brands.map((brand) => (
                        <Link
                            key={brand.id}

                            href={
                                audience.slug === "all"
                                    ? `/${locale}/brands/${encodeURIComponent(brand.slug)}`
                                    : catalogUrl75(locale, {
                                        audience: audience.slug,
                                        brand: brand.slug,
                                    })
                            }
                        >
                            <strong>
                                {brand.name}
                            </strong>

                            <span aria-hidden="true">
                                ↗
                            </span>
                        </Link>
                    ))}
                </div>
            )}
        </main>
    );
}