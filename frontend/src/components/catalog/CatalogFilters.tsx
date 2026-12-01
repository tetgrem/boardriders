"use client";

import {
    useEffect,
    useRef,
    useState,
} from "react";

import type {
    CatalogBrand,
    CatalogDirectory75,
    CatalogFilters as Filters,
    CatalogSort,
    Locale,
} from "@/lib/catalog";

import {
    orderedCategories75,
    parseUah75,
    priceInput75,
} from "@/lib/catalog75";

type Props = {
    locale: Locale;
    brands: CatalogBrand[];
    directory: CatalogDirectory75;
    filters: Filters;
    onChange: (patch: Partial<Filters>) => void;
    onReset: () => void;
};

export default function CatalogFilters({
                                           locale,
                                           brands,
                                           directory,
                                           filters,
                                           onChange,
                                           onReset,
                                       }: Props) {
    const uk = locale === "uk";

    const [min, setMin] = useState(
        priceInput75(filters.minPriceMinor)
    );

    const [max, setMax] = useState(
        priceInput75(filters.maxPriceMinor)
    );

    const [priceError, setPriceError] =
        useState<string | null>(null);

    const changeRef = useRef(onChange);

    useEffect(() => {
        changeRef.current = onChange;
    }, [onChange]);

    useEffect(() => {
        let minMinor: number | undefined;
        let maxMinor: number | undefined;

        try {
            minMinor = parseUah75(min);
            maxMinor = parseUah75(max);

            if (
                minMinor !== undefined
                && maxMinor !== undefined
                && minMinor > maxMinor
            ) {
                setPriceError(
                    uk
                        ? "Мінімальна ціна перевищує максимальну."
                        : "Минимальная цена превышает максимальную."
                );

                return;
            }

            setPriceError(null);

        } catch {
            setPriceError(
                uk
                    ? "Введіть коректну ціну."
                    : "Введите корректную цену."
            );

            return;
        }

        if (
            minMinor === filters.minPriceMinor
            && maxMinor === filters.maxPriceMinor
        ) {
            return;
        }

        const timer = window.setTimeout(() => {
            changeRef.current({
                minPriceMinor: minMinor,
                maxPriceMinor: maxMinor,
            });
        }, 400);

        return () => {
            window.clearTimeout(timer);
        };

    }, [
        min,
        max,
        filters.minPriceMinor,
        filters.maxPriceMinor,
        uk,
    ]);

    const categories = orderedCategories75(
        directory.categories
    );

    return (
        <aside className="store75-filters">

            <div className="store75-filter-head">
                <h2>
                    {uk ? "Фільтри" : "Фильтры"}
                </h2>

                <button
                    type="button"
                    onClick={() => {
                        setMin("");
                        setMax("");
                        setPriceError(null);
                        onReset();
                    }}
                >
                    {uk ? "Скинути" : "Сбросить"}
                </button>
            </div>

            <div className="store75-filter-fields">

                <label>
                    {uk ? "Категорія" : "Категория"}

                    <select
                        value={filters.categoryId ?? ""}
                        onChange={(event) => {
                            onChange({
                                categoryId: event.target.value
                                    ? Number(event.target.value)
                                    : undefined,
                            });
                        }}
                    >
                        <option value="">
                            {uk ? "Усі категорії" : "Все категории"}
                        </option>

                        {categories.map((category) => (
                            <option
                                key={category.id}
                                value={category.id}
                            >
                                {"— ".repeat(category.depth)}
                                {category.name}
                            </option>
                        ))}
                    </select>
                </label>

                <label>
                    {uk ? "Бренд" : "Бренд"}

                    <select
                        value={filters.brand ?? ""}
                        onChange={(event) => {
                            onChange({
                                brand: event.target.value || undefined,
                            });
                        }}
                    >
                        <option value="">
                            {uk ? "Усі бренди" : "Все бренды"}
                        </option>

                        {brands.map((brand) => (
                            <option
                                key={brand.id}
                                value={brand.slug}
                            >
                                {brand.name}
                            </option>
                        ))}
                    </select>
                </label>

                {directory.sizes_eu.length > 0 && (
                    <label>
                        {uk ? "Розмір взуття (EU)" : "Размер обуви (EU)"}

                        <select
                            value={filters.sizeEu ?? ""}
                            onChange={(event) => {
                                onChange({
                                    sizeEu:
                                        event.target.value || undefined,
                                });
                            }}
                        >
                            <option value="">
                                {uk ? "Усі розміри" : "Все размеры"}
                            </option>

                            {directory.sizes_eu.map((size) => (
                                <option
                                    key={size.code}
                                    value={size.code}
                                >
                                    {size.label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}

                <div className="store75-price-filter">
                    <strong>
                        {uk ? "Ціна, грн" : "Цена, грн"}
                    </strong>

                    <div>
                        <label>
                            {uk ? "Від" : "От"}

                            <input
                                value={min}
                                inputMode="decimal"
                                maxLength={15}
                                placeholder="0"
                                onChange={(event) =>
                                    setMin(event.target.value)
                                }
                            />
                        </label>

                        <label>
                            {uk ? "До" : "До"}

                            <input
                                value={max}
                                inputMode="decimal"
                                maxLength={15}
                                placeholder="∞"
                                onChange={(event) =>
                                    setMax(event.target.value)
                                }
                            />
                        </label>
                    </div>

                    {priceError && (
                        <small className="store75-error" role="alert">
                            {priceError}
                        </small>
                    )}
                </div>

                <label>
                    {uk ? "Сортування" : "Сортировка"}

                    <select
                        value={filters.sort ?? "newest"}
                        onChange={(event) => {
                            onChange({
                                sort: event.target.value as CatalogSort,
                            });
                        }}
                    >
                        <option value="newest">
                            {uk
                                ? "Останні додані"
                                : "Последние добавленные"}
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

                <label className="store75-check">
                    <input
                        type="checkbox"
                        checked={filters.onlyInStock ?? false}
                        onChange={(event) => {
                            onChange({
                                onlyInStock: event.target.checked,
                            });
                        }}
                    />

                    {uk
                        ? "Лише в наявності"
                        : "Только в наличии"}
                </label>

                <label className="store75-check">
                    <input
                        type="checkbox"
                        checked={filters.sale ?? false}
                        onChange={(event) => {
                            onChange({
                                sale: event.target.checked,
                            });
                        }}
                    />

                    {uk
                        ? "Лише зі знижкою"
                        : "Только со скидкой"}
                </label>

            </div>
        </aside>
    );
}