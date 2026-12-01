import type { Metadata } from "next";

import Link from "next/link";

import { Suspense } from "react";
import { notFound } from "next/navigation";

import {
    getCatalogBrands,
} from "@/lib/catalog";

type Props = {
    params: Promise<{
        locale: string;
    }>;
};

export async function generateMetadata({
                                           params,
                                       }: Props): Promise<Metadata> {
    const { locale } = await params;

    return {
        title: locale === "uk"
            ? "Бренди — BOARDRIDERS"
            : "Бренды — BOARDRIDERS",
    };
}

export default function BrandsPage(props: Props) {
    return (
        <Suspense fallback={
            <main className="store75-container py-12">
                <div className="h-10 w-48 animate-pulse bg-neutral-100"/>
            </main>
        }>
            <BrandsContent {...props}/>
        </Suspense>
    );
}

async function BrandsContent({
                                 params,
                             }: Props) {
    const { locale } = await params;

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const uk = locale === "uk";

    const brands = await getCatalogBrands();

    return (
        <main className="store75-container store75-brands-page">

            <nav className="store75-breadcrumb">
                <Link href={`/${locale}`}>
                    {uk ? "Головна" : "Главная"}
                </Link>

                <span>/</span>

                <span>
                    {uk ? "Бренди" : "Бренды"}
                </span>
            </nav>

            <div className="store75-catalog-head">
                <div>
                    <small>BOARDRIDERS</small>

                    <h1>
                        {uk ? "Усі бренди" : "Все бренды"}
                    </h1>
                </div>

                <span>
                    {uk ? "Брендів" : "Брендов"}: {brands.length}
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
                                `/${locale}/brands/`
                                + encodeURIComponent(brand.slug)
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