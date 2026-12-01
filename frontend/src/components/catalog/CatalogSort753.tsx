"use client";

import type {
    CatalogSort,
    Locale,
} from "@/lib/catalog";

type Props = {
    locale: Locale;
    value: CatalogSort;
    onChange: (value: CatalogSort) => void;
};

export default function CatalogSort753({
                                           locale,
                                           value,
                                           onChange,
                                       }: Props) {
    const uk = locale === "uk";

    return (
        <label className="store753-sort">
            <span>
                {uk
                    ? "Сортування:"
                    : "Сортировка:"}
            </span>

            <select
                value={value}
                aria-label={
                    uk
                        ? "Сортування товарів"
                        : "Сортировка товаров"
                }
                onChange={(event) => {
                    onChange(
                        event.target.value as CatalogSort
                    );
                }}
            >
                <option value="newest">
                    {uk
                        ? "Новинки"
                        : "Новинки"}
                </option>

                <option value="price_asc">
                    {uk
                        ? "Спочатку дешевші"
                        : "Сначала дешёвые"}
                </option>

                <option value="price_desc">
                    {uk
                        ? "Спочатку дорожчі"
                        : "Сначала дорогие"}
                </option>
            </select>
        </label>
    );
}