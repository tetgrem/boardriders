
"use client";

import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type FormEvent,
} from "react";

import { useRouter } from "next/navigation";
import { crm, CrmError, money, when } from "@/lib/crm65/client";
import { productImageUrl } from "@/lib/media";
import LiveSearch from "@/components/crm65/LiveSearch";
import Directories71 from "./Directories71";
import { catalogSlug71 } from "./catalogSlug71";

import ProductEditor71, {
    Panel,
    type Lookups,
    type Product,
} from "./ProductEditor71";

const styles = {
    actions: "catalog754-actions",
    stats: "catalog754-stats",
    toolbar: "catalog754-toolbar",
    search: "catalog754-search",
    tablePanel: "catalog754-table-panel",
    tableHead: "catalog754-table-head",
    scroll: "catalog754-scroll",
    table: "catalog754-table",
    product: "catalog754-product",
    photo: "catalog754-photo",
    productName: "catalog754-product-name",
    meta: "catalog754-meta",
    price: "catalog754-price",
    muted: "catalog754-muted",
    positive: "catalog754-positive",
    warning: "catalog754-warning",
    footer: "catalog754-footer",
    createLayout: "catalog754-create-layout",
    guide: "catalog754-guide",
};

type ProductRow = {
    id: number;
    name: string | null;
    slug: string | null;
    brand_name: string | null;
    status: Product["status"];
    revision: number;
    updated_at: string;

    variant_count: number;
    active_variant_count: number;
    priced_variant_count: number;

    min_price_minor: number | null;
    max_price_minor: number | null;
    compare_at_minor: number | null;

    available_qty: number;
    image_url: string | null;

    categories: Array<{
        id: number;
        name: string | null;
        is_primary: boolean;
    }>;

    audiences: Array<{
        id: number;
        name: string;
        is_active: boolean;
    }>;
};

type ProductPage = {
    items: ProductRow[];
    total: number;
    page: number;
    page_count: number;

    summary: {
        total: number;
        active: number;
        draft: number;
        archived: number;
        active_out_of_stock: number;
    };
};

type Filters = {
    status: string;
    brand_id: string;
    category_id: string;
    audience_id: string;
    stock_status: string;
    sort: string;
};

const defaults: Filters = {
    status: "all",
    brand_id: "",
    category_id: "",
    audience_id: "",
    stock_status: "all",
    sort: "newest",
};

const statuses: Record<Product["status"], string> = {
    draft: "Черновик",
    active: "Активный",
    archived: "Архивный",
};

const sorts = [
    ["newest", "Сначала новые"],
    ["updated", "Недавно изменённые"],
    ["name_asc", "Название А–Я"],
    ["name_desc", "Название Я–А"],
    ["price_asc", "Цена по возрастанию"],
    ["price_desc", "Цена по убыванию"],
    ["stock_asc", "Остаток по возрастанию"],
    ["stock_desc", "Остаток по убыванию"],
];

function Photo({ url }: { url: string | null }) {
    const [failed, setFailed] = useState(false);

    return (
        <div className={styles.photo}>
            {url && !failed ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img
                    src={productImageUrl(url)}
                    alt=""
                    loading="lazy"
                    onError={() => setFailed(true)}
                />
            ) : (
                <span>Нет фото</span>
            )}
        </div>
    );
}

function Price({ row }: { row: ProductRow }) {
    const minPrice = row.min_price_minor;
    const maxPrice = row.max_price_minor;
    const compareAt = row.compare_at_minor;

    if (minPrice === null) {
        return (
            <span className={styles.muted}>
                Нет цены
            </span>
        );
    }

    const range =
        maxPrice !== null &&
        maxPrice !== minPrice;

    return (
        <div className={styles.price}>
            <strong>
                {range ? "от " : ""}
                {money(minPrice)}
            </strong>

            {range && maxPrice !== null && (
                <small>
                    до {money(maxPrice)}
                </small>
            )}

            {!range &&
                compareAt !== null &&
                compareAt > minPrice && (
                    <s>{money(compareAt)}</s>
                )}

            {row.priced_variant_count <
                row.active_variant_count && (
                    <small className={styles.warning}>
                        Не все SKU с ценой
                    </small>
                )}
        </div>
    );
}

