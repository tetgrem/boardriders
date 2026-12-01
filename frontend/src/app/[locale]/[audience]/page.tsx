import type { Metadata } from "next";

import { notFound } from "next/navigation";

import StorefrontHome752
    from "@/components/home/StorefrontHome752";

import {
    requireAudience752,
} from "@/lib/storefrontServer752";

type Props = {
    params: Promise<{
        locale: string;
        audience: string;
    }>;
};

export async function generateMetadata({
                                           params,
                                       }: Props): Promise<Metadata> {
    const {
        locale,
        audience,
    } = await params;

    if (locale !== "uk" && locale !== "ru") {
        notFound();
    }

    const section = await requireAudience752(
        locale,
        audience,
    );

    return {
        title:
            `${section.name} — BOARDRIDERS`,

        description:
            locale === "uk"
                ? `${section.name}. Новинки, бренди, спортивний одяг, взуття та спорядження BOARDRIDERS.`
                : `${section.name}. Новинки, бренды, спортивная одежда, обувь и снаряжение BOARDRIDERS.`,
    };
}

export default function AudienceHome752({
                                            params,
                                        }: Props) {
    return (
        <StorefrontHome752 params={params} />
    );
}