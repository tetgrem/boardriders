import "server-only";

import { cache } from "react";
import { notFound } from "next/navigation";

import {
    getCatalogAudiences752,
    type CatalogAudience752,
    type Locale,
} from "@/lib/catalog";

export const getStorefrontAudiences752 = cache(
    async (locale: Locale) => {
        return getCatalogAudiences752(locale);
    }
);

export const requireAudience752 = cache(
    async (
        locale: Locale,
        slug: string,
    ): Promise<CatalogAudience752> => {
        if (slug === "all") {
            return {
                id: 0,
                slug: "all",
                name: locale === "uk"
                    ? "Для всіх"
                    : "Для всех",
                sort_order: -1,
            };
        }

        const audiences =
            await getStorefrontAudiences752(locale);

        const audience = audiences.find(
            (item) => item.slug === slug
        );

        if (!audience) {
            notFound();
        }

        return audience;
    }
);