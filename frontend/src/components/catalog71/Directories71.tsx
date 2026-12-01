"use client";

import {
    useState,
    type FormEvent,
} from "react";

import {
    crm,
} from "@/lib/crm65/client";

import {
    AuditList,
    Panel,
    nullableNumber,
    nullableText,
    textValue,
    type AuditEvent,
    type Lookups,
} from "./ProductEditor71";

type Kind =
    | "brand"
    | "category"
    | "audience";

type Props = {
    lookups: Lookups;
    busy: boolean;

    save: (
        kind: Kind,
        data: Record<string, unknown>
    ) => Promise<void>;
};

const tabs: Array<{
    kind: Kind;
    label: string;
}> = [
    {
        kind: "brand",
        label: "Бренды",
    },
    {
        kind: "category",
        label: "Категории",
    },
    {
        kind: "audience",
        label: "Разделы магазина",
    },
];

export default function Directories71({
                                          lookups,
                                          busy,
                                          save,
                                      }: Props) {
    const [kind, setKind] =
        useState<Kind>("brand");

    const [selected, setSelected] =
        useState("");

    const [history, setHistory] =
        useState<AuditEvent[] | null>(null);

    const [error, setError] =
        useState<string | null>(null);

    const [historyLoading, setHistoryLoading] =
        useState(false);

    const entries = kind === "brand"
        ? lookups.brands
        : kind === "category"
            ? lookups.categories
            : lookups.audiences;

    const entry = entries.find(
        (item) => String(item.id) === selected
    );

    const locked = busy || historyLoading;

    function changeKind(next: Kind) {
        if (locked) return;

        setKind(next);
        setSelected("");
        setHistory(null);
        setError(null);
    }

    async function handleSave(
        event: FormEvent<HTMLFormElement>
    ) {
        event.preventDefault();

        if (locked) return;

        setHistory(null);
        setError(null);

        const form = new FormData(
            event.currentTarget
        );

        const values: Record<string, unknown> = {
            id: entry?.id ?? null,

            expected_revision:
                entry?.catalog_revision ?? 0,

            name: textValue(form, "name"),

            slug: kind === "audience" && entry
                ? entry.slug
                : textValue(form, "slug"),

            is_active: form.has("active"),
        };

        if (kind === "category") {
            values.parent_id = entry
                ? entry.parent_id ?? null
                : nullableNumber(form, "parent_id");

            values.sort_order = Number(
                textValue(form, "sort_order") || 0
            );

            values.description =
                nullableText(form, "description");

            values.seo_title =
                nullableText(form, "seo_title");

            values.seo_description =
                nullableText(form, "seo_description");
        }

        if (kind === "audience") {
            values.name_ru =
                textValue(form, "name_ru");

            values.sort_order = Number(
                textValue(form, "sort_order") || 0
            );
        }

        try {
            await save(kind, values);
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : "Ошибка сохранения справочника"
            );
        }
    }

    async function loadHistory() {
        if (!entry || locked) return;

        setHistoryLoading(true);
        setHistory(null);
        setError(null);

        try {
            const result = await crm<AuditEvent[]>(
                `catalog/directories/${kind}/${entry.id}/history`
            );

            setHistory(result);
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : "Ошибка истории"
            );
        } finally {
            setHistoryLoading(false);
        }
    }

    return (
        <div className="catalog71-editor">

            <Panel title="Справочники каталога">

                <div className="catalog71-tabs">

                    {tabs.map((tab) => (
                        <button
                            key={tab.kind}
                            type="button"
                            disabled={locked}
                            className={
                                kind === tab.kind
                                    ? "active"
                                    : ""
                            }
                            onClick={() =>
                                changeKind(tab.kind)
                            }
                        >
                            {tab.label}
                        </button>
                    ))}

                </div>

                {kind === "audience" && (
                    <>
                        <p className="crm65-muted">
                            Раздел «Для всіх» является общим
                            каталогом и не требует отдельной записи.
                        </p>

                        <div className="catalog751-directory">

                            {lookups.audiences.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    disabled={locked}
                                    className={
                                        `catalog751-directory-row ${
                                            selected === String(item.id)
                                                ? "active"
                                                : ""
                                        }`
                                    }
                                    onClick={() => {
                                        setSelected(String(item.id));
                                        setHistory(null);
                                        setError(null);
                                    }}
                                >
                                    <span>
                                        <strong>
                                            {item.name}
                                        </strong>

                                        <small>
                                            /{item.slug}
                                            {" · "}
                                            Порядок: {item.sort_order}
                                        </small>
                                    </span>

                                    <span className={
                                        item.is_active
                                            ? "catalog751-enabled"
                                            : "catalog751-disabled"
                                    }>
                                        {item.is_active
                                            ? "Активен"
                                            : "Отключён"}
                                    </span>
                                </button>
                            ))}

                        </div>
                    </>
                )}

                <label>
                    Запись

                    <select
                        value={selected}
                        disabled={locked}
                        onChange={(event) => {
                            setSelected(event.target.value);
                            setHistory(null);
                            setError(null);
                        }}
                    >
                        <option value="">
                            Создать новую
                        </option>

                        {entries.map((item) => (
                            <option
                                key={item.id}
                                value={item.id}
                            >
                                #{item.id}
                                {" · "}
                                {item.name ?? "Без названия"}
                                {!item.is_active
                                    ? " (отключён)"
                                    : ""}
                            </option>
                        ))}
                    </select>
                </label>

                <form
                    key={`${kind}-${selected}-${entry?.catalog_revision ?? 0}`}
                    className="catalog71-form"
                    onSubmit={(event) => void handleSave(event)}
                >
                    <fieldset
                        className="catalog751-fieldset"
                        disabled={locked}
                    >

                        <label>
                            {kind === "audience"
                                ? "Название на украинском"
                                : "Название"}

                            <input
                                name="name"
                                required
                                maxLength={
                                    kind === "audience"
                                        ? 120
                                        : 200
                                }
                                defaultValue={entry?.name ?? ""}
                            />
                        </label>

                        {kind === "audience" && (
                            <label>
                                Название на русском

                                <input
                                    name="name_ru"
                                    required
                                    maxLength={120}
                                    defaultValue={entry?.name_ru ?? ""}
                                />
                            </label>
                        )}

                        <label>
                            Slug

                            <input
                                name="slug"
                                required
                                maxLength={
                                    kind === "audience"
                                        ? 64
                                        : 200
                                }
                                pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                defaultValue={entry?.slug ?? ""}
                                readOnly={
                                    kind === "audience"
                                    && Boolean(entry)
                                }
                            />
                        </label>

                        {kind === "audience" && (
                            <>
                                <small className="crm65-muted">
                                    Slug задаёт постоянный адрес
                                    раздела. После создания
                                    изменить его нельзя.
                                </small>

                                <label>
                                    Порядок отображения

                                    <input
                                        type="number"
                                        name="sort_order"
                                        min={0}
                                        max={1000000}
                                        required
                                        defaultValue={
                                            entry?.sort_order ?? 100
                                        }
                                    />
                                </label>
                            </>
                        )}

                        {kind === "category" && (
                            <>
                                <label>
                                    Родительская категория

                                    <select
                                        name="parent_id"
                                        disabled={Boolean(entry)}
                                        defaultValue={
                                            entry?.parent_id ?? ""
                                        }
                                    >
                                        <option value="">
                                            Корневая категория
                                        </option>

                                        {lookups.categories
                                            .filter(
                                                (item) =>
                                                    item.is_active
                                                    && item.id !== entry?.id
                                            )
                                            .map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name ?? `#${item.id}`}
                                                </option>
                                            ))}
                                    </select>
                                </label>

                                <label>
                                    Сортировка

                                    <input
                                        type="number"
                                        name="sort_order"
                                        min={0}
                                        max={1000000}
                                        defaultValue={
                                            entry?.sort_order ?? 0
                                        }
                                    />
                                </label>

                                <label>
                                    Описание

                                    <textarea
                                        name="description"
                                        rows={4}
                                        maxLength={10000}
                                        defaultValue={
                                            entry?.description ?? ""
                                        }
                                    />
                                </label>

                                <label>
                                    SEO title

                                    <input
                                        name="seo_title"
                                        maxLength={255}
                                        defaultValue={
                                            entry?.seo_title ?? ""
                                        }
                                    />
                                </label>

                                <label>
                                    SEO description

                                    <textarea
                                        name="seo_description"
                                        rows={3}
                                        maxLength={320}
                                        defaultValue={
                                            entry?.seo_description ?? ""
                                        }
                                    />
                                </label>
                            </>
                        )}

                        <label className="catalog71-check">
                            <input
                                name="active"
                                type="checkbox"
                                defaultChecked={
                                    entry?.is_active
                                    ?? (kind !== "audience")
                                }
                            />

                            {kind === "audience"
                                ? "Активный раздел"
                                : "Активная запись"}
                        </label>

                        {kind === "audience" && (
                            <p className="crm65-muted">
                                Отключение раздела скрывает его
                                от покупателей, но сохраняет
                                привязанные товары.
                            </p>
                        )}

                    </fieldset>

                    <button
                        className="crm65-primary"
                        disabled={locked}
                    >
                        {entry
                            ? "Сохранить изменения"
                            : "Создать"}
                    </button>
                </form>

                {error && (
                    <p
                        className="crm65-error"
                        role="alert"
                    >
                        {error}
                    </p>
                )}

            </Panel>

            {entry && (
                <Panel title="История справочника">

                    <button
                        type="button"
                        className="crm65-secondary"
                        disabled={locked}
                        onClick={() => void loadHistory()}
                    >
                        {historyLoading
                            ? "Загрузка..."
                            : "Показать историю"}
                    </button>

                    {history && (
                        <AuditList items={history}/>
                    )}

                </Panel>
            )}

        </div>
    );
}