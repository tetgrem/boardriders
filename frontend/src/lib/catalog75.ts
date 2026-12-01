import type {
    CatalogCategory75,
    CatalogFilters,
    CatalogSort,
    Locale,
} from "./catalog";

type QuerySource = {
    get: (key: string) => string | null;
};

function positiveInteger(
    value: string | null
): number | undefined {
    if (
        value === null
        || !/^[1-9]\d{0,14}$/.test(value)
    ) {
        return undefined;
    }

    const number = Number(value);

    return Number.isSafeInteger(number)
        ? number
        : undefined;
}

function price(
    value: string | null
): number | undefined {
    if (
        value === null
        || !/^\d{1,12}$/.test(value)
    ) {
        return undefined;
    }

    const number = Number(value);

    if (
        !Number.isSafeInteger(number)
        || number < 0
        || number > 100000000000
    ) {
        return undefined;
    }

    return number;
}

export function readCatalog75(
    query: QuerySource
): CatalogFilters {
    const rawBrand = query.get("brand") ?? "";
    const rawAudience = query.get("audience") ?? "";
    const rawSize = query.get("size_eu") ?? "";
    const rawSort = query.get("sort");

    const sort: CatalogSort =
        rawSort === "price_asc"
        || rawSort === "price_desc"
            ? rawSort
            : "newest";

    const min = price(
        query.get("min_price_minor")
    );

    const max = price(
        query.get("max_price_minor")
    );

    const validRange =
        min === undefined
        || max === undefined
        || min <= max;

    const cursor = query.get("cursor");

    return {
        audience:
            rawAudience.length <= 64
            && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(rawAudience)
                ? rawAudience
                : undefined,
        q: (query.get("q") ?? "")
            .trim()
            .slice(0, 100) || undefined,

        brand:
            /^[a-z0-9][a-z0-9-]{0,119}$/.test(rawBrand)
                ? rawBrand
                : undefined,

        categoryId: positiveInteger(
            query.get("category_id")
        ),

        sizeEu:
            rawSize.length <= 16
            && /^[0-9]+(?:[.,][0-9]+)?$/.test(rawSize)
                ? rawSize
                : undefined,

        minPriceMinor: validRange ? min : undefined,
        maxPriceMinor: validRange ? max : undefined,

        sale: query.get("sale") === "1",

        onlyInStock: query.get("in_stock") === "1",

        sort,

        cursor:
            cursor
            && cursor.length <= 2048
            && /^[A-Za-z0-9_=-]+$/.test(cursor)
                ? cursor
                : undefined,
    };
}

export function catalogParams75(
    filters: CatalogFilters
): URLSearchParams {
    const query = new URLSearchParams();

    if (filters.audience) {
        query.set("audience", filters.audience);
    }
    if (filters.q) query.set("q", filters.q);

    if (filters.brand) {
        query.set("brand", filters.brand);
    }

    if (filters.categoryId !== undefined) {
        query.set(
            "category_id",
            String(filters.categoryId)
        );
    }

    if (filters.sizeEu) {
        query.set("size_eu", filters.sizeEu);
    }

    if (filters.minPriceMinor !== undefined) {
        query.set(
            "min_price_minor",
            String(filters.minPriceMinor)
        );
    }

    if (filters.maxPriceMinor !== undefined) {
        query.set(
            "max_price_minor",
            String(filters.maxPriceMinor)
        );
    }

    if (filters.sale) {
        query.set("sale", "1");
    }

    if (filters.onlyInStock) {
        query.set("in_stock", "1");
    }

    if (
        filters.sort
        && filters.sort !== "newest"
    ) {
        query.set("sort", filters.sort);
    }

    if (filters.cursor) {
        query.set("cursor", filters.cursor);
    }

    return query;
}

export function catalogUrl75(
    locale: Locale,
    filters: CatalogFilters = {}
): string {
    const params = catalogParams75(filters);

    // Аудиторія є частиною URL, а не query string.
    params.delete("audience");

    const audience = filters.audience ?? "all";

    const path = audience === "all"
        ? `/${locale}/products`
        : `/${locale}/${encodeURIComponent(audience)}/products`;

    const query = params.toString();

    return `${path}${query ? `?${query}` : ""}`;
}

export function orderedCategories75(
    categories: CatalogCategory75[]
): CatalogCategory75[] {
    const children = new Map<
        number | null,
        CatalogCategory75[]
    >();

    for (const category of categories) {
        const list =
            children.get(category.parent_id) ?? [];

        list.push(category);

        children.set(
            category.parent_id,
            list
        );
    }

    const result: CatalogCategory75[] = [];
    const visited = new Set<number>();

    function walk(
        parentId: number | null,
        depth: number
    ) {
        if (depth > 32) return;

        const list = children.get(parentId) ?? [];

        list.sort(
            (a, b) =>
                a.sort_order - b.sort_order
                || a.id - b.id
        );

        for (const category of list) {
            if (visited.has(category.id)) continue;

            visited.add(category.id);

            result.push({
                ...category,
                depth,
            });

            walk(category.id, depth + 1);
        }
    }

    walk(null, 0);

    return result;
}

export function parseUah75(
    value: string
): number | undefined {
    const normalized = value
        .trim()
        .replace(",", ".");

    if (normalized === "") {
        return undefined;
    }

    if (!/^\d+(?:\.\d{1,2})?$/.test(normalized)) {
        throw new Error("Invalid price");
    }

    const [whole, fraction = ""] =
        normalized.split(".");

    const result =
        Number(whole) * 100
        + Number(fraction.padEnd(2, "0"));

    if (
        !Number.isSafeInteger(result)
        || result > 100000000000
    ) {
        throw new Error("Invalid price");
    }

    return result;
}

export function priceInput75(
    amount?: number
): string {
    return amount === undefined
        ? ""
        : String(amount / 100);
}