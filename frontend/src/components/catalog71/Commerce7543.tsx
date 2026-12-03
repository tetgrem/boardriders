
"use client";

import { useEffect, useState } from "react";

import type {
    Attribute,
    Product,
} from "./ProductEditor71";

export type EditorContext7543 = {
    can_price: boolean;
    can_supplier_price: boolean;
    can_stock: boolean;
    can_view_price: boolean;
    can_view_stock: boolean;

    prices: Array<{
        variant_id: number;
        price_minor: number;
        compare_at_minor: number | null;
        revision: number;
    }>;

    supplier_prices: Array<{
        variant_id: number;
        supplier_id: number;
        cost_minor: number;
        tax_mode: "net" | "gross";
        min_order_quantity: number;
        revision: number;
    }>;

    suppliers: Array<{
        id: number;
        name: string;
    }>;

    warehouses: Array<{
        id: number;
        name: string;
    }>;

    stocks: Array<{
        variant_id: number;
        on_hand: number;
        reserved: number;
    }>;
};

export type EditorResponse7543 = {
    product: Product | null;
    context: EditorContext7543;
    replayed?: boolean;
};

export type CommerceRow7543 = {
    prefix: string;
    variantId?: number;
    newIndex?: number;
};

function displayAmount(value?: number | null): string {
    return value == null
        ? ""
        : (value / 100).toFixed(2);
}

function parseAmount(value: string): number | null {
    const raw = value.trim().replace(",", ".");

    if (!raw) return null;

    if (!/^\d{1,10}(?:\.\d{1,2})?$/.test(raw)) {
        throw new Error(
            "Введите корректную сумму в гривнах, до двух знаков после запятой."
        );
    }

    const [whole, fraction = ""] = raw.split(".");

    const result =
        Number(whole) * 100
        + Number(fraction.padEnd(2, "0"));

    if (
        !Number.isSafeInteger(result)
        || result > 100000000000
    ) {
        throw new Error("Сумма превышает допустимый предел.");
    }

    return result;
}

function value(form: FormData, key: string): string {
    return String(form.get(key) ?? "").trim();
}

function positiveInteger(
    raw: string,
    label: string,
    min = 1
): number {
    const result = Number(raw);

    if (
        raw === ""
        || !Number.isSafeInteger(result)
        || result < min
        || result > 1000000
    ) {
        throw new Error(`Некорректное значение: ${label}`);
    }

    return result;
}

export function operationKey7543(): string {
    const bytes = crypto.getRandomValues(
        new Uint8Array(16)
    );

    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;

    const hex = Array.from(
        bytes,
        byte => byte.toString(16).padStart(2, "0")
    ).join("");

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join("-");
}

/*
 * Собираем только изменённые цены,
 * новые поступления и закупочные данные.
 */

