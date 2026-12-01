"use client";

import Link from "next/link";
import Image from "next/image";
import {
    useEffect,
    useRef,
    useState,
} from "react";

import StoreSearch75
    from "@/components/catalog/StoreSearch75";

import {
    formatMoney,
    type CatalogPage,
    type Locale,
    type ProductSummary,
    type CatalogAudience752,
} from "@/lib/catalog";

import {
    catalogUrl75,
} from "@/lib/catalog75";

import {
    productImageUrl,
} from "@/lib/media";

export default function HeaderSearch75({
                                           locale,
                                           audiences = [],
                                           compact = false,
                                       }: {
    locale: Locale;
    audiences?: CatalogAudience752[];
    compact?: boolean;
}) {
    const uk = locale === "uk";

    const dialogRef =
        useRef<HTMLDialogElement>(null);

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState("");
    const [search, setSearch] = useState("");
    const [searchAudience, setSearchAudience] =
        useState("all");

    const [items, setItems] =
        useState<ProductSummary[]>([]);

    const [loading, setLoading] =
        useState(false);

    const [error, setError] =
        useState<string | null>(null);

    function close() {
        dialogRef.current?.close();
    }

    function reset() {
        setOpen(false);
        setQuery("");
        setSearch("");
        setSearchAudience("all");
        setItems([]);
        setLoading(false);
        setError(null);
    }

    function apply(value: string) {
        setSearch(value);

        if (!value) {
            setItems([]);
            setLoading(false);
            setError(null);
        }
    }

    useEffect(() => {
        if (!open || search === "") return;

        const controller = new AbortController();

        let live = true;

        setLoading(true);
        setItems([]);
        setError(null);

        const params = new URLSearchParams({
            locale,
            audience: searchAudience,
            q: search,
            per_page: "6",
        });

        fetch(
            `/api/storefront75/catalog?${params}`,
            {
                cache: "no-store",
                signal: controller.signal,
            }
        )
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error("Search unavailable");
                }

                return await response.json() as CatalogPage;
            })
            .then((result) => {
                if (live) {
                    setItems(result.data);
                }
            })
            .catch(() => {
                if (live && !controller.signal.aborted) {
                    setError(
                        uk
                            ? "Пошук тимчасово недоступний."
                            : "Поиск временно недоступен."
                    );
                }
            })
            .finally(() => {
                if (live) setLoading(false);
            });

        return () => {
            live = false;
            controller.abort();
        };
    }, [open, search, locale, uk, searchAudience]);

    const waiting = query.trim() !== search;

    return (
        <>
            <button
                type="button"
                className="relative flex min-w-[44px] flex-col items-center justify-center gap-1 hover:text-[#EB5757]"
                aria-label={uk ? "Пошук" : "Поиск"}
                onClick={() => {
                    if (
                        dialogRef.current
                        && !dialogRef.current.open
                    ) {
                        dialogRef.current.showModal();
                        setOpen(true);
                    }
                }}
            >
                <svg
                    width="23"
                    height="23"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    strokeWidth="1.7"
                    fill="none"
                    aria-hidden="true"
                >
                    <circle cx="10.5" cy="10.5" r="7"/>
                    <path d="m16 16 5 5"/>
                </svg>

                {!compact && (
                    <span className="text-[10px] leading-3">
                        {uk ? "Пошук" : "Поиск"}
                    </span>
                )}
            </button>

            <dialog
                ref={dialogRef}
                className="store75-search-dialog store753-search-dialog"
                aria-label={
                    uk ? "Пошук товарів" : "Поиск товаров"
                }
                onClose={reset}
                onClick={(event) => {
                    if (event.target === event.currentTarget) {
                        const bounds =
                            event.currentTarget.getBoundingClientRect();

                        if (
                            event.clientX < bounds.left
                            || event.clientX > bounds.right
                            || event.clientY < bounds.top
                            || event.clientY > bounds.bottom
                        ) {
                            close();
                        }
                    }
                }}
            >
                <div className="store75-dialog-body">
                    <div className="store753-search-brand">
                        <Image
                            src="/brand/boardriders-logo.png"
                            alt="BOARDRIDERS"
                            width={243}
                            height={50}
                            className="h-auto w-[210px] object-contain"
                        />
                    </div>

                    <div className="store75-dialog-head">
                        <h2>
                            {uk ? "Пошук товарів" : "Поиск товаров"}
                        </h2>

                        <button
                            type="button"
                            aria-label={
                                uk ? "Закрити" : "Закрыть"
                            }
                            onClick={close}
                        >
                            ×
                        </button>
                    </div>

                    <StoreSearch75
                        locale={locale}
                        value={query}
                        applied={search}
                        autoFocus
                        onChange={setQuery}
                        onSearch={apply}
                    />

                    <div
                        className="store753-search-audiences"
                        role="group"
                        aria-label={
                            uk
                                ? "Аудиторія пошуку"
                                : "Аудитория поиска"
                        }
                    >
                        {[
                            {
                                id: 0,
                                slug: "all",
                                name: uk
                                    ? "Усі товари"
                                    : "Все товары",
                            },
                            ...audiences.filter(
                                (item) => item.slug !== "all"
                            ),
                        ].map((item) => (
                            <button
                                key={item.slug}
                                type="button"
                                aria-pressed={
                                    searchAudience === item.slug
                                }
                                className={
                                    searchAudience === item.slug
                                        ? "is-active"
                                        : ""
                                }
                                onClick={() => {
                                    if (
                                        searchAudience === item.slug
                                    ) return;

                                    setItems([]);
                                    setError(null);

                                    setLoading(search !== "");

                                    setSearchAudience(item.slug);
                                }}
                            >
                                {item.name}
                            </button>
                        ))}
                    </div>

                    {query.trim() === "" && (
                        <p className="store75-muted">
                            {uk
                                ? "Введіть назву товару, бренд або артикул."
                                : "Введите название товара, бренд или артикул."}
                        </p>
                    )}

                    {query.trim() !== ""
                        && (waiting || loading)
                        && (
                            <p className="store75-muted" role="status">
                                {uk ? "Шукаємо..." : "Ищем..."}
                            </p>
                        )}

                    {!waiting && error && (
                        <p className="store75-error" role="alert">
                            {error}
                        </p>
                    )}

                    {!waiting
                        && !loading
                        && !error
                        && search !== ""
                        && items.length === 0
                        && (
                            <p className="store75-muted">
                                {uk
                                    ? "Нічого не знайдено."
                                    : "Ничего не найдено."}
                            </p>
                        )}

                    {!waiting && !loading && (
                        <div className="store75-search-results">
                            {items.map((product) => (
                                <Link
                                    key={product.id}
                                    href={
                                        `/${locale}/products/`
                                        + encodeURIComponent(product.slug)
                                    }
                                    className="store75-search-result"
                                    onClick={close}
                                >
                                    <div className="store75-result-image">
                                        {product.image ? (
                                            // eslint-disable-next-line @next/next/no-img-element
                                            <img
                                                src={productImageUrl(
                                                    product.image.url
                                                )}
                                                alt={
                                                    product.image.alt
                                                    || product.name
                                                }
                                                loading="lazy"
                                            />
                                        ) : (
                                            <span>B.</span>
                                        )}
                                    </div>

                                    <div>
                                        <small>
                                            {product.brand?.name
                                                ?? "BOARDRIDERS"}
                                        </small>

                                        <strong>
                                            {product.name}
                                        </strong>

                                        <span>
                                            {formatMoney(
                                                product.price_from.amount_minor,
                                                product.price_from.currency,
                                                locale
                                            )}
                                        </span>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}

                    {query.trim() !== "" && (
                        <Link
                            href={catalogUrl75(locale, {
                                audience: searchAudience,
                                q: query.trim(),
                            })}
                            className="store75-black-button"
                            onClick={close}
                        >
                            {uk
                                ? "Усі результати пошуку"
                                : "Все результаты поиска"}
                            {" →"}
                        </Link>
                    )}

                </div>
            </dialog>
        </>
    );
}