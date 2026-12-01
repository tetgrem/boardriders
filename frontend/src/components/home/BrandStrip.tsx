import Image from "next/image";
import Link from "next/link";

import {
    getCatalogBrands,
    type CatalogBrand,
    type Locale,
} from "@/lib/catalog";

import {
    catalogUrl75,
} from "@/lib/catalog75";

import {
    storefrontBrands752,
} from "@/lib/storefront752";

export const figmaBrands = [
    { slug: "roxy", name: "Roxy" },
    { slug: "element", name: "Element" },
    { slug: "dc-shoes", name: "DC Shoes" },
    { slug: "quiksilver", name: "Quiksilver" },
    { slug: "billabong", name: "Billabong" },
    { slug: "boardriders", name: "Boardriders" },
    { slug: "lib-tech", name: "Lib Tech" },
    { slug: "rvca", name: "RVCA" },
    { slug: "gnu", name: "GNU" },
    { slug: "skullcandy", name: "Skullcandy" },
] as const;

export default async function BrandStrip({
                                             locale,
                                             audience = "all",
                                         }: {
    locale: Locale;
    audience?: string;
}) {
    let brands: CatalogBrand[] = [];

    try {
        brands = await getCatalogBrands(audience);
    } catch {
        // Do not show nonexistent brands when the API is unavailable.
    }

    const uk = locale === "uk";

    const logoSlugs = new Set<string>(
        figmaBrands.map((brand) => brand.slug)
    );

    const featured = [...brands]
        .sort((a, b) => {
            const aIndex = figmaBrands.findIndex(
                (item) => item.slug === a.slug
            );

            const bIndex = figmaBrands.findIndex(
                (item) => item.slug === b.slug
            );

            return (
                (aIndex < 0 ? 1000 : aIndex)
                - (bIndex < 0 ? 1000 : bIndex)
            );
        })
    if (featured.length === 0) {
        return null;
    }

    return (
        <nav
            aria-label={uk ? "Бренди" : "Бренды"}
            className="mx-auto mt-12 max-w-[1360px] px-4 xl:px-0"
        >
            {featured.length > 0 && (
                <div className="overflow-x-auto pb-2">
                    <div className="store75-brand-strip">

                        {featured.map((brand) => (
                            <Link
                                key={brand.id}
                                href={
                                    audience === "all"
                                        ? `/${locale}/brands/${encodeURIComponent(brand.slug)}`
                                        : catalogUrl75(locale, {
                                            audience,
                                            brand: brand.slug,
                                        })
                                }
                                title={brand.name}
                                className="flex h-[84px] min-w-0 items-center justify-center rounded-sm px-3 transition-opacity hover:opacity-60"
                            >
                                {logoSlugs.has(brand.slug) ? (
                                    <Image
                                        src={`/figma/brands/${brand.slug}.png`}
                                        alt={brand.name}
                                        width={120}
                                        height={74}
                                        sizes="120px"
                                        className="h-[74px] w-[120px] object-contain"
                                    />
                                ) : (
                                    <strong className="text-center text-lg">
                                        {brand.name}
                                    </strong>
                                )}
                            </Link>
                        ))}

                    </div>
                </div>
            )}

            <div className="mt-5 flex justify-end">
                <Link
                    href={storefrontBrands752(locale, audience)}
                    className="text-sm font-semibold underline underline-offset-4"
                >
                    {uk ? "Усі бренди" : "Все бренды"}
                    {" ↗"}
                </Link>
            </div>
        </nav>
    );
}