export function collectCommerce7543(
    form: FormData,
    rows: CommerceRow7543[],
    context: EditorContext7543
) {
    const commerce: Array<Record<string, unknown>> = [];

    for (const row of rows) {
        const prefix = row.prefix;

        const line: Record<string, unknown> =
            row.variantId !== undefined
                ? { variant_id: row.variantId }
                : { new_index: row.newIndex };

        let changed = false;

        if (context.can_price) {
            const previous = context.prices.find(
                p => p.variant_id === row.variantId
            );

            const price = parseAmount(
                value(form, `${prefix}_price`)
            );

            const compare = parseAmount(
                value(form, `${prefix}_compare`)
            );

            if (compare !== null && (
                price === null || compare <= price
            )) {
                throw new Error(
                    "Старая цена должна быть выше текущей."
                );
            }

            if (price === null && previous) {
                throw new Error(
                    "Нельзя удалять существующую цену пустым полем."
                );
            }

            if (
                price !== null
                && (
                    !previous
                    || previous.price_minor !== price
                    || previous.compare_at_minor !== compare
                )
            ) {
                line.price = {
                    price_minor: price,
                    compare_at_minor: compare,
                    expected_revision:
                        previous?.revision ?? 0,
                };

                changed = true;
            }
        }

        if (context.can_supplier_price) {
            const supplierId = Number(
                value(form, `${prefix}_supplier`)
            );

            if (supplierId > 0) {
                const previous = context.supplier_prices.find(
                    p =>
                        p.variant_id === row.variantId
                        && p.supplier_id === supplierId
                );

                const cost = parseAmount(
                    value(form, `${prefix}_cost`)
                );

                if (cost === null && previous) {
                    throw new Error(
                        "Закупочную цену нельзя удалить пустым полем."
                    );
                }

                if (cost !== null) {
                    if (cost <= 0) {
                        throw new Error(
                            "Закупочная цена должна быть больше нуля."
                        );
                    }

                    const tax = value(
                        form,
                        `${prefix}_tax`
                    );

                    const minOrder = positiveInteger(
                        value(form, `${prefix}_min_order`),
                        "минимальная партия"
                    );

                    if (
                        !previous
                        || previous.cost_minor !== cost
                        || previous.tax_mode !== tax
                        || previous.min_order_quantity !== minOrder
                    ) {
                        line.supplier = {
                            supplier_id: supplierId,
                            cost_minor: cost,
                            tax_mode: tax,
                            min_order_quantity: minOrder,
                            expected_revision:
                                previous?.revision ?? 0,
                        };

                        changed = true;
                    }
                }
            }
        }

        if (context.can_stock) {
            const raw = value(
                form,
                `${prefix}_quantity`
            );

            const quantity = raw === ""
                ? 0
                : positiveInteger(
                    raw,
                    "количество поступления",
                    0
                );

            if (quantity > 0) {
                line.quantity = quantity;
                changed = true;
            }
        }

        if (changed) commerce.push(line);
    }

    const rawWarehouse = value(form, "commerce_warehouse");

    const warehouseId = rawWarehouse
        ? Number(rawWarehouse)
        : null;

    if (
        commerce.some(line => Number(line.quantity ?? 0) > 0)
        && warehouseId === null
    ) {
        throw new Error(
            "Выберите склад для поступления товара."
        );
    }

    return {
        commerce,
        warehouse_id: warehouseId,
    };
}

/*
 * Поля коммерческих данных конкретного SKU.
 */

