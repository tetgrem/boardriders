import { NextResponse } from "next/server";

import {
    getCatalogPage,
    type Locale,
} from "@/lib/catalog";

import {
    readCatalog75,
} from "@/lib/catalog75";

const allowed = new Set([
    "locale",
    "audience",
    "q",
    "brand",
    "category_id",
    "size_eu",
    "min_price_minor",
    "max_price_minor",
    "sale",
    "in_stock",
    "sort",
    "cursor",
    "per_page",
]);

export async function GET(request: Request) {
    const params = new URL(
        request.url
    ).searchParams;

    const seen = new Set<string>();

    for (const [key, value] of params) {
        if (
            !allowed.has(key)
            || seen.has(key)
            || value.length > (
                key === "cursor" ? 2048 : 120
            )
        ) {
            return NextResponse.json(
                { message: "Invalid catalog filters" },
                {
                    status: 422,
                    headers: {
                        "Cache-Control": "no-store",
                    },
                }
            );
        }

        seen.add(key);
    }

    const locale = params.get("locale") ?? "uk";

    if (locale !== "uk" && locale !== "ru") {
        return NextResponse.json(
            { message: "Invalid locale" },
            { status: 422 }
        );
    }
    
    const audience = params.get("audience");

    if (
        audience !== null
        && (
            audience.length > 64
            || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(audience)
        )
    ) {
        return NextResponse.json(
            { message: "Invalid audience" },
            {
                status: 422,
                headers: {
                    "Cache-Control": "no-store",
                },
            },
        );
    }

    const perPage = params.get("per_page") ?? "24";

    if (!["6", "24"].includes(perPage)) {
        return NextResponse.json(
            { message: "Invalid page size" },
            { status: 422 }
        );
    }

    try {
        const result = await getCatalogPage(
            locale as Locale,
            {
                ...readCatalog75(params),
                perPage: Number(perPage),
            }
        );

        return NextResponse.json(result, {
            headers: {
                "Cache-Control": "no-store",
            },
        });

    } catch {
        return NextResponse.json(
            {
                message: "Catalog temporarily unavailable",
            },
            {
                status: 502,
                headers: {
                    "Cache-Control": "no-store",
                },
            }
        );
    }
}