"use client";

import Image from "next/image";
import Link from "next/link";
import { useEffect, useState } from "react";

import { useCartCount } from "@/lib/cart";
import HeaderSearch75 from "./HeaderSearch75";

import type {
    CatalogAudience752,
    CatalogCategory75,
    Locale,
} from "@/lib/catalog";

import {
    catalogUrl75,
    orderedCategories75,
} from "@/lib/catalog75";

import {
    AUDIENCE_COOKIE_752,
    storefrontHome752,
    storefrontCategory752,
    storefrontBrands752,
} from "@/lib/storefront752";

type IconName =
    | "user"
    | "heart"
    | "cart"
    | "search"
    | "menu"
    | "close";

function Icon({
                  name,
                  className = "h-6 w-6",
              }: {
    name: IconName;
    className?: string;
}) {
    const paths = {
        user: (
            <>
                <circle cx="12" cy="8" r="4" />
                <path d="M4 21v-2a8 8 0 0 1 16 0v2" />
            </>
        ),

        heart: (
            <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z" />
        ),

        cart: (
            <>
                <path d="M3 4h2l2.2 11h11.6L21 7H6" />
                <circle cx="9" cy="20" r="1" />
                <circle cx="18" cy="20" r="1" />
            </>
        ),

        search: (
            <>
                <circle cx="10.8" cy="10.8" r="7" />
                <path d="m16 16 5 5" />
            </>
        ),

        menu: (
            <path d="M3 6h18M3 12h18M3 18h18" />
        ),

        close: (
            <path d="M5 5l14 14M19 5 5 19" />
        ),
    };

    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.7"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            className={className}
        >
            {paths[name]}
        </svg>
    );
}

function ComingSoon({
                        icon,
                        label,
                        compact = false,
                        badge = 0,
                    }: {
    icon: IconName;
    label: string;
    compact?: boolean;
    badge?: number;
}) {
    return (
        <button
            type="button"
            disabled
            title={`${label} — скоро`}
            aria-label={`${label} — скоро`}
            className="relative flex min-w-[52px] cursor-not-allowed flex-col items-center justify-center gap-1 opacity-60"
        >
            <Icon
                name={icon}
                className="h-[23px] w-[23px]"
            />

            {badge > 0 && (
                <span className="absolute -right-1 -top-2 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">
                    {badge > 99 ? "99+" : badge}
                </span>
            )}

            {!compact && (
                <span className="text-[10px] leading-3">
                    {label}
                </span>
            )}
        </button>
    );
}

function saveAudience752(slug: string) {
    document.cookie =
        `${AUDIENCE_COOKIE_752}=${encodeURIComponent(slug)}`
        + "; Path=/"
        + "; Max-Age=31536000"
        + "; SameSite=Lax"
        + (
            window.location.protocol === "https:"
                ? "; Secure"
                : ""
        );
}

type Props = {
    locale: Locale;
    audience?: string;
    audiences: CatalogAudience752[];
    categories: CatalogCategory75[];
    rememberAudience?: boolean;
};

type NavigationItem = {
    key: string;
    label: string;
    href: string;
    sale: boolean;
    children?: CatalogCategory75[];
};

