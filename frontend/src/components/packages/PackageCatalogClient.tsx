"use client";

import { useMemo, useState } from "react";

import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import type { Locale } from "@/lib/locales";
import type { ServicePackage } from "@/lib/service-packages";

export type PackageTier = "starter" | "standard" | "premium";

const tierStyles: Record<
    PackageTier,
    { badge: string; cardAccent: string; pillActive: string }
> = {
    starter: {
        badge: "border-emerald-400/30 bg-emerald-500/15 text-emerald-300",
        cardAccent: "border-outline-variant/30",
        pillActive:
            "border-emerald-400/50 bg-emerald-500/20 text-emerald-200",
    },
    standard: {
        badge: "border-primary/35 bg-primary/15 text-primary",
        cardAccent: "border-primary/25",
        pillActive:
            "border-primary/50 bg-primary-container text-on-primary-container",
    },
    premium: {
        badge: "border-amber-400/35 bg-amber-500/15 text-amber-300",
        cardAccent: "border-amber-400/30",
        pillActive: "border-amber-400/50 bg-amber-500/20 text-amber-200",
    },
};

const copy = {
    ka: {
        allServices: "ყველა სერვისი",
        allTiers: "ყველა დონე",
        tiers: {
            starter: "დამწყები",
            standard: "საშუალო",
            premium: "უმაღლესი",
        },
        serviceFilterLabel: "ფილტრი სერვისის მიხედვით",
        tierFilterLabel: "ფილტრი კომპლექტაციის დონის მიხედვით",
        showing: (count: number) => `ნაჩვენებია ${count} კომპლექტაცია`,
        reset: "ფილტრის გასუფთავება",
        empty: "არჩეული ფილტრით კომპლექტაცია ვერ მოიძებნა.",
        from: "დან",
        quote: "ფასი მოთხოვნით",
        request: "შეთავაზების მოთხოვნა",
        included: "შედის",
        excluded: "არ შედის",
        items: "კომპლექტაციაში შედის",
        labels: {
            installation: "მონტაჟი",
            cabling: "კაბელი",
            transport: "ტრანსპორტი",
            tax: "გადასახადი",
        },
    },
    en: {
        allServices: "All services",
        allTiers: "All tiers",
        tiers: {
            starter: "Starter",
            standard: "Standard",
            premium: "Premium",
        },
        serviceFilterLabel: "Filter by service",
        tierFilterLabel: "Filter by package tier",
        showing: (count: number) =>
            `Showing ${count} ${count === 1 ? "package" : "packages"}`,
        reset: "Reset filters",
        empty: "No packages match the selected filters.",
        from: "From",
        quote: "Price on request",
        request: "Request a quote",
        included: "Included",
        excluded: "Not included",
        items: "Package contents",
        labels: {
            installation: "Installation",
            cabling: "Cable",
            transport: "Transport",
            tax: "Tax",
        },
    },
    ru: {
        allServices: "Все услуги",
        allTiers: "Все уровни",
        tiers: {
            starter: "Стартовый",
            standard: "Стандартный",
            premium: "Премиум",
        },
        serviceFilterLabel: "Фильтр по услуге",
        tierFilterLabel: "Фильтр по уровню комплекта",
        showing: (count: number) => `Показано комплектов: ${count}`,
        reset: "Сбросить фильтры",
        empty: "По выбранным фильтрам комплекты не найдены.",
        from: "От",
        quote: "Цена по запросу",
        request: "Запросить предложение",
        included: "Включено",
        excluded: "Не включено",
        items: "Состав комплекта",
        labels: {
            installation: "Монтаж",
            cabling: "Кабель",
            transport: "Транспорт",
            tax: "Налог",
        },
    },
} as const;

function formatPackageAmount(amount: number): string {
    const rounded = Math.round(amount * 100) / 100;
    const isWhole = Math.abs(rounded - Math.trunc(rounded)) < 0.001;
    const [integerPart, decimalPart] = (
        isWhole ? String(Math.trunc(rounded)) : rounded.toFixed(2)
    ).split(".");
    const grouped = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ",");

    return decimalPart ? `${grouped}.${decimalPart}` : grouped;
}

export function inferPackageTier(pkg: ServicePackage): PackageTier {
    const slug = pkg.slug.toLowerCase();
    const title = pkg.title.toLowerCase();

    if (
        slug.includes("-premium-") ||
        slug.includes("-4k-") ||
        title.startsWith("უმაღლესი") ||
        title.startsWith("premium") ||
        title.startsWith("премиум")
    ) {
        return "premium";
    }

    if (
        slug.includes("-starter-") ||
        slug.includes("-analog-") ||
        slug === "single-door-access-control-package" ||
        title.startsWith("დამწყები") ||
        title.startsWith("ეკონომ") ||
        title.startsWith("starter") ||
        title.startsWith("economy") ||
        title.startsWith("стартовый") ||
        title.startsWith("эконом")
    ) {
        return "starter";
    }

    return "standard";
}

