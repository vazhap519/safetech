"use client";

import { useEffect } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";

const copy = {
    ka: {
        title: "გვერდის ჩატვირთვა ვერ მოხერხდა",
        description:
            "სცადეთ ხელახლა. თუ პრობლემა გაგრძელდება, დაბრუნდით მთავარ გვერდზე და მოგვიანებით სცადეთ.",
        retry: "ხელახლა ცდა",
        home: "მთავარ გვერდზე დაბრუნება",
        homeHref: "/",
    },
    en: {
        title: "Unable to load this page",
        description:
            "Please try again. If the issue persists, return to the homepage and try later.",
        retry: "Try again",
        home: "Back to homepage",
        homeHref: "/en",
    },
    ru: {
        title: "Не удалось загрузить страницу",
        description:
            "Попробуйте ещё раз. Если проблема сохраняется, вернитесь на главную страницу и повторите позже.",
        retry: "Повторить попытку",
        home: "На главную",
        homeHref: "/ru",
    },
} as const;

export default function ErrorPage({
    error,
    reset,
}: {
    error: Error & { digest?: string };
    reset: () => void;
}) {
    const pathname = usePathname() || "/";
    const locale =
        pathname === "/en" || pathname.startsWith("/en/")
            ? "en"
            : pathname === "/ru" || pathname.startsWith("/ru/")
              ? "ru"
              : "ka";
    const text = copy[locale];

    useEffect(() => {
        console.error(error);
    }, [error]);

    return (
        <section className="flex min-h-[70svh] items-center justify-center px-5 py-24 sm:px-6 lg:px-8">
            <div className="w-full max-w-2xl rounded-3xl border border-outline-variant/30 bg-surface-container p-6 text-center shadow-2xl sm:p-10">
                <p className="font-mono-sm uppercase tracking-widest text-secondary">
                    SafeTech
                </p>
                <h1 className="mt-4 text-3xl font-semibold text-white sm:text-4xl">
                    {text.title}
                </h1>
                <p className="mx-auto mt-4 max-w-xl leading-relaxed text-on-surface-variant">
                    {text.description}
                </p>
                <div className="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <button
                        className="rounded-xl bg-primary-container px-6 py-3 font-semibold text-on-primary-container transition hover:brightness-110"
                        onClick={reset}
                        type="button"
                    >
                        {text.retry}
                    </button>
                    <Link
                        className="rounded-xl border border-outline-variant/40 px-6 py-3 font-semibold text-on-surface transition hover:bg-surface-container-high"
                        href={text.homeHref}
                    >
                        {text.home}
                    </Link>
                </div>
            </div>
        </section>
    );
}
