"use client";

import Link from "next/link";
import { useParams } from "next/navigation";

export default function CatalogError({
                                         reset,
                                     }: {
    error: Error & {
        digest?: string;
    };

    reset: () => void;
}) {
    const params = useParams();

    const locale =
        params.locale === "ru"
            ? "ru"
            : "uk";

    const uk = locale === "uk";

    return (
        <main className="store75-container py-12">

            <div className="store75-empty">

                <h1 className="text-2xl font-bold">
                    {uk
                        ? "Каталог тимчасово недоступний"
                        : "Каталог временно недоступен"}
                </h1>

                <p>
                    {uk
                        ? "Спробуйте оновити сторінку."
                        : "Попробуйте обновить страницу."}
                </p>

                <button
                    type="button"
                    className="store75-black-button"
                    onClick={reset}
                >
                    {uk
                        ? "Спробувати ще раз"
                        : "Попробовать ещё раз"}
                </button>

                <Link
                    href={`/${locale}`}
                    className="text-sm underline"
                >
                    {uk
                        ? "На головну"
                        : "На главную"}
                </Link>

            </div>

        </main>
    );
}