type PackageCatalogClientProps = {
    packages: ServicePackage[];
    locale: Locale;
    initialService?: string;
    initialTier?: string;
};

export default function PackageCatalogClient({
    packages,
    locale,
    initialService = "",
    initialTier = "",
}: PackageCatalogClientProps) {
    const text = copy[locale];

    const serviceTabs = useMemo(() => {
        const map = new Map<string, { slug: string; name: string; count: number }>();

        for (const pkg of packages) {
            const existing = map.get(pkg.service.slug);
            if (existing) {
                existing.count += 1;
            } else {
                map.set(pkg.service.slug, {
                    slug: pkg.service.slug,
                    name: pkg.service.name,
                    count: 1,
                });
            }
        }

        return Array.from(map.values());
    }, [packages]);

    const normalizedInitialService = serviceTabs.some(
        (tab) => tab.slug === initialService,
    )
        ? initialService
        : "all";
    const normalizedInitialTier: "all" | PackageTier =
        initialTier === "starter" ||
        initialTier === "standard" ||
        initialTier === "premium"
            ? initialTier
            : "all";

    const [selectedService, setSelectedService] = useState<string>(
        normalizedInitialService,
    );
    const [selectedTier, setSelectedTier] = useState<"all" | PackageTier>(
        normalizedInitialTier,
    );

    const enrichedPackages = useMemo(
        () =>
            packages.map((pkg) => ({
                pkg,
                tier: inferPackageTier(pkg),
            })),
        [packages],
    );

    const serviceScoped = useMemo(
        () =>
            selectedService === "all"
                ? enrichedPackages
                : enrichedPackages.filter(
                      ({ pkg }) => pkg.service.slug === selectedService,
                  ),
        [enrichedPackages, selectedService],
    );

    const tierCounts = useMemo(() => {
        const counts: Record<PackageTier, number> = {
            starter: 0,
            standard: 0,
            premium: 0,
        };
        for (const entry of serviceScoped) {
            counts[entry.tier] += 1;
        }
        return counts;
    }, [serviceScoped]);

    const visiblePackages = useMemo(
        () =>
            selectedTier === "all"
                ? serviceScoped
                : serviceScoped.filter(({ tier }) => tier === selectedTier),
        [serviceScoped, selectedTier],
    );

    const isFiltered = selectedService !== "all" || selectedTier !== "all";

    return (
        <section className="mt-10 sm:mt-12" aria-label={text.serviceFilterLabel}>
            {/* Service & Tier filter controls */}
            <div className="space-y-4 rounded-2xl border border-outline-variant/25 bg-surface-container/70 p-4 sm:rounded-3xl sm:p-5">
                <div
                    role="tablist"
                    aria-label={text.serviceFilterLabel}
                    className="flex flex-wrap gap-2"
                >
                    <button
                        type="button"
                        role="tab"
                        aria-selected={selectedService === "all"}
                        onClick={() => setSelectedService("all")}
                        className={`inline-flex min-h-10 items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition ${
                            selectedService === "all"
                                ? "border-primary/60 bg-primary-container text-on-primary-container shadow-sm"
                                : "border-outline-variant/30 bg-surface-container-high/70 text-on-surface-variant hover:border-primary/40 hover:text-on-surface"
                        }`}
                    >
                        <span>{text.allServices}</span>
                        <span className="rounded-md bg-black/20 px-1.5 py-0.5 text-xs">
                            {packages.length}
                        </span>
                    </button>
                    {serviceTabs.map((tab) => {
                        const active = selectedService === tab.slug;
                        return (
                            <button
                                key={tab.slug}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => setSelectedService(tab.slug)}
                                className={`inline-flex min-h-10 items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-medium transition ${
                                    active
                                        ? "border-primary/60 bg-primary-container text-on-primary-container shadow-sm"
                                        : "border-outline-variant/30 bg-surface-container-high/70 text-on-surface-variant hover:border-primary/40 hover:text-on-surface"
                                }`}
                            >
                                <span>{tab.name}</span>
                                <span className="rounded-md bg-black/20 px-1.5 py-0.5 text-xs">
                                    {tab.count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                <div className="flex flex-col gap-3 border-t border-outline-variant/20 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <div
                        role="group"
                        aria-label={text.tierFilterLabel}
                        className="flex flex-wrap gap-2"
                    >
                        <button
                            type="button"
                            aria-pressed={selectedTier === "all"}
                            onClick={() => setSelectedTier("all")}
                            className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition sm:text-sm ${
                                selectedTier === "all"
                                    ? "border-white/30 bg-white/15 text-white"
                                    : "border-outline-variant/30 bg-surface-container-low text-on-surface-variant hover:text-on-surface"
                            }`}
                        >
                            <span>{text.allTiers}</span>
                            <span className="opacity-75">({serviceScoped.length})</span>
                        </button>
                        {(["starter", "standard", "premium"] as const).map((tier) => {
                            const active = selectedTier === tier;
                            return (
                                <button
                                    key={tier}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() =>
                                        setSelectedTier(active ? "all" : tier)
                                    }
                                    className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition sm:text-sm ${
                                        active
                                            ? tierStyles[tier].pillActive
                                            : "border-outline-variant/30 bg-surface-container-low text-on-surface-variant hover:text-on-surface"
                                    }`}
                                >
                                    <span>{text.tiers[tier]}</span>
                                    <span className="opacity-75">
                                        ({tierCounts[tier]})
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex flex-wrap items-center gap-3 text-xs text-on-surface-variant sm:text-sm">
                        <span>{text.showing(visiblePackages.length)}</span>
                        {isFiltered ? (
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedService("all");
                                    setSelectedTier("all");
                                }}
                                className="font-semibold text-primary underline-offset-4 hover:underline"
                            >
                                {text.reset}
                            </button>
                        ) : null}
                    </div>
                </div>
            </div>

            {/* Package Cards Grid */}
            {visiblePackages.length === 0 ? (
                <div className="mt-8 rounded-2xl border border-outline-variant/30 bg-surface-container p-8 text-center">
                    <p className="text-on-surface-variant">{text.empty}</p>
                    <button
                        type="button"
                        onClick={() => {
                            setSelectedService("all");
                            setSelectedTier("all");
                        }}
                        className="mt-4 inline-flex min-h-11 items-center rounded-xl bg-primary-container px-5 py-2.5 text-sm font-semibold text-on-primary-container"
                    >
                        {text.reset}
                    </button>
                </div>
            ) : (
                <div className="mt-8 grid min-w-0 gap-5 lg:grid-cols-2 lg:gap-6">
                    {visiblePackages.map(({ pkg: item, tier }) => {
                        const price =
                            item.price.status === "quote" ||
                            item.price.amount === null
                                ? text.quote
                                : `${item.price.status === "from" ? `${text.from} ` : ""}${formatPackageAmount(item.price.amount)} ${item.price.currency}`;

                        return (
                            <article
                                key={item.id}
                                className={`flex min-w-0 flex-col overflow-hidden rounded-2xl border ${tierStyles[tier].cardAccent} bg-surface-container p-5 shadow-sm transition hover:border-primary/40 sm:rounded-3xl sm:p-6 md:p-8`}
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-xs font-semibold text-primary sm:text-sm">
                                        {item.service.name}
                                    </p>
                                    <span
                                        className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${tierStyles[tier].badge}`}
                                    >
                                        {text.tiers[tier]}
                                    </span>
                                </div>

                                <h2 className="mt-3 text-xl font-bold leading-snug text-on-surface sm:text-2xl">
                                    {item.title}
                                </h2>
                                <p className="mt-3 text-sm leading-7 text-on-surface-variant sm:text-base">
                                    {item.description}
                                </p>
                                <p className="mt-5 text-2xl font-bold text-on-surface">
                                    {price}
                                </p>

                                <h3 className="mt-6 text-sm font-semibold uppercase tracking-wide text-on-surface">
                                    {text.items}
                                </h3>
                                <ul className="mt-3 min-w-0 space-y-2 text-sm text-on-surface-variant">
                                    {item.items.map((part) => (
                                        <li
                                            key={part.key}
                                            className="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-3 border-b border-outline-variant/15 pb-1.5 last:border-b-0 last:pb-0"
                                        >
                                            <span className="min-w-0 break-words">
                                                {part.name}
                                                {part.brand || part.model
                                                    ? ` — ${[part.brand, part.model].filter(Boolean).join(" ")}`
                                                    : ""}
                                            </span>
                                            <strong className="shrink-0 text-on-surface">
                                                {part.quantity} {part.unit}
                                            </strong>
                                        </li>
                                    ))}
                                </ul>

                                <dl className="mt-6 grid grid-cols-2 gap-2 text-xs sm:text-sm">
                                    {(
                                        Object.keys(text.labels) as Array<
                                            keyof typeof text.labels
                                        >
                                    ).map((key) => (
                                        <div
                                            key={key}
                                            className="rounded-xl bg-surface-container-high p-3"
                                        >
                                            <dt className="text-on-surface-variant">
                                                {text.labels[key]}
                                            </dt>
                                            <dd
                                                className={
                                                    item.inclusions[key]
                                                        ? "font-semibold text-success"
                                                        : "font-semibold text-on-surface-variant"
                                                }
                                            >
                                                {item.inclusions[key]
                                                    ? text.included
                                                    : text.excluded}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>

                                <div className="mt-auto pt-7">
                                    <ConsultationTrigger
                                        className="min-h-12 w-full rounded-xl bg-primary-container px-6 py-3 font-semibold text-on-primary-container transition hover:brightness-110"
                                        prefill={{
                                            serviceSlug: item.service.slug,
                                            servicePackageSlug: item.slug,
                                            message: `${text.request}: ${item.title}`,
                                        }}
                                    >
                                        {text.request}
                                    </ConsultationTrigger>
                                </div>
                            </article>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
