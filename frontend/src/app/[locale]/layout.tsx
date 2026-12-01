import { Suspense, type ReactNode } from "react";

import SiteFooter from "@/components/layout/SiteFooter";

type Props = {
    children: ReactNode;
    params: Promise<{
        locale: string;
    }>;
};

async function FooterWithLocale({
                                    params,
                                }: {
    params: Props["params"];
}) {
    const { locale } = await params;

    return (
        <SiteFooter
            locale={locale === "ru" ? "ru" : "uk"}
        />
    );
}

export default function LocaleLayout({
                                         children,
                                         params,
                                     }: Props) {
    return (
        <>
            {children}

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