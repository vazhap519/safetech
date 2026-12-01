"use client";

import { useSyncExternalStore } from "react";

type ErrorLocale = "ka" | "en" | "ru";

const copy: Record<
    ErrorLocale,
    {
        title: string;
        description: string;
        retry: string;
        reference: string;
    }
> = {
    ka: {
        title: "საიტის ჩატვირთვა ვერ მოხერხდა",
        description:
            "დროებითი ტექნიკური პრობლემა დაფიქსირდა. სცადეთ გვერდის ხელახლა ჩატვირთვა.",
        retry: "ხელახლა ცდა",
        reference: "კოდი",
    },
    en: {
        title: "Unable to load the site",
        description:
            "A temporary technical issue occurred. Please try reloading the page.",
        retry: "Try again",
        reference: "Reference",
    },
    ru: {
        title: "Не удалось загрузить сайт",
        description:
            "Произошла временная техническая ошибка. Попробуйте обновить страницу.",
        retry: "Повторить попытку",
        reference: "Код",
    },
};

const emptySubscribe = () => () => {};

function getLocaleFromPathname(): ErrorLocale {
    if (typeof window === "undefined") {
        return "ka";
    }

    const pathname = window.location.pathname || "/";
    if (pathname === "/en" || pathname.startsWith("/en/")) {
        return "en";
    }
    if (pathname === "/ru" || pathname.startsWith("/ru/")) {
        return "ru";
    }

    return "ka";
}

export default function GlobalError({
    error,
    reset,
}: {
    error: Error & { digest?: string };
    reset: () => void;
}) {
    const locale = useSyncExternalStore<ErrorLocale>(
        emptySubscribe,
        getLocaleFromPathname,
        () => "ka",
    );
    const text = copy[locale];
    const digest = error?.digest;
    const devMessage =
        process.env.NODE_ENV === "development" && error?.message
            ? error.message.slice(0, 500)
            : null;

    return (
        <html lang={locale}>
            <body
                style={{
                    margin: 0,
                    background: "#070b14",
                    color: "#f5f7ff",
                    fontFamily: "system-ui, sans-serif",
                }}
            >
                <main
                    style={{
                        minHeight: "100vh",
                        display: "grid",
                        placeItems: "center",
                        padding: "24px",
                    }}
                >
                    <section
                        style={{
                            width: "min(100%, 640px)",
                            border: "1px solid rgba(255,255,255,.14)",
                            borderRadius: "24px",
                            padding: "32px",
                            textAlign: "center",
                            background: "#111722",
                        }}
                    >
                        <p style={{ color: "#8fd3ff", margin: 0 }}>SafeTech</p>
                        <h1 style={{ margin: "16px 0 0", fontSize: "32px" }}>
                            {text.title}
                        </h1>
                        <p
                            style={{
                                margin: "16px auto 0",
                                maxWidth: "520px",
                                color: "#b7c0d4",
                                lineHeight: 1.6,
                            }}
                        >
                            {text.description}
                        </p>
                        {digest || devMessage ? (
                            <pre
                                style={{
                                    margin: "20px 0 0",
                                    padding: "14px",
                                    borderRadius: "12px",
                                    textAlign: "left",
                                    whiteSpace: "pre-wrap",
                                    overflowWrap: "anywhere",
                                    background: "#0a0f18",
                                    color: "#ffb4ab",
                                    fontSize: "12px",
                                    lineHeight: 1.5,
                                }}
                            >
                                {[
                                    devMessage ? `Error: ${devMessage}` : null,
                                    digest ? `${text.reference}: ${digest}` : null,
                                ]
                                    .filter(Boolean)
                                    .join("\n")}
                            </pre>
                        ) : null}
                        <button
                            onClick={reset}
                            style={{
                                marginTop: "24px",
                                border: 0,
                                borderRadius: "12px",
                                padding: "12px 22px",
                                background: "#2f6df6",
                                color: "white",
                                fontWeight: 700,
                                cursor: "pointer",
                            }}
                            type="button"
                        >
                            {text.retry}
                        </button>
                    </section>
                </main>
            </body>
        </html>
    );
}
