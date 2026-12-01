"use client";

import { useEffect, useRef } from "react";
import type { Locale } from "@/lib/catalog";

type Props = {
    locale: Locale;
    value: string;
    applied: string;
    onChange: (value: string) => void;
    onSearch: (value: string) => void;
    placeholder?: string;
    autoFocus?: boolean;
};

export default function StoreSearch75({
                                          locale,
                                          value,
                                          applied,
                                          onChange,
                                          onSearch,
                                          placeholder,
                                          autoFocus = false,
                                      }: Props) {
    const uk = locale === "uk";

    const inputRef =
        useRef<HTMLInputElement>(null);

    const searchRef = useRef(onSearch);

    useEffect(() => {
        searchRef.current = onSearch;
    }, [onSearch]);

    useEffect(() => {
        const next = value.trim();

        if (next === applied) return;

        const timer = window.setTimeout(() => {
            searchRef.current(next);
        }, next === "" ? 0 : 400);

        return () => {
            window.clearTimeout(timer);
        };
    }, [value, applied]);

    function clear() {
        onChange("");
        onSearch("");

        inputRef.current?.focus();
    }

    const label = placeholder ?? (
        uk
            ? "Назва товару, бренд або SKU"
            : "Название товара, бренд или SKU"
    );

    return (
        <div className="store75-search">

            <svg
                className="store75-search-icon"
                width="21"
                height="21"
                viewBox="0 0 24 24"
                stroke="currentColor"
                strokeWidth="1.7"
                fill="none"
                aria-hidden="true"
            >
                <circle cx="10.5" cy="10.5" r="7"/>
                <path d="m16 16 5 5"/>
            </svg>

            <input
                ref={inputRef}
                type="search"
                value={value}
                maxLength={100}
                autoFocus={autoFocus}
                autoComplete="off"
                spellCheck={false}
                placeholder={label}
                aria-label={label}
                onChange={(event) => {
                    const next = event.target.value;

                    onChange(next);

                    if (!next.trim()) {
                        onSearch("");
                    }
                }}
                onKeyDown={(event) => {
                    if (event.nativeEvent.isComposing) {
                        return;
                    }

                    if (event.key === "Enter") {
                        event.preventDefault();
                        onSearch(value.trim());
                    }

                    if (
                        event.key === "Escape"
                        && value !== ""
                    ) {
                        event.preventDefault();
                        event.stopPropagation();
                        clear();
                    }
                }}
            />

            {value !== "" && (
                <button
                    type="button"
                    className="store75-clear"
                    aria-label={
                        uk ? "Очистити пошук" : "Очистить поиск"
                    }
                    onClick={clear}
                >
                    <svg
                        width="19"
                        height="19"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        strokeWidth="1.8"
                        strokeLinecap="round"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path d="M6 6l12 12M18 6 6 18"/>
                    </svg>
                </button>
            )}

        </div>
    );
}