import { Suspense } from "react";
import { cookies } from "next/headers";

import {
    notFound,
    redirect,
} from "next/navigation";

import StorefrontHome752
    from "@/components/home/StorefrontHome752";

import {
    AUDIENCE_COOKIE_752,
    storefrontHome752,
} from "@/lib/storefront752";

import {
    getStorefrontAudiences752,
} from "@/lib/storefrontServer752";

type Props = {
    params: Promise<{
        locale: string;
    }>;
};

export default function HomePage(
    props: Props,
) {
    return (
        <Suspense fallback={
            <main className="mx-auto min-h-[500px] max-w-[1360px] px-4 py-8">
                <div className="h-[400px] animate-pulse rounded-lg bg-neutral-100" />
            </main>
        }>
            <RememberedHome752 {...props} />
        </Suspense>
    );
}

async function RememberedHome752({
                                     params,
                                 }: Props) {
    const { locale } = await params;

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const cookieStore = await cookies();

    const saved = cookieStore
        .get(AUDIENCE_COOKIE_752)
        ?.value;

    if (saved && saved !== "all") {
        const audiences =
            await getStorefrontAudiences752(locale)
                .catch(() => []);

        const available = audiences.some(
            (item) => item.slug === saved
        );

        if (available) {
            redirect(
                storefrontHome752(locale, saved)
            );
        }
    }

    return (
        <StorefrontHome752 params={params} />
    );
}