export function CommerceFields7543({
                                       prefix,
                                       variantId,
                                       context,
                                   }: {
    prefix: string;
    variantId?: number;
    context: EditorContext7543;
}) {
    const previous = context.prices.find(
        p => p.variant_id === variantId
    );

    const stock = context.stocks.find(
        s => s.variant_id === variantId
    );

    const initialSupplier =
        context.supplier_prices.find(p =>
                p.variant_id === variantId
                && context.suppliers.some(
                    s => s.id === p.supplier_id
                )
        )?.supplier_id;

    const [supplier, setSupplier] = useState(
        initialSupplier === undefined
            ? ""
            : String(initialSupplier)
    );

    const previousCost = context.supplier_prices.find(
        p =>
            p.variant_id === variantId
            && p.supplier_id === Number(supplier)
    );

    return (
        <div className="catalog7543-commerce">

            <div className="catalog7543-commerce-heading">
                Цены и наличие
            </div>

            {context.can_price ? (
                <div className="catalog7543-price-grid">
                    <label>
                        Розничная цена, ₴
                        <input
                            name={`${prefix}_price`}
                            inputMode="decimal"
                            placeholder="0.00"
                            defaultValue={displayAmount(
                                previous?.price_minor
                            )}
                        />
                    </label>

                    <label>
                        Старая цена, ₴
                        <input
                            name={`${prefix}_compare`}
                            inputMode="decimal"
                            placeholder="Без скидки"
                            defaultValue={displayAmount(
                                previous?.compare_at_minor
                            )}
                        />
                    </label>
                </div>
            ) : (
                <p className="crm65-muted">
                    {context.can_view_price
                        ? previous
                            ? `Розничная цена: ${displayAmount(previous.price_minor)} ₴`
                            : "Цена не установлена"
                        : "Нет доступа к ценам"}
                    {" · "}Изменение цены недоступно.
                </p>
            )}

            {context.can_supplier_price && (
                <>
                    <label>
                        Поставщик

                        <select
                            name={`${prefix}_supplier`}
                            value={supplier}
                            onChange={e =>
                                setSupplier(e.target.value)
                            }
                        >
                            <option value="">
                                Не выбран
                            </option>

                            {context.suppliers.map(item => (
                                <option
                                    key={item.id}
                                    value={item.id}
                                >
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </label>

                    {context.suppliers.length === 0 && (
                        <small className="crm65-muted">
                            Нет активных поставщиков.
                            Закупочную цену можно указать позже.
                        </small>
                    )}

                    {supplier && (
                        <div
                            key={supplier}
                            className="catalog71-grid"
                        >
                            <label>
                                Закупочная цена, ₴

                                <input
                                    name={`${prefix}_cost`}
                                    inputMode="decimal"
                                    defaultValue={displayAmount(
                                        previousCost?.cost_minor
                                    )}
                                />
                            </label>

                            <label>
                                Налоговый режим

                                <select
                                    name={`${prefix}_tax`}
                                    defaultValue={
                                        previousCost?.tax_mode
                                        ?? "gross"
                                    }
                                >
                                    <option value="gross">
                                        С налогом
                                    </option>

                                    <option value="net">
                                        Без налога
                                    </option>
                                </select>
                            </label>

                            <label>
                                Мин. партия, шт.

                                <input
                                    type="number"
                                    min={1}
                                    max={1000000}
                                    name={`${prefix}_min_order`}
                                    defaultValue={
                                        previousCost?.min_order_quantity
                                        ?? 1
                                    }
                                />
                            </label>
                        </div>
                    )}
                </>
            )}

            {context.can_view_stock && (
                <div className="catalog7543-stock-info">
                    <span>
                        На складе:
                        <strong>{stock?.on_hand ?? 0}</strong>
                    </span>

                    <span>
                        Резерв:
                        <strong>{stock?.reserved ?? 0}</strong>
                    </span>

                    <span>
                        Свободно:
                        <strong>
                            {(stock?.on_hand ?? 0)
                                - (stock?.reserved ?? 0)}
                        </strong>
                    </span>
                </div>
            )}

            {context.can_stock && (
                <label>
                    {variantId === undefined
                        ? "Начальный остаток, шт."
                        : "Дополнительное поступление, шт."}

                    <input
                        name={`${prefix}_quantity`}
                        type="number"
                        min={0}
                        max={1000000}
                        placeholder="0"
                    />
                </label>
            )}
        </div>
    );
}

/*
 * Общие цены для всех вариантов.
 * Применение выполняется явно по кнопке.
 */

export function CommonPrices7543({
                                     prefixes,
                                     onDirty,
                                 }: {
    prefixes: string[];
    onDirty: () => void;
}) {
    const [price, setPrice] = useState("");
    const [compare, setCompare] = useState("");
    const [error, setError] = useState("");

    return (
        <div className="catalog7543-common">

            <strong>Общая цена для всех SKU</strong>

            <div className="catalog7543-price-grid">
                <label>
                    Розничная цена, ₴
                    <input
                        value={price}
                        inputMode="decimal"
                        placeholder="3499.00"
                        onChange={e => setPrice(e.target.value)}
                    />
                </label>

                <label>
                    Старая цена, ₴
                    <input
                        value={compare}
                        inputMode="decimal"
                        placeholder="Не обязательно"
                        onChange={e => setCompare(e.target.value)}
                    />
                </label>
            </div>

            {error && (
                <p className="crm65-error">{error}</p>
            )}

            <button
                type="button"
                className="crm65-secondary"
                disabled={prefixes.length === 0}
                onClick={event => {
                    try {
                        const amount = parseAmount(price);
                        const old = parseAmount(compare);

                        if (
                            amount === null
                            || (old !== null && old <= amount)
                        ) {
                            throw new Error(
                                "Проверьте текущую и старую цены."
                            );
                        }

                        const form = event.currentTarget.form;

                        if (!form) return;

                        for (const prefix of prefixes) {
                            const current = form.elements.namedItem(
                                `${prefix}_price`
                            );

                            const previous = form.elements.namedItem(
                                `${prefix}_compare`
                            );

                            if (current instanceof HTMLInputElement) {
                                current.value =
                                    displayAmount(amount);
                            }

                            if (previous instanceof HTMLInputElement) {
                                previous.value =
                                    displayAmount(old);
                            }
                        }

                        setError("");
                        onDirty();

                    } catch (caught) {
                        setError(
                            caught instanceof Error
                                ? caught.message
                                : "Ошибка цены"
                        );
                    }
                }}
            >
                Применить ко всем {prefixes.length} SKU
            </button>

            <small className="crm65-muted">
                Заполняет цены вариантов. После применения
                любую цену можно изменить индивидуально.
            </small>
        </div>
    );
}

/*
 * Генератор сочетаний цветов и размеров.
 */

export function VariantGenerator7543({
                                         attributes,
                                         onGenerate,
                                     }: {
    attributes: Attribute[];
    onGenerate: (options: number[][]) => void;
}) {
    const [selected, setSelected] = useState<
        Record<number, number[]>
    >({});

    const groups = Object.values(selected)
        .filter(ids => ids.length > 0);

    const count = groups.length === 0
        ? 0
        : groups.reduce(
            (total, ids) => total * ids.length,
            1
        );

    function toggle(attributeId: number, optionId: number) {
        setSelected(old => {
            const items = old[attributeId] ?? [];

            return {
                ...old,
                [attributeId]: items.includes(optionId)
                    ? items.filter(id => id !== optionId)
                    : [...items, optionId],
            };
        });
    }

    function generate() {
        if (count === 0 || count > 50) return;

        let combinations: number[][] = [[]];

        for (const group of groups) {
            combinations = combinations.flatMap(
                row => group.map(id => [...row, id])
            );
        }

        onGenerate(combinations);
    }

    return (
        <div className="catalog7543-generator">
            <strong>Генератор вариантов</strong>

            <p className="crm65-muted">
                Выберите нужные цвета и размеры.
                Редактор создаст все сочетания.
            </p>

            {attributes
                .filter(a =>
                    a.type === "select"
                    && a.options.length > 0
                )
                .map(attribute => (
                    <div key={attribute.id}>
                        <small>{attribute.name}</small>

                        <div className="catalog7543-options">
                            {attribute.options.map(option => {
                                const checked = (
                                    selected[attribute.id] ?? []
                                ).includes(option.id);

                                return (
                                    <button
                                        key={option.id}
                                        type="button"
                                        aria-pressed={checked}
                                        className={
                                            checked ? "active" : ""
                                        }
                                        onClick={() => toggle(
                                            attribute.id,
                                            option.id
                                        )}
                                    >
                                        {option.name ?? option.code}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ))}

            <button
                type="button"
                className="crm65-secondary"
                disabled={count === 0 || count > 50}
                onClick={generate}
            >
                Сформировать варианты: {count}
            </button>

            {count > 50 && (
                <small className="crm65-error">
                    Не более 50 новых вариантов за сохранение.
                </small>
            )}
        </div>
    );
}

/*
 * Предпросмотр фотографии до сохранения.
 */

export function PhotoUpload7543({
                                    name,
                                }: {
    name: string;
}) {
    const [preview, setPreview] = useState<string | null>(
        null
    );

    useEffect(() => {
        return () => {
            if (preview) URL.revokeObjectURL(preview);
        };
    }, [preview]);

    return (
        <div className="catalog7543-upload">
            {preview && (
                // eslint-disable-next-line @next/next/no-img-element
                <img
                    src={preview}
                    alt="Предпросмотр фотографии"
                />
            )}

            <label>
                Новая фотография

                <input
                    type="file"
                    name={name}
                    accept="image/jpeg,image/png,image/webp"
                    required
                    onChange={event => {
                        const file =
                            event.target.files?.[0];

                        setPreview(
                            file
                                ? URL.createObjectURL(file)
                                : null
                        );
                    }}
                />
            </label>

            <small className="crm65-muted">
                JPEG, PNG, WebP · до 2 МБ
            </small>
        </div>
    );
}