export default function SiteHeader({
                                       locale,
                                       audience = "all",
                                       audiences,
                                       categories,
                                       rememberAudience = false,
                                   }: Props) {
    const ru = locale === "ru";

    const cartCount = useCartCount();

    const [menuOpen, setMenuOpen] =
        useState(false);

    const homeHref =
        storefrontHome752(locale, audience);

    const allCategories =
        orderedCategories75(categories);

    // ==================================================
    // PUBLIC AUDIENCES
    // ==================================================

    const tabs = [
        ...audiences.filter(
            (item) => item.slug !== "all"
        ),

        {
            id: 0,
            slug: "all",
            name: ru
                ? "Для всех"
                : "Для всіх",
            sort_order: 999999,
        },
    ];

    // ==================================================
    // CATEGORY TREE
    // ==================================================

    function descendants(
        categoryId: number
    ): CatalogCategory75[] {
        const index = allCategories.findIndex(
            (item) => item.id === categoryId
        );

        if (index < 0) {
            return [];
        }

        const result: CatalogCategory75[] = [];

        for (
            let i = index + 1;
            i < allCategories.length;
            i++
        ) {
            if (allCategories[i].depth === 0) {
                break;
            }

            result.push(allCategories[i]);
        }

        return result;
    }

    // ==================================================
    // STOREFRONT NAVIGATION
    // ==================================================

    const navigation: NavigationItem[] = [
        {
            key: "new",

            label: "Новинки",

            href: catalogUrl75(locale, {
                audience,
                sort: "newest",
            }),

            sale: false,
        },

        ...allCategories
            .filter(
                (item) => item.parent_id === null
            )
            .map((item) => ({
                key: `category-${item.id}`,

                label: item.name,

                href: storefrontCategory752(
                    locale,
                    audience,
                    item.slug,
                ),

                sale: false,

                children: descendants(item.id),
            })),

        {
            key: "brands",

            label: ru
                ? "Бренды"
                : "Бренди",

            href: storefrontBrands752(
                locale,
                audience,
            ),

            sale: false,
        },

        {
            key: "sale",

            label: ru
                ? "Распродажа"
                : "Розпродаж",

            href: catalogUrl75(locale, {
                audience,
                sale: true,
            }),

            sale: true,
        },
    ];

    // ==================================================
    // REMEMBER ACTIVE AUDIENCE
    // ==================================================

    useEffect(() => {
        if (!rememberAudience) {
            return;
        }

        const available =
            audience === "all"
            || audiences.some(
                (item) => item.slug === audience
            );

        if (available) {
            saveAudience752(audience);
        }

    }, [
        audience,
        audiences,
        rememberAudience,
    ]);

    // ==================================================
    // MOBILE MENU
    // ==================================================

    useEffect(() => {
        if (!menuOpen) {
            return;
        }

        const original =
            document.body.style.overflow;

        document.body.style.overflow = "hidden";

        function closeOnEscape(
            event: KeyboardEvent
        ) {
            if (event.key === "Escape") {
                setMenuOpen(false);
            }
        }

        document.addEventListener(
            "keydown",
            closeOnEscape,
        );

        return () => {
            document.body.style.overflow =
                original;

            document.removeEventListener(
                "keydown",
                closeOnEscape,
            );
        };

    }, [menuOpen]);

    // ==================================================
    // AUDIENCE TABS
    // ==================================================

    const audienceTabs = (
        <>
            {tabs.map((item) => (
                <Link
                    key={item.slug}

                    href={storefrontHome752(
                        locale,
                        item.slug,
                    )}

                    aria-current={
                        audience === item.slug
                            ? "true"
                            : undefined
                    }

                    onClick={() => {
                        saveAudience752(item.slug);
                        setMenuOpen(false);
                    }}

                    className={
                        "shrink-0 whitespace-nowrap "
                        + "border-b-2 px-1 py-2 text-sm "
                        + "font-medium transition-colors "
                        + (
                            audience === item.slug
                                ? "border-black text-black"
                                : "border-transparent text-[#828B8D] hover:text-black"
                        )
                    }
                >
                    {item.name}
                </Link>
            ))}
        </>
    );

    // ==================================================
    // DESKTOP AND MOBILE NAVIGATION
    // ==================================================

    function renderNavigation(
        mobile: boolean
    ) {
        return navigation.map((item) => {
            const style =
                "whitespace-nowrap text-[14px] "
                + "font-medium hover:underline "
                + (
                    item.sale
                        ? "text-[#EB5757]"
                        : "text-black"
                );

            if (!item.children?.length) {
                return (
                    <Link
                        key={item.key}

                        href={item.href}

                        onClick={() =>
                            setMenuOpen(false)
                        }

                        className={
                            style
                            + (
                                mobile
                                    ? " flex min-h-12 items-center border-b border-neutral-100"
                                    : " py-4"
                            )
                        }
                    >
                        {item.label}
                    </Link>
                );
            }

            return (
                <details
                    key={item.key}

                    className={
                        mobile
                            ? "border-b border-neutral-100"
                            : "relative"
                    }
                >
                    <summary
                        className={
                            style
                            + " flex cursor-pointer list-none"
                            + " items-center gap-2 py-4"
                        }
                    >
                        {item.label}

                        <span
                            aria-hidden="true"
                            className="text-xs"
                        >
                            ▾
                        </span>
                    </summary>

                    <div
                        className={
                            mobile
                                ? "pb-4 pl-3"
                                : "absolute left-0 top-full z-50 max-h-[65vh] min-w-[250px] overflow-y-auto border border-neutral-200 bg-white p-5 shadow-xl"
                        }
                    >
                        <Link
                            href={item.href}

                            onClick={(event) => {
                                event.currentTarget
                                    .closest("details")
                                    ?.removeAttribute("open");

                                setMenuOpen(false);
                            }}

                            className="mb-3 block font-semibold underline"
                        >
                            {ru
                                ? "Все товары раздела"
                                : "Усі товари розділу"}
                        </Link>

                        {item.children.map(
                            (category) => (
                                <Link
                                    key={category.id}

                                    href={storefrontCategory752(
                                        locale,
                                        audience,
                                        category.slug,
                                    )}

                                    onClick={(event) => {
                                        event.currentTarget
                                            .closest("details")
                                            ?.removeAttribute("open");

                                        setMenuOpen(false);
                                    }}

                                    className="block py-2 text-sm hover:underline"

                                    style={{
                                        paddingLeft:
                                            Math.max(
                                                0,
                                                Math.min(
                                                    category.depth - 1,
                                                    8,
                                                )
                                            ) * 14,
                                    }}
                                >
                                    {category.name}
                                </Link>
                            )
                        )}
                    </div>
                </details>
            );
        });
    }

    // ==================================================
    // HEADER
    // ==================================================

    return (
        <header className="relative z-40 w-full bg-white text-black">

            {/* ==========================================
                DESKTOP TOP INFORMATION BAR
                ========================================== */}

            <div className="hidden h-[50px] bg-black text-white xl:block">

                <div className="mx-auto flex h-full max-w-[1360px] items-center justify-between gap-4 px-5 text-[12px]">

                    <div className="flex items-center gap-10">

                        <span>
                            {ru
                                ? "Регион доставки: Украина"
                                : "Регіон доставки: Україна"}
                        </span>

                        <span className="text-white/80">
                            {ru
                                ? "Магазины · Помощь · Блог"
                                : "Магазини · Допомога · Блог"}
                        </span>

                    </div>

                    <span className="text-white/80">
                        {ru
                            ? "Информация о доставке и возврате"
                            : "Інформація про доставку та повернення"}
                    </span>

                </div>

            </div>

            {/* ==========================================
                DESKTOP MAIN HEADER
                ========================================== */}

            <div className="relative mx-auto hidden h-[94px] max-w-[1360px] items-center justify-between px-5 xl:flex">

                {/* AUDIENCES */}

                <div className="flex min-w-0 max-w-[34%] items-center gap-5 overflow-x-auto">
                    {audienceTabs}
                </div>

                {/* LOGOTYPE */}

                <Link
                    href={homeHref}
                    aria-label="BOARDRIDERS — каталог"
                    className="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2"
                >
                    <Image
                        src="/brand/boardriders-logo.png"
                        alt="BOARDRIDERS"
                        width={243}
                        height={50}
                        loading="eager"
                        className="h-[50px] w-[243px] object-contain"
                    />
                </Link>

                {/* HEADER ACTIONS */}

                <div className="flex items-center gap-4">

                    <ComingSoon
                        icon="user"
                        label={
                            ru ? "Войти" : "Увійти"
                        }
                    />

                    <ComingSoon
                        icon="heart"
                        label={
                            ru
                                ? "Избранное"
                                : "Обране"
                        }
                    />

                    {/* CART */}

                    <Link
                        href={`/${locale}/cart`}

                        aria-label={
                            ru ? "Корзина" : "Кошик"
                        }

                        className="relative flex min-w-[52px] flex-col items-center justify-center gap-1 transition-colors hover:text-[#EB5757]"
                    >
                        <Icon
                            name="cart"
                            className="h-[23px] w-[23px]"
                        />

                        {cartCount > 0 && (
                            <span className="absolute -right-1 -top-2 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-[#EB5757] px-1 text-[10px] font-bold text-white">

                                {cartCount > 99
                                    ? "99+"
                                    : cartCount}

                            </span>
                        )}

                        <span className="text-[10px] leading-3">
                            {ru
                                ? "Корзина"
                                : "Кошик"}
                        </span>

                    </Link>

                    {/* BLOCK 75.3 — GLOBAL SEARCH */}

                    <HeaderSearch75
                        locale={locale}
                        audiences={audiences}
                    />

                </div>

            </div>

            {/* ==========================================
                DESKTOP CATEGORY NAVIGATION
                ========================================== */}

            <nav
                aria-label={
                    ru
                        ? "Категории товаров"
                        : "Категорії товарів"
                }

                className="hidden min-h-[60px] bg-[#F9F9F9] xl:block"
            >
                <div className="store75-header-nav mx-auto flex min-h-[60px] max-w-[1360px] flex-wrap items-center justify-between gap-x-5 px-5">

                    {renderNavigation(false)}

                </div>
            </nav>

            {/* ==========================================
                MOBILE MAIN HEADER
                ========================================== */}

            <div className="flex h-[70px] items-center justify-between border-b border-[#CED4D7] px-4 xl:hidden">

                {/* MOBILE MENU BUTTON */}

                <button
                    type="button"

                    onClick={() =>
                        setMenuOpen(true)
                    }

                    aria-label={
                        ru
                            ? "Открыть меню"
                            : "Відкрити меню"
                    }

                    aria-expanded={menuOpen}

                    aria-controls="boardriders-mobile-menu"

                    className="p-2"
                >
                    <Icon name="menu" />
                </button>

                {/* MOBILE LOGOTYPE */}

                <Link
                    href={homeHref}
                    aria-label="BOARDRIDERS — головна"
                >
                    <Image
                        src="/brand/boardriders-logo.png"
                        alt="BOARDRIDERS"
                        width={181}
                        height={38}
                        priority
                        className="h-[38px] w-[181px] object-contain"
                    />
                </Link>

                {/* MOBILE CART */}

                <Link
                    href={`/${locale}/cart`}

                    aria-label={
                        ru
                            ? "Корзина"
                            : "Кошик"
                    }

                    className="relative flex min-w-[44px] items-center justify-center p-2 transition-colors hover:text-[#EB5757]"
                >
                    <Icon
                        name="cart"
                        className="h-[23px] w-[23px]"
                    />

                    {cartCount > 0 && (
                        <span className="absolute -right-1 -top-1 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-[#EB5757] px-1 text-[10px] font-bold text-white">

                            {cartCount > 99
                                ? "99+"
                                : cartCount}

                        </span>
                    )}

                </Link>

            </div>

            {/* ==========================================
                MOBILE AUDIENCES AND GLOBAL SEARCH
                ========================================== */}

            <div className="flex h-[45px] items-center justify-around gap-2 bg-[#F9F9F9] px-2 xl:hidden">

                <div className="flex min-w-0 flex-1 items-center gap-3 overflow-x-auto">

                    {audienceTabs}

                </div>

                {/* BLOCK 75.3 — MOBILE GLOBAL SEARCH */}

                <HeaderSearch75
                    locale={locale}
                    audiences={audiences}
                    compact
                />

            </div>

            {/* ==========================================
                MOBILE FULLSCREEN MENU
                ========================================== */}

            {menuOpen && (
                <div
                    id="boardriders-mobile-menu"

                    role="dialog"

                    aria-modal="true"

                    aria-label={
                        ru
                            ? "Меню магазина"
                            : "Меню магазину"
                    }

                    className="fixed inset-0 z-[70] overflow-y-auto bg-white xl:hidden"
                >

                    {/* MOBILE MENU HEADER */}

                    <div className="flex h-[70px] items-center justify-between border-b border-[#CED4D7] px-5">

                        <Image
                            src="/brand/boardriders-logo.png"
                            alt="BOARDRIDERS"
                            width={181}
                            height={38}
                            className="h-[38px] w-[181px] object-contain"
                        />

                        <button
                            type="button"

                            aria-label={
                                ru
                                    ? "Закрыть меню"
                                    : "Закрити меню"
                            }

                            onClick={() =>
                                setMenuOpen(false)
                            }

                            className="p-2"
                        >
                            <Icon name="close" />
                        </button>

                    </div>

                    {/* MOBILE MENU AUDIENCES */}

                    <div className="flex items-center gap-5 overflow-x-auto border-b border-[#CED4D7] px-4 py-5">

                        {audienceTabs}

                    </div>

                    {/* MOBILE MENU CATEGORIES */}

                    <nav
                        aria-label={
                            ru
                                ? "Категории"
                                : "Категорії"
                        }

                        className="px-5 py-3"
                    >
                        {renderNavigation(true)}

                        {/* LANGUAGE SWITCHER */}

                        <div className="mt-7 flex gap-5 text-sm">

                            <Link
                                onClick={() =>
                                    setMenuOpen(false)
                                }

                                href={storefrontHome752(
                                    "uk",
                                    audience,
                                )}

                                className={
                                    !ru
                                        ? "font-bold underline"
                                        : "text-[#828B8D]"
                                }
                            >
                                Українська
                            </Link>

                            <Link
                                onClick={() =>
                                    setMenuOpen(false)
                                }

                                href={storefrontHome752(
                                    "ru",
                                    audience,
                                )}

                                className={
                                    ru
                                        ? "font-bold underline"
                                        : "text-[#828B8D]"
                                }
                            >
                                Русский
                            </Link>

                        </div>

                        <p className="mt-8 text-xs text-[#828B8D]">
                            {ru
                                ? "Регион доставки: Украина"
                                : "Регіон доставки: Україна"}
                        </p>

                    </nav>

                </div>
            )}

        </header>
    );
}