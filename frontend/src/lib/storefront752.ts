import type { Locale } from "@/lib/catalog";

export const AUDIENCE_COOKIE_752 =
    "boardriders_audience";

export const DEFAULT_AUDIENCE_752 = "all";

export function storefrontHome752(
    locale: Locale,
    audience: string = "all",
): string {
    return `/${locale}/${encodeURIComponent(audience)}`;
}

export function storefrontCategory752(
    locale: Locale,
    audience: string,
    categorySlug: string,
): string {
    return (
        storefrontHome752(locale, audience)
        + "/category/"
        + encodeURIComponent(categorySlug)
    );
}

export function storefrontBrands752(
    locale: Locale,
    audience: string = "all",
): string {
    return audience === "all"
        ? `/${locale}/brands`
        : storefrontHome752(locale, audience) + "/brands";
}