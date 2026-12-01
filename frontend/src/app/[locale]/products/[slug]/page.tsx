import type { Metadata } from "next";

import { Suspense } from "react";
import { notFound } from "next/navigation";

import {
    getProduct,
} from "@/lib/catalog";

import ProductDetailView
    from "@/components/catalog/ProductDetailView";

type Props = {
    params: Promise<{
        locale: string;
        slug: string;
    }>;

    searchParams: Promise<
        Record<
            string,
            string | string[] | undefined
        >
    >;
};

export async function generateMetadata({
                                           params,
                                       }: Props): Promise<Metadata> {
    const { locale, slug } = await params;

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const product = await getProduct(
        locale,
        slug
    );

    if (!product) {
        notFound();
    }

    const title =
        product.seo.title
        || product.name;

    const description = (
        product.seo.description
        || product.short_description
        || product.description
        || product.name
    ).slice(0, 300);

    return {
        title: `${title} — BOARDRIDERS`,

        description,

        openGraph: {
            title: `${title} — BOARDRIDERS`,
            description,
            type: "website",
        },

        robots: {
            index: true,
            follow: true,
        },
    };
}

export default function ProductPage(props: Props) {
    return (
        <Suspense fallback={<ProductLoading/>}>
            <ProductContent {...props}/>
        </Suspense>
    );
}

async function ProductContent({
                                  params,
                                  searchParams,
                              }: Props) {
    const [
        { locale, slug },
        query,
    ] = await Promise.all([
        params,
        searchParams,
    ]);

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const product = await getProduct(
        locale,
        slug
    );

    if (!product) {
        notFound();
    }

    const raw = query.variant;

    const requestedVariant =
        typeof raw === "string"
        && /^[1-9]\d{0,14}$/.test(raw)
            ? Number(raw)
            : null;

    const initialVariantId =
        product.variants.some(
            (variant) =>
                variant.id === requestedVariant
        )
            ? requestedVariant
            : product.variants.length === 1
                ? product.variants[0].id
                : null;

    return (
        <ProductDetailView
            key={`${product.id}:${initialVariantId ?? 0}`}
            locale={locale}
            product={product}
            initialVariantId={initialVariantId}
        />
    );
}

function ProductLoading() {
    return (
        <main className="min-h-screen bg-white">
            <div className="mx-auto max-w-[1360px] px-4 py-10">

                <div className="grid gap-10 lg:grid-cols-2">

                    <div className="aspect-[4/5] animate-pulse bg-neutral-100"/>

                    <div className="space-y-6 py-4">
                        <div className="h-4 w-32 animate-pulse bg-neutral-200"/>

                        <div className="h-10 w-3/4 animate-pulse bg-neutral-200"/>

                        <div className="h-8 w-40 animate-pulse bg-neutral-200"/>

                        <div className="mt-10 flex gap-3">
                            {[1, 2, 3, 4, 5].map((size) => (
                                <div
                                    key={size}
                                    className="h-14 w-16 animate-pulse bg-neutral-200"
                                />
                            ))}
                        </div>
                    </div>

                </div>

            </div>
        </main>
    );
}