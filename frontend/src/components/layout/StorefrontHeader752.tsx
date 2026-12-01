import SiteHeader from "./SiteHeader";

import {
    getCatalogDirectory75,
    type Locale,
} from "@/lib/catalog";

import {
    getStorefrontAudiences752,
} from "@/lib/storefrontServer752";

type Props = {
    params: Promise<{
        locale: string;
        audience?: string;
    }>;
};

export default async function StorefrontHeader752({
                                                      params,
                                                  }: Props) {
    const values = await params;

    const locale: Locale =
        values.locale === "ru" ? "ru" : "uk";

    const audience = values.audience ?? "all";

    const [audiences, directory] =
        await Promise.allSettled([
            getStorefrontAudiences752(locale),
            getCatalogDirectory75(locale, audience),
        ]);

    return (
        <SiteHeader
            rememberAudience={values.audience !== undefined}
            locale={locale}
            audience={audience}
            audiences={
                audiences.status === "fulfilled"
                    ? audiences.value
                    : []
            }
            categories={
                directory.status === "fulfilled"
                    ? directory.value.categories
                    : []
            }
        />
    );
}