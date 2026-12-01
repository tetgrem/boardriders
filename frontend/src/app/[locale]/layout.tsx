import { Suspense, type ReactNode } from "react";
import SiteHeader from "@/components/layout/SiteHeader";
import SiteFooter from "@/components/layout/SiteFooter";
import {
    getCatalogDirectory75,
    type CatalogCategory75,
    type Locale,
} from "@/lib/catalog";

type Props = {
    children: ReactNode;
    params: Promise<{ locale: string }>;
};

async function HeaderWithLocale({
                                    params,
                                }: {
    params: Props["params"];
}) {
    const { locale } = await params;

    const language: Locale =
        locale === "ru" ? "ru" : "uk";

    let categories: CatalogCategory75[] = [];

    try {
        const directory =
            await getCatalogDirectory75(language);

        categories = directory.categories;

    } catch {
        // Keep navigation available if the catalog API is down.
    }

    return (
        <SiteHeader
            locale={language}
            categories={categories}
        />
    );
}

async function FooterWithLocale({
                                    params,
                                }: {
    params: Props["params"];
}) {
    const { locale } = await params;

    return <SiteFooter locale={locale === "ru" ? "ru" : "uk"} />;
}

export default function LocaleLayout({
                                         children,
                                         params,
                                     }: Props) {
    return (
        <>
            {/* ШАПКА САЙТА */}
            <Suspense
                fallback={
                    <div
                        aria-hidden="true"
                        className="h-[115px] bg-white xl:h-[204px]"
                    />
                }
            >
                <HeaderWithLocale params={params} />
            </Suspense>

            {/* СОДЕРЖИМОЕ СТРАНИЦЫ */}
            {children}

            {/* ФУТЕР САЙТА */}
            <Suspense
                fallback={
                    <div
                        aria-hidden="true"
                        className="h-16 bg-[#F9F9F9]"
                    />
                }
            >
                <FooterWithLocale params={params} />
            </Suspense>
        </>
    );
}