export default function CatalogClient754() {
    const router = useRouter();

    const [tab, setTab] = useState<
        "products" | "directories"
    >("products");

    const [screen, setScreen] = useState<
        "list" | "create" | "edit"
    >("list");

    const [lookups, setLookups] =
        useState<Lookups | null>(null);

    const [data, setData] =
        useState<ProductPage | null>(null);

    const [product, setProduct] =
        useState<Product | null>(null);

    const [dirty, setDirty] = useState(false);
    const [editorReset, setEditorReset] = useState(0);

    const [newName, setNewName] = useState("");
    const [query, setQuery] = useState("");
    const [draftQuery, setDraftQuery] = useState("");

    const [filters, setFilters] =
        useState<Filters>(defaults);

    const [page, setPage] = useState(1);
    const [refresh, setRefresh] = useState(0);

    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);

    const [error, setError] =
        useState<string | null>(null);

    const [notice, setNotice] =
        useState<string | null>(null);

    const busyRef = useRef(false);

    const fail = useCallback((caught: unknown) => {
        if (
            caught instanceof CrmError &&
            caught.status === 401
        ) {
            router.replace("/admin/login");
            return;
        }

        setError(
            caught instanceof Error
                ? caught.message
                : "Ошибка каталога"
        );
    }, [router]);

    const loadLookups = useCallback(async () => {
        const result = await crm<Lookups>(
            "catalog/lookups"
        );

        setLookups(result);
    }, []);

    useEffect(() => {
        let live = true;

        crm<Lookups>("catalog/lookups")
            .then(result => {
                if (live) {
                    setLookups(result);
                }
            })
            .catch(caught => {
                if (live) {
                    fail(caught);
                }
            });

        return () => {
            live = false;
        };
    }, [fail]);

    useEffect(() => {
        if (
            screen !== "list" ||
            tab !== "products"
        ) {
            return;
        }

        let live = true;

        setLoading(true);

        const params = new URLSearchParams({
            view: "management",
            limit: "25",
            page: String(page),
        });

        Object.entries(filters).forEach(
            ([key, value]) => {
                if (value) {
                    params.set(key, value);
                }
            }
        );

        if (query) {
            params.set("q", query);
        }

        crm<ProductPage>(
            `catalog/products?${params.toString()}`
        )
            .then(result => {
                if (live) {
                    setData(result);
                }
            })
            .catch(caught => {
                if (live) {
                    setData(null);
                    fail(caught);
                }
            })
            .finally(() => {
                if (live) {
                    setLoading(false);
                }
            });

        return () => {
            live = false;
        };
    }, [
        query,
        filters,
        page,
        refresh,
        fail,
        screen,
        tab,
    ]);

    const hasUnsavedChanges =
        (screen === "edit" && dirty) ||
        (screen === "create" &&
            newName.trim() !== "");

    useEffect(() => {
        if (!hasUnsavedChanges) {
            return;
        }

        function beforeUnload(
            event: BeforeUnloadEvent
        ) {
            event.preventDefault();
            event.returnValue = "";
        }

        window.addEventListener(
            "beforeunload",
            beforeUnload
        );

        return () => {
            window.removeEventListener(
                "beforeunload",
                beforeUnload
            );
        };
    }, [hasUnsavedChanges]);

    function reloadList() {
        setRefresh(value => value + 1);
    }

    async function execute(
        callback: () => Promise<void>
    ) {
        if (busyRef.current) {
            return;
        }

        busyRef.current = true;

        setBusy(true);
        setError(null);
        setNotice(null);

        try {
            await callback();
        } catch (caught) {
            fail(caught);
        } finally {
            busyRef.current = false;
            setBusy(false);
        }
    }

    function changeFilter(
        key: keyof Filters,
        value: string
    ) {
        setFilters(old => ({
            ...old,
            [key]: value,
        }));

        setPage(1);
    }

    function clearFilters() {
        setFilters(defaults);
        setQuery("");
        setDraftQuery("");
        setPage(1);

        reloadList();
    }

    function back() {
        if (
            hasUnsavedChanges &&
            !window.confirm(
                "Есть несохранённые изменения. Вернуться к списку?"
            )
        ) {
            return;
        }

        setDirty(false);
        setProduct(null);
        setNewName("");
        setScreen("list");
        setError(null);
        setNotice(null);
    }

    async function openProduct(id: number) {
        await execute(async () => {
            const result = await crm<Product>(
                `catalog/products/${id}`
            );

            setProduct(result);
            setDirty(false);
            setScreen("edit");
        });
    }

    async function createProduct(
        event: FormEvent<HTMLFormElement>
    ) {
        event.preventDefault();

        const name = newName.trim();

        if (!name) {
            return;
        }

        await execute(async () => {
            const result = await crm<Product>(
                "catalog/products",
                {
                    method: "POST",
                    body: {
                        name,
                    },
                }
            );

            setProduct(result);
            setNewName("");
            setDirty(false);
            setScreen("edit");

            setNotice("Черновик товара создан.");

            reloadList();
        });
    }

    async function changeProduct(
        action: string,
        values: Record<string, unknown>
    ) {
        if (!product) {
            return;
        }

        const current = product;

        await execute(async () => {
            const updated = await crm<Product>(
                `catalog/products/${current.id}/change`,
                {
                    method: "POST",
                    body: {
                        action,
                        expected_revision:
                        current.revision,
                        ...values,
                    },
                }
            );

            setProduct(updated);

            setNotice("Изменения сохранены.");

            reloadList();
        });
    }

    async function saveDirectory(
        kind: "brand" | "category" | "audience",
        values: Record<string, unknown>
    ) {
        await execute(async () => {
            await crm(
                `catalog/directories/${kind}`,
                {
                    method: "POST",
                    body: values,
                }
            );

            await loadLookups();

            reloadList();

            setNotice("Справочник сохранён.");
        });
    }

    const summary = data?.summary;

    const stats = [
        [
            "Всего товаров",
            summary?.total,
            "all",
        ],
        [
            "Активные",
            summary?.active,
            "active",
        ],
        [
            "Черновики",
            summary?.draft,
            "draft",
        ],
        [
            "Активные без остатка",
            summary?.active_out_of_stock,
            "out_of_stock",
        ],
        [
            "Архив",
            summary?.archived,
            "archived",
        ],
    ] as const;

    const productTitle =
        product?.translations.find(
            item => item.locale === "uk"
        )?.name ??
        (product
            ? `Товар #${product.id}`
            : "Карточка товара");

    return (
        <div className="catalog71-page">

            <div className="crm65-pagehead">
                <div>
                    <p className="crm65-overline">
                        COMMERCE / КАТАЛОГ
                    </p>

                    <h1>
                        {screen === "create"
                            ? "Создание товара"
                            : screen === "edit"
                                ? "Редактирование товара"
                                : "Управление каталогом"}
                    </h1>

                    <p className="crm65-muted">
                        {screen === "edit"
                            ? productTitle
                            : "Ассортимент, цены, остатки и справочники"}
                    </p>
                </div>

                <div className={styles.actions}>
                    {screen !== "list" ? (
                        <button
                            type="button"
                            className="crm65-secondary"
                            disabled={busy}
                            onClick={back}
                        >
                            ← К списку товаров
                        </button>
                    ) : (
                        <>
                            <button
                                type="button"
                                className="crm65-secondary"
                                disabled={
                                    busy ||
                                    (
                                        tab === "products" &&
                                        loading
                                    )
                                }
                                onClick={() =>
                                    void execute(async () => {
                                        await loadLookups();
                                        reloadList();
                                    })
                                }
                            >
                                ↻ Обновить
                            </button>

                            {tab === "products" && (
                                <button
                                    type="button"
                                    className="crm65-primary"
                                    disabled={busy || !lookups}
                                    onClick={() => {
                                        setNewName("");
                                        setDirty(false);
                                        setScreen("create");
                                        setError(null);
                                        setNotice(null);
                                    }}
                                >
                                    + Создать товар
                                </button>
                            )}
                        </>
                    )}
                </div>
            </div>

            {error && (
                <p
                    className="crm65-error"
                    role="alert"
                >
                    {error}
                </p>
            )}

            {notice && (
                <p
                    className="catalog71-success"
                    role="status"
                >
                    {notice}
                </p>
            )}

            {screen === "create" ? (
                <div className={styles.createLayout}>
                    <Panel title="Основная информация">
                        <form
                            className="catalog71-form"
                            onSubmit={createProduct}
                        >
                            <label>
                                Название товара UK

                                <input
                                    required
                                    maxLength={255}
                                    value={newName}
                                    disabled={busy}
                                    placeholder="Например, Nike Air Force 1"
                                    onChange={event =>
                                        setNewName(
                                            event.target.value
                                        )
                                    }
                                />
                            </label>

                            <label>
                                Slug — автоматически

                                <input
                                    readOnly
                                    className="catalog71-generated"
                                    value={
                                        catalogSlug71(newName)
                                    }
                                    placeholder="Формируется из названия"
                                />
                            </label>

                            <button
                                type="submit"
                                className="crm65-primary"
                                disabled={
                                    busy ||
                                    !newName.trim()
                                }
                            >
                                {busy
                                    ? "Создаём..."
                                    : "Продолжить →"}
                            </button>
                        </form>
                    </Panel>

                    <aside className={styles.guide}>
                        <h3>Новый товар</h3>

                        <p>
                            После создания черновика
                            откроется полноценная
                            карточка товара.
                        </p>

                        <ol>
                            <li>Основная информация</li>
                            <li>Бренд и категории</li>
                            <li>Фотографии</li>
                            <li>Характеристики</li>
                            <li>Варианты и SKU</li>
                            <li>Публикация</li>
                        </ol>
                    </aside>
                </div>
            ) : screen === "edit" ? (
                product && lookups ? (
                    <ProductEditor71
                        key={
                            `${product.id}-${product.revision}-${editorReset}`
                        }
                        product={product}
                        lookups={lookups}
                        busy={busy}
                        change={changeProduct}
                        onDirtyChange={setDirty}
                        onDiscard={() => {
                            setDirty(false);
                            setEditorReset(
                                value => value + 1
                            );
                        }}
                    />
                ) : (
                    <p className="crm65-muted">
                        Загрузка редактора...
                    </p>
                )
            ) : (
                <>
                    <div className="catalog71-tabs">
                        <button
                            type="button"
                            disabled={busy}
                            className={
                                tab === "products"
                                    ? "active"
                                    : ""
                            }
                            onClick={() =>
                                setTab("products")
                            }
                        >
                            Товары
                        </button>

                        <button
                            type="button"
                            disabled={busy}
                            className={
                                tab === "directories"
                                    ? "active"
                                    : ""
                            }
                            onClick={() =>
                                setTab("directories")
                            }
                        >
                            Справочники
                        </button>
                    </div>

                    {tab === "directories" ? (
                        lookups ? (
                            <Directories71
                                lookups={lookups}
                                busy={busy}
                                save={saveDirectory}
                            />
                        ) : (
                            <p className="crm65-muted">
                                Загружаем справочники...
                            </p>
                        )
                    ) : (
                        <>
                            <div className={styles.stats}>
                                {stats.map(
                                    ([title, value, key]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            disabled={
                                                loading || busy
                                            }
                                            onClick={() => {
                                                setFilters({
                                                    ...defaults,
                                                    status:
                                                        key === "out_of_stock"
                                                            ? "active"
                                                            : key,
                                                    stock_status:
                                                        key === "out_of_stock"
                                                            ? "out_of_stock"
                                                            : "all",
                                                });

                                                setQuery("");
                                                setDraftQuery("");
                                                setPage(1);
                                            }}
                                        >
                                            <span>
                                                {title}
                                            </span>

                                            <strong>
                                                {value === undefined
                                                    ? "—"
                                                    : value.toLocaleString(
                                                        "uk-UA"
                                                    )}
                                            </strong>
                                        </button>
                                    )
                                )}
                            </div>

                            <div
                                className={
                                    `${styles.toolbar} catalog71-form`
                                }
                            >
                                <label className={styles.search}>
                                    Поиск

                                    <LiveSearch
                                        value={draftQuery}
                                        applied={query}
                                        onChange={setDraftQuery}
                                        placeholder="Название, бренд, SKU или штрихкод"
                                        onSearch={value => {
                                            setQuery(value);
                                            setPage(1);
                                        }}
                                    />
                                </label>

                                <label>
                                    Бренд

                                    <select
                                        value={filters.brand_id}
                                        onChange={event =>
                                            changeFilter(
                                                "brand_id",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <option value="">
                                            Все бренды
                                        </option>

                                        {lookups?.brands.map(item => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name ??
                                                    `#${item.id}`}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label>
                                    Категория

                                    <select
                                        value={filters.category_id}
                                        onChange={event =>
                                            changeFilter(
                                                "category_id",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <option value="">
                                            Все категории
                                        </option>

                                        {lookups?.categories.map(item => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name ??
                                                    `#${item.id}`}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label>
                                    Аудитория

                                    <select
                                        value={filters.audience_id}
                                        onChange={event =>
                                            changeFilter(
                                                "audience_id",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <option value="">
                                            Все аудитории
                                        </option>

                                        {lookups?.audiences.map(item => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name ??
                                                    `#${item.id}`}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label>
                                    Статус

                                    <select
                                        value={filters.status}
                                        onChange={event =>
                                            changeFilter(
                                                "status",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <option value="all">
                                            Все статусы
                                        </option>

                                        <option value="active">
                                            Активные
                                        </option>

                                        <option value="draft">
                                            Черновики
                                        </option>

                                        <option value="archived">
                                            Архивные
                                        </option>
                                    </select>
                                </label>

                                <label>
                                    Наличие

                                    <select
                                        value={filters.stock_status}
                                        onChange={event =>
                                            changeFilter(
                                                "stock_status",
                                                event.target.value
                                            )
                                        }
                                    >
                                        <option value="all">
                                            Все остатки
                                        </option>

                                        <option value="in_stock">
                                            В наличии
                                        </option>

                                        <option value="out_of_stock">
                                            Нет в наличии
                                        </option>
                                    </select>
                                </label>

                                <label>
                                    Сортировка

                                    <select
                                        value={filters.sort}
                                        onChange={event =>
                                            changeFilter(
                                                "sort",
                                                event.target.value
                                            )
                                        }
                                    >
                                        {sorts.map(
                                            ([value, label]) => (
                                                <option
                                                    key={value}
                                                    value={value}
                                                >
                                                    {label}
                                                </option>
                                            )
                                        )}
                                    </select>
                                </label>

                                <button
                                    type="button"
                                    className="crm65-secondary"
                                    onClick={clearFilters}
                                >
                                    Сбросить фильтры
                                </button>
                            </div>

                            <div
                                className={styles.tablePanel}
                                aria-busy={loading}
                            >
                                <div className={styles.tableHead}>
                                    <strong>Товары</strong>

                                    <span className={styles.muted}>
                                        {loading
                                            ? "Загрузка..."
                                            : `Найдено: ${data?.total ?? 0}`}
                                    </span>
                                </div>

                                <div className={styles.scroll}>
                                    <table className={styles.table}>
                                        <thead>
                                        <tr>
                                            <th>Товар</th>
                                            <th>Категория / аудитория</th>
                                            <th>Цена UA</th>
                                            <th>SKU</th>
                                            <th>Свободный остаток</th>
                                            <th>Статус</th>
                                            <th>Изменён</th>
                                            <th>Действие</th>
                                        </tr>
                                        </thead>

                                        <tbody>
                                        {data?.items.map(row => (
                                            <tr key={row.id}>
                                                <td>
                                                    <div className={styles.product}>
                                                        <Photo
                                                            key={`${row.id}-${row.image_url}`}
                                                            url={row.image_url}
                                                        />

                                                        <div>
                                                            <button
                                                                type="button"
                                                                className={styles.productName}
                                                                disabled={
                                                                    busy || loading
                                                                }
                                                                onClick={() =>
                                                                    void openProduct(row.id)
                                                                }
                                                            >
                                                                {row.name ??
                                                                    `Товар #${row.id}`}
                                                            </button>

                                                            <small>
                                                                {row.brand_name ??
                                                                    "Без бренда"}

                                                                {" · ID "}
                                                                {row.id}
                                                            </small>
                                                        </div>
                                                    </div>
                                                </td>

                                                <td>
                                                    <div className={styles.meta}>
                                                            <span>
                                                                {row.categories
                                                                        .map(c =>
                                                                            c.name ??
                                                                            `#${c.id}`
                                                                        )
                                                                        .join(", ") ||
                                                                    "Без категории"}
                                                            </span>

                                                        <small>
                                                            {row.audiences
                                                                    .map(a =>
                                                                        `${a.name}${a.is_active
                                                                            ? ""
                                                                            : " (выкл.)"}`
                                                                    )
                                                                    .join(", ") ||
                                                                "Без аудитории"}
                                                        </small>
                                                    </div>
                                                </td>

                                                <td>
                                                    <Price row={row} />
                                                </td>

                                                <td>
                                                    <strong>
                                                        {row.variant_count}
                                                    </strong>

                                                    <small>
                                                        {row.active_variant_count}
                                                        {" активных"}
                                                    </small>
                                                </td>

                                                <td>
                                                    <strong
                                                        className={
                                                            row.available_qty > 0
                                                                ? styles.positive
                                                                : styles.warning
                                                        }
                                                    >
                                                        {row.available_qty.toLocaleString(
                                                            "uk-UA"
                                                        )}

                                                        {" шт."}
                                                    </strong>
                                                </td>

                                                <td>
                                                        <span
                                                            className={
                                                                `catalog71-state ${row.status}`
                                                            }
                                                        >
                                                            {statuses[row.status]}
                                                        </span>
                                                </td>

                                                <td className={styles.muted}>
                                                    {when(row.updated_at)}
                                                </td>

                                                <td>
                                                    <button
                                                        type="button"
                                                        className="crm65-secondary"
                                                        disabled={
                                                            busy || loading
                                                        }
                                                        onClick={() =>
                                                            void openProduct(row.id)
                                                        }
                                                    >
                                                        Открыть →
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                        </tbody>
                                    </table>
                                </div>

                                {loading && !data && (
                                    <p className="crm65-empty">
                                        Загружаем товары...
                                    </p>
                                )}

                                {!loading &&
                                    data?.items.length === 0 && (
                                        <p className="crm65-empty">
                                            По выбранным фильтрам
                                            товаров нет.
                                        </p>
                                    )}

                                <div className={styles.footer}>
                                    <span className={styles.muted}>
                                        {data && data.total > 0
                                            ? `${(data.page - 1) * 25 + 1}–${Math.min(
                                                data.page * 25,
                                                data.total
                                            )} из ${data.total}`
                                            : "0 товаров"}
                                    </span>

                                    <div className={styles.actions}>
                                        <button
                                            type="button"
                                            className="crm65-secondary"
                                            disabled={
                                                loading ||
                                                busy ||
                                                !data ||
                                                data.page <= 1
                                            }
                                            onClick={() =>
                                                setPage(
                                                    Math.max(
                                                        1,
                                                        (data?.page ?? 1) - 1
                                                    )
                                                )
                                            }
                                        >
                                            ← Назад
                                        </button>

                                        <span>
                                            {data?.page ?? 1}
                                            {" / "}
                                            {data?.page_count ?? 1}
                                        </span>

                                        <button
                                            type="button"
                                            className="crm65-secondary"
                                            disabled={
                                                loading ||
                                                busy ||
                                                !data ||
                                                data.page >= data.page_count
                                            }
                                            onClick={() =>
                                                setPage(
                                                    (data?.page ?? 1) + 1
                                                )
                                            }
                                        >
                                            Далее →
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <p className="crm65-muted">
                                Цены UA_RETAIL с учётом
                                действующих акций.
                                Свободный остаток рассчитан
                                за вычетом резервов.
                            </p>
                        </>
                    )}
                </>
            )}
        </div>
    );
}
