"use client";

import { useEffect, useMemo, useState } from "react";

import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import { ProductPhoto } from "@/components/packages/Equipment";
import LocalizedLink from "@/components/ui/LocalizedLink";
import Image from "@/components/ui/Image";
import SocialIcon from "@/components/ui/SocialIcon";
import { trackEvent } from "@/lib/analytics";
import type { Locale } from "@/lib/locales";
import type { ServicePackage } from "@/lib/service-packages";
import { toPhoneHref } from "@/lib/contact-links";
import { buildWhatsAppUrl } from "@/lib/whatsapp";

export type PackageTier = "starter" | "standard" | "premium";

const tierStyles: Record<
    PackageTier,
    { badge: string; cardAccent: string; pillActive: string }
> = {
    starter: {
        badge: "border-emerald-400/30 bg-emerald-500/15 text-success",
        cardAccent: "border-outline-variant/30",
        pillActive:
            "border-emerald-400/50 bg-emerald-500/20 text-on-surface",
    },
    standard: {
        badge: "border-primary/35 bg-primary/15 text-primary",
        cardAccent: "border-primary/25",
        pillActive:
            "border-primary/50 bg-primary-container text-on-primary-container",
    },
    premium: {
        badge: "border-amber-400/35 bg-amber-500/15 text-on-surface",
        cardAccent: "border-amber-400/30",
        pillActive: "border-amber-400/50 bg-amber-500/20 text-on-surface",
    },
};

const copy = {
    ka: {
        allServices: "ყველა სერვისი",
        allTiers: "ყველა დონე",
        pricedOnly: "ფასით",
        promoOnly: "აქცია",
        modeFilterLabel: "ფასის ჩვენების რეჟიმი",
        modeWithInstall: "აპარატურა + მონტაჟი",
        modeEquipmentOnly: "მხოლოდ აპარატურა",
        tiers: {
            starter: "დამწყები",
            standard: "საშუალო",
            premium: "უმაღლესი",
        },
        serviceFilterLabel: "ფილტრი სერვისის მიხედვით",
        tierFilterLabel: "ფილტრი კომპლექტაციის დონის მიხედვით",
        showing: (count: number) => `ნაპოვნია ${count} შედეგი`,
        reset: "ფილტრის გასუფთავება",
        empty: "არჩეული ფილტრით კომპლექტაცია ვერ მოიძებნა.",
        from: "დან",
        quote: "ფასი მოთხოვნით",
        onRequestShort: "მოთხოვნით",
        equipmentSubtotalLabel: "აპარატურა (წინასწარი ჯამი)",
        equipmentPlusLaborNote: "+ მონტაჟი და დამატებითი პოზიციები შეთავაზებით",
        equipmentOnlyNote: "ინსტალაცია ამ ფასში არ შედის!",
        readyKitBadge: "მზა კომპლექტი · ფასი დადასტურებულია",
        breakdownSubtotal: "დათვლილი კომპონენტების ჯამი",
        request: "შეთავაზების მოთხოვნა",
        whatsappOrder: "WhatsApp-ით შეკვეთა",
        pdfQuote: "შეთავაზება PDF-ად",
        whatsappGreeting: "გამარჯობა, მსურს შემდეგი კომპლექტაციის შეკვეთა/დაზუსტება:",
        whatsappServiceLabel: "სერვისი",
        whatsappModeLabel: "ფორმატი",
        whatsappPriceLabel: "ფასი",
        whatsappItemsLabel: "შემადგენლობა",
        included: "შედის",
        excluded: "არ შედის",
        items: "კომპლექტაციის შემადგენლობა და ფასები",
        warrantyLabel: "გარანტია",
        availabilityLabel: "ხელმისაწვდომობა",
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
        pricedOnly: "With price",
        promoOnly: "Promo",
        modeFilterLabel: "Pricing scope",
        modeWithInstall: "Equipment + Installation",
        modeEquipmentOnly: "Equipment only",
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
        onRequestShort: "on request",
        equipmentSubtotalLabel: "Equipment subtotal",
        equipmentPlusLaborNote: "+ installation & remaining items by quote",
        equipmentOnlyNote: "Installation is not included in this price!",
        readyKitBadge: "Ready kit · Verified price",
        breakdownSubtotal: "Priced components subtotal",
        request: "Request a quote",
        whatsappOrder: "Order on WhatsApp",
        pdfQuote: "Download PDF quote",
        whatsappGreeting: "Hello, I would like to order / confirm the following package:",
        whatsappServiceLabel: "Service",
        whatsappModeLabel: "Scope",
        whatsappPriceLabel: "Price",
        whatsappItemsLabel: "Contents",
        included: "Included",
        excluded: "Not included",
        items: "Package contents & price breakdown",
        warrantyLabel: "Warranty",
        availabilityLabel: "Availability",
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
        pricedOnly: "С ценой",
        promoOnly: "Акции",
        modeFilterLabel: "Формат расчёта",
        modeWithInstall: "Оборудование + монтаж",
        modeEquipmentOnly: "Только оборудование",
        tiers: {
            starter: "Стартовый",
            standard: "Стандартный",
            premium: "Премиум",
        },
        serviceFilterLabel: "Фильтр по услуге",
        tierFilterLabel: "Фильтр по уровню комплекта",
        showing: (count: number) => `Найдено: ${count}`,
        reset: "Сбросить фильтры",
        empty: "По выбранным фильтрам комплекты не найдены.",
        from: "От",
        quote: "Цена по запросу",
        onRequestShort: "по запросу",
        equipmentSubtotalLabel: "Оборудование (предварительно)",
        equipmentPlusLaborNote: "+ монтаж и доп. позиции по смете",
        equipmentOnlyNote: "Монтаж в эту цену не входит!",
        readyKitBadge: "Готовый комплект · Цена подтверждена",
        breakdownSubtotal: "Сумма рассчитанных позиций",
        request: "Запросить предложение",
        whatsappOrder: "Заказать в WhatsApp",
        pdfQuote: "Скачать предложение PDF",
        whatsappGreeting: "Здравствуйте, хочу заказать / уточнить следующий комплект:",
        whatsappServiceLabel: "Услуга",
        whatsappModeLabel: "Формат",
        whatsappPriceLabel: "Цена",
        whatsappItemsLabel: "Состав",
        included: "Включено",
        excluded: "Не включено",
        items: "Состав комплекта и детализация цен",
        warrantyLabel: "Гарантия",
        availabilityLabel: "Наличие",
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

function summarizePackagePricing(
    pkg: ServicePackage,
    includeInstallation: boolean,
) {
    const hasLaborItems =
        pkg.price.hasLaborItems ??
        pkg.items.some((part) => part.category === "labor");
    const visibleItems = includeInstallation
        ? pkg.items
        : pkg.items.filter((part) => part.category !== "labor");

    let pricedItemsSubtotal = 0;
    let pricedItemsCount = 0;
    let unpricedItemsCount = 0;

    for (const part of visibleItems) {
        if (typeof part.lineTotal === "number" && part.lineTotal > 0) {
            pricedItemsSubtotal += part.lineTotal;
            pricedItemsCount += 1;
        } else {
            unpricedItemsCount += 1;
        }
    }

    pricedItemsSubtotal = Math.round(pricedItemsSubtotal * 100) / 100;

    let hasFullPrice =
        pkg.price.status !== "quote" && pkg.price.amount !== null;
    let activeAmount = hasFullPrice ? pkg.price.amount : null;
    let compareAtAmount =
        hasFullPrice &&
        typeof pkg.price.compareAtAmount === "number" &&
        activeAmount !== null &&
        pkg.price.compareAtAmount > activeAmount
            ? pkg.price.compareAtAmount
            : null;
    let discountPercent = pkg.price.discountPercent ?? null;

    if (!includeInstallation && hasLaborItems) {
        if (
            pkg.price.equipmentComplete &&
            typeof pkg.price.equipmentAmount === "number" &&
            pkg.price.equipmentAmount > 0
        ) {
            hasFullPrice = true;
            activeAmount = pkg.price.equipmentAmount;
        } else if (
            visibleItems.length > 0 &&
            unpricedItemsCount === 0 &&
            pricedItemsSubtotal > 0
        ) {
            hasFullPrice = true;
            activeAmount = pricedItemsSubtotal;
        } else {
            hasFullPrice = false;
            activeAmount = null;
        }

        compareAtAmount = null;
        discountPercent = null;
    }

    const promoBadge = pkg.price.promoBadge?.trim() || null;
    const hasPromo =
        (typeof pkg.price.discountPercent === "number" &&
            pkg.price.discountPercent > 0) ||
        Boolean(promoBadge);

    return {
        visibleItems,
        hasLaborItems,
        hasFullPrice,
        activeAmount,
        compareAtAmount,
        discountPercent,
        promoBadge,
        hasPromo,
        pricedItemsSubtotal,
        pricedItemsCount,
        unpricedItemsCount,
    };
}

function buildPackageWhatsAppMessage(
    pkg: ServicePackage,
    locale: Locale,
    priceSummary: string,
    modeLabel: string,
    items: ServicePackage["items"],
): string {
    const text = copy[locale];
    const topItems = items
        .slice(0, 4)
        .map((part) => {
            const label = [part.brand, part.model].filter(Boolean).join(" ");
            return `• ${part.name}${label ? ` (${label})` : ""} × ${part.quantity} ${part.unit}`;
        })
        .join("\n");

    const lines = [
        text.whatsappGreeting,
        pkg.title,
        `${text.whatsappServiceLabel}: ${pkg.service.name}`,
        `${text.whatsappModeLabel}: ${modeLabel}`,
        `${text.whatsappPriceLabel}: ${priceSummary}`,
    ];

    if (topItems) {
        lines.push(`${text.whatsappItemsLabel}:\n${topItems}`);
    }

    return lines.join("\n");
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

const catalogLabels = {
    ka: ["მოძებნეთ პროდუქტი", "მოდელი, კოდი ან დასახელება", "დალაგება", "საწყისი რიგი", "ჯერ იაფი", "ჯერ ძვირი", "ბმულის კოპირება", "ბმული დაკოპირდა", "გახსენით ბმული"],
    en: ["Find a product", "Model, code or name", "Sort by", "Default order", "Lowest price first", "Highest price first", "Copy link", "Link copied", "Open link"],
    ru: ["Поиск товара", "Модель, код или название", "Сортировка", "По умолчанию", "Сначала дешевле", "Сначала дороже", "Копировать ссылку", "Ссылка скопирована", "Открыть ссылку"],
};

function searchable(value: string) {
    return value.normalize("NFKC").toLowerCase().replace(/[^\p{L}\p{N}]/gu, "");
}

type PackageCatalogClientProps = {
    examples?: Record<string, { image:string; title:string; slug:string } | null>;
    packages: ServicePackage[];
    locale: Locale;
    initialService?: string;
    initialTier?: string;
    whatsappPhone?: string;
    phone?: string;
};

export default function PackageCatalogClient({
    packages,
    examples = {},
    locale,
    initialService = "",
    initialTier = "",
    whatsappPhone = "",
    phone = "",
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
    const labels = catalogLabels[locale];
    const [query, setQuery] = useState("");
    const [order, setOrder] = useState("default");
    const [copied, setCopied] = useState("");
    const [manualLink, setManualLink] = useState("");
    const itemPath = (slug: string) => (locale === "ka" ? "" : "/" + locale) + "/packages/" + encodeURIComponent(slug);

    async function copyLink(slug: string) {
        setManualLink("");
        setCopied("");
        try {
            await navigator.clipboard.writeText(new URL(itemPath(slug), window.location.origin).href);
            setCopied(slug);
            trackEvent("equipment_share",{package_slug:slug});
        } catch {
            setManualLink(slug);
        }
    }

    const [pricedOnly, setPricedOnly] = useState(false);
    const [promoOnly, setPromoOnly] = useState(false);
    const [includeInstallation, setIncludeInstallation] = useState(false);

    const enrichedPackages = useMemo(
        () =>
            packages.map((pkg) => ({
                pkg,
                tier: inferPackageTier(pkg),
                pricing: summarizePackagePricing(pkg, includeInstallation),
                index: searchable([
                    pkg.title, pkg.slug, pkg.description, pkg.service.name,
                    ...pkg.items.flatMap(part => [part.key, part.name, part.brand, part.model]),
                ].join(" ")),
            })),
        [packages, includeInstallation],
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

    const pricedCountInScope = useMemo(
        () =>
            serviceScoped.filter(({ pricing }) => pricing.hasFullPrice).length,
        [serviceScoped],
    );

    const promoCountInScope = useMemo(
        () => serviceScoped.filter(({ pricing }) => pricing.hasPromo).length,
        [serviceScoped],
    );

    const visiblePackages = useMemo(() => {
        const tierFiltered =
            selectedTier === "all"
                ? serviceScoped
                : serviceScoped.filter(({ tier }) => tier === selectedTier);

        const pricedFiltered = pricedOnly
            ? tierFiltered.filter(({ pricing }) => pricing.hasFullPrice)
            : tierFiltered;

        const words = query.trim().split(/\s+/).map(searchable).filter(Boolean);
        const matches = pricedFiltered.filter(({ pricing, index }) =>
            (!promoOnly || pricing.hasPromo) && words.every(word => index.includes(word))
        );
        if (order === "default") return matches;
        return matches.sort((a, b) => {
            const left = a.pricing.activeAmount;
            const right = b.pricing.activeAmount;
            if (left == null) return right == null ? 0 : 1;
            if (right == null) return -1;
            return order === "asc" ? left - right : right - left;
        });
    }, [serviceScoped, selectedTier, pricedOnly, promoOnly, query, order]);

    const batch = 12;
    const [requested, setRequested] = useState(1);
    const pages = Math.max(1, Math.ceil(visiblePackages.length / batch));
    const page = Math.min(requested, pages);
    const start = (page - 1) * batch;
    const shown = visiblePackages.slice(start, start + batch);
    const controls = {
        ka: ["კატალოგის გვერდები","წინა","შემდეგი","გვერდი"],
        en: ["Catalog pages","Previous","Next","Page"],
        ru: ["Страницы каталога","Назад","Далее","Страница"],
    }[locale];

    function goToPage(number: number, reset = false) {
        const url = new URL(window.location.href);
        if (number === 1) url.searchParams.delete("page");
        else url.searchParams.set("page", String(number));
        if (url.hash.startsWith("#equipment-")) url.hash = "";
        if (url.href !== location.href) {
            if (reset) history.replaceState(null, "", url.href);
            else history.pushState(null, "", url.href);
        }
        setRequested(number);
        if (!reset) requestAnimationFrame(() => {
            const results = document.getElementById("catalog-results");
            results?.focus({preventScroll:true});
            results?.scrollIntoView({block:"start"});
        });
    }

    useEffect(() => {
        function restore() {
            const url = new URL(window.location.href);
            const index = visiblePackages.findIndex(({ pkg }) => pkg.slug === url.hash.slice(1));
            const target = Number(url.searchParams.get("page"));
            setRequested(index >= 0 ? Math.floor(index / batch) + 1
                : Number.isSafeInteger(target) && target > 0 ? Math.min(target, pages) : 1);
            if (index >= 0) requestAnimationFrame(() => document.getElementById(url.hash.slice(1))?.scrollIntoView());
        }
        const frame = requestAnimationFrame(restore);
        window.addEventListener("popstate", restore);
        window.addEventListener("hashchange", restore);
        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener("popstate", restore);
            window.removeEventListener("hashchange", restore);
        };
    }, [visiblePackages, pages]);

    const isFiltered =
        query !== "" || order !== "default" ||
        selectedService !== "all" ||
        selectedTier !== "all" ||
        pricedOnly ||
        promoOnly;

    const resetFilters = () => {
        goToPage(1, true);
        setQuery("");
        setOrder("default");
        setSelectedService("all");
        setSelectedTier("all");
        setPricedOnly(false);
        setPromoOnly(false);
    };

    const requestedModeLabel = includeInstallation
        ? text.modeWithInstall
        : text.modeEquipmentOnly;

    return (
        <section className="mt-6 sm:mt-8" aria-label={text.serviceFilterLabel}>
            {/* Service, Tier, Promo & Installation Scope controls */}
            <div onChangeCapture={() => goToPage(1, true)} onClickCapture={event => { if ((event.target as Element).closest("button")) goToPage(1, true); }} className="space-y-3 rounded-2xl border border-outline-variant/25 bg-surface-container/70 p-4 sm:rounded-3xl sm:p-5">
                <div className="grid min-w-0 gap-3 sm:grid-cols-[1fr_14rem]">
                    <label className="min-w-0 text-sm font-semibold text-on-surface">
                        {labels[0]}
                        <input type="search" value={query} maxLength={100} onChange={event => setQuery(event.target.value)}
                            placeholder={labels[1]} className="mt-2 block min-h-12 w-full min-w-0 rounded-xl border border-outline-variant/60 bg-surface-container-lowest px-3 text-base font-normal text-on-surface placeholder:text-on-surface-variant focus:border-cyan-300" />
                    </label>
                    <label className="min-w-0 text-sm font-semibold text-on-surface">
                        {labels[2]}
                        <select value={order} onChange={event => setOrder(event.target.value)}
                            className="mt-2 block min-h-12 w-full min-w-0 rounded-xl border border-outline-variant/60 bg-surface-container-lowest px-3 text-base font-normal text-on-surface">
                            <option value="default">{labels[3]}</option>
                            <option value="asc">{labels[4]}</option>
                            <option value="desc">{labels[5]}</option>
                        </select>
                    </label>
                </div>
                <div
                    role="tablist"
                    aria-label={text.serviceFilterLabel}
                    className="flex gap-2 overflow-x-auto pb-2 [&>button]:shrink-0 [&>button]:max-w-full lg:flex-wrap"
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

                <div className="flex flex-col gap-3 border-t border-outline-variant/20 pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <div
                        role="group"
                        aria-label={text.tierFilterLabel}
                        className="flex flex-wrap gap-2"
                    >
                        <button
                            type="button"
                            aria-pressed={
                                selectedTier === "all" && !pricedOnly && !promoOnly
                            }
                            onClick={() => {
                                setSelectedTier("all");
                                setPricedOnly(false);
                                setPromoOnly(false);
                            }}
                            className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition sm:text-sm ${
                                selectedTier === "all" && !pricedOnly && !promoOnly
                                    ? "border-primary/50 bg-primary-container text-on-primary-container"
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
                        {pricedCountInScope > 0 ? (
                            <button
                                type="button"
                                aria-pressed={pricedOnly}
                                onClick={() => setPricedOnly((prev) => !prev)}
                                className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition sm:text-sm ${
                                    pricedOnly
                                        ? "border-emerald-400/60 bg-emerald-500/20 text-on-surface"
                                        : "border-outline-variant/30 bg-surface-container-low text-on-surface-variant hover:border-emerald-400/40 hover:text-on-surface"
                                }`}
                            >
                                <span>{text.pricedOnly}</span>
                                <span className="opacity-75">
                                    ({pricedCountInScope})
                                </span>
                            </button>
                        ) : null}
                        {promoCountInScope > 0 ? (
                            <button
                                type="button"
                                aria-pressed={promoOnly}
                                onClick={() => setPromoOnly((prev) => !prev)}
                                className={`inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition sm:text-sm ${
                                    promoOnly
                                        ? "border-amber-400/60 bg-amber-500/20 text-on-surface"
                                        : "border-outline-variant/30 bg-surface-container-low text-on-surface-variant hover:border-amber-400/40 hover:text-on-surface"
                                }`}
                            >
                                <span>{text.promoOnly}</span>
                                <span className="opacity-75">
                                    ({promoCountInScope})
                                </span>
                            </button>
                        ) : null}
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 sm:justify-end">
                        <div
                            role="group"
                            aria-label={text.modeFilterLabel}
                            className="inline-flex rounded-xl border border-outline-variant/30 bg-surface-container-low p-1"
                        >
                            <button
                                type="button"
                                aria-pressed={includeInstallation}
                                onClick={() => setIncludeInstallation(true)}
                                className={`min-h-8 rounded-lg px-3 py-1 text-xs font-semibold transition ${
                                    includeInstallation
                                        ? "bg-primary-container text-on-primary-container shadow-sm"
                                        : "text-on-surface-variant hover:text-on-surface"
                                }`}
                            >
                                {text.modeWithInstall}
                            </button>
                            <button
                                type="button"
                                aria-pressed={!includeInstallation}
                                onClick={() => setIncludeInstallation(false)}
                                className={`min-h-8 rounded-lg px-3 py-1 text-xs font-semibold transition ${
                                    !includeInstallation
                                        ? "bg-primary-container text-on-primary-container shadow-sm"
                                        : "text-on-surface-variant hover:text-on-surface"
                                }`}
                            >
                                {text.modeEquipmentOnly}
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center gap-3 text-xs text-on-surface-variant sm:text-sm">
                            <span aria-live="polite">{text.showing(visiblePackages.length)}</span>
                            {isFiltered ? (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="font-semibold text-primary underline-offset-4 hover:underline"
                                >
                                    {text.reset}
                                </button>
                            ) : null}
                        </div>
                    </div>
                </div>
            </div>

            {/* Package Cards Grid */}
            {visiblePackages.length === 0 ? (
                <div className="mt-8 rounded-2xl border border-outline-variant/30 bg-surface-container p-8 text-center">
                    <p className="text-on-surface-variant">{text.empty}</p>
                    <button
                        type="button"
                        onClick={resetFilters}
                        className="mt-4 inline-flex min-h-11 items-center rounded-xl bg-primary-container px-5 py-2.5 text-sm font-semibold text-on-primary-container"
                    >
                        {text.reset}
                    </button>
                </div>
            ) : (
                <>
                <div id="catalog-results" tabIndex={-1} className="scroll-mt-28 outline-none mt-5 grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {shown.map(({ pkg: item, tier, pricing }) => {
                        const example = examples[item.service.slug];
                        const currency = item.price.currency || "GEL";
                        const activeModeLabel = item.equipmentListing ? text.modeEquipmentOnly : requestedModeLabel;
                        const fullPriceLabel =
                            pricing.hasFullPrice && pricing.activeAmount !== null
                                ? `${item.price.status === "from" ? `${text.from} ` : ""}${formatPackageAmount(pricing.activeAmount)} ${currency}`
                                : null;
                        const equipmentPriceLabel =
                            !pricing.hasFullPrice &&
                            pricing.pricedItemsSubtotal > 0
                                ? `${text.equipmentSubtotalLabel}: ${formatPackageAmount(pricing.pricedItemsSubtotal)} ${currency}`
                                : null;
                        const installationIncluded =
                            includeInstallation && item.inclusions.installation;
                        const priceSummary =
                            fullPriceLabel && !installationIncluded
                                ? `${fullPriceLabel} · ${text.equipmentOnlyNote}`
                                : fullPriceLabel ?? equipmentPriceLabel ?? text.quote;
                        const whatsappHref = buildWhatsAppUrl(
                            whatsappPhone,
                            buildPackageWhatsAppMessage(
                                item,
                                locale,
                                priceSummary,
                                activeModeLabel,
                                pricing.visibleItems,
                            ),
                        );
                        const pdfHref = `/api/service-packages/${encodeURIComponent(item.slug)}/pdf?locale=${locale}&installation=0`;
                        const promoParts = [
                            pricing.discountPercent
                                ? `-${pricing.discountPercent}%`
                                : null,
                            pricing.promoBadge,
                        ].filter(Boolean);
                        const promoText = promoParts.join(" · ");

                        return (
                            <article
                                key={item.id}
                                id={item.slug} tabIndex={-1}
                                className={`scroll-mt-28 target:ring-2 target:ring-cyan-300 flex min-w-0 flex-col overflow-hidden rounded-3xl border ${tierStyles[tier].cardAccent} bg-surface-container-low p-4 shadow-sm transition hover:border-primary/60 hover:shadow-md focus-visible:ring-2 focus-visible:ring-primary sm:p-5`}
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-xs font-semibold text-primary sm:text-sm">
                                        {item.service.name}
                                    </p>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {promoText ? (
                                            <span className="inline-flex items-center rounded-full border border-emerald-400/40 bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-on-surface">
                                                {promoText}
                                            </span>
                                        ) : null}
                                        <span
                                            className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${tierStyles[tier].badge}`}
                                        >
                                            {item.equipmentListing && !item.bundle ? item.items[0].key : text.tiers[tier]}
                                        </span>
                                    </div>
                                </div>

                                {item.equipmentListing ? (
                                    <LocalizedLink prefetch={false} href={"/packages/"+item.slug} className="group mt-4 block"
                                        onClick={()=>trackEvent("equipment_select",{package_slug:item.slug,service_slug:item.service.slug})}>
                                        <ProductPhoto item={item}/>
                                        <span className="mt-3 inline-flex min-h-11 items-center font-semibold text-secondary group-hover:underline">
                                            {{ka:"დეტალები და შედარება",en:"Details and comparison",ru:"Подробнее и сравнение"}[locale]} →
                                        </span>
                                    </LocalizedLink>
                                ) : example ? (
                                    <LocalizedLink prefetch={false} href={"/projects/"+example.slug} className="relative mt-4 block overflow-hidden rounded-xl">
                                        <Image width={560} height={210} sizes="(max-width: 800px) 90vw, 40vw" src={example.image} alt={example.title} className="h-44 w-full object-cover"/>
                                        <span className="absolute inset-x-0 bottom-0 bg-black/75 p-3 text-sm text-white">
                                            {{ka:"შესრულებული პროექტი",en:"Completed project",ru:"Выполненный проект"}[locale]} → {example.title}
                                        </span>
                                    </LocalizedLink>
                                ) : null}
                                <h2 className="mt-3 text-lg font-bold leading-snug text-on-surface sm:text-xl">
                                    {item.title}
                                </h2>
                                <p className="mt-3 text-sm leading-7 text-on-surface-variant sm:text-base">
                                    {item.description}
                                </p>

                                {/* Price header */}
                                <div className="mt-5">
                                    {fullPriceLabel ? (
                                        <div>
                                            <div className="flex flex-wrap items-baseline gap-2.5">
                                                {pricing.compareAtAmount !== null ? (
                                                    <span className="text-lg font-medium text-on-surface-variant line-through">
                                                        {formatPackageAmount(
                                                            pricing.compareAtAmount,
                                                        )}{" "}
                                                        {currency}
                                                    </span>
                                                ) : null}
                                                <p className="text-xl font-bold text-on-surface sm:text-2xl">
                                                    {fullPriceLabel}
                                                </p>
                                                {item.price.complete &&
                                                installationIncluded ? (
                                                    <span className="inline-flex items-center rounded-full border border-emerald-400/30 bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-success">
                                                        {text.readyKitBadge}
                                                    </span>
                                                ) : null}
                                            </div>
                                            {!installationIncluded ? (
                                                <p className="mt-2 text-sm font-semibold leading-6 text-on-surface">
                                                    {text.equipmentOnlyNote}
                                                </p>
                                            ) : null}
                                        </div>
                                    ) : equipmentPriceLabel ? (
                                        <div>
                                            <p className="text-xl font-bold text-on-surface sm:text-2xl">
                                                {equipmentPriceLabel}
                                            </p>
                                            <p className="mt-1 text-xs text-on-surface-variant sm:text-sm">
                                                {includeInstallation
                                                    ? text.equipmentPlusLaborNote
                                                    : text.equipmentOnlyNote}
                                            </p>
                                        </div>
                                    ) : (
                                        <p className="text-2xl font-bold text-on-surface">
                                            {text.quote}
                                        </p>
                                    )}
                                </div>

                                {/* Detailed component price breakdown */}
                                <details className="mt-4 border-y border-outline-variant/25 py-2">
                                <summary className="cursor-pointer py-2.5 text-sm font-semibold text-primary">
                                    {text.items} ({pricing.visibleItems.length})
                                </summary>
                                <ul className="mt-3 min-w-0 space-y-2.5 text-sm text-on-surface-variant">
                                    {pricing.visibleItems.map((part) => {
                                        const brandModel = [
                                            part.brand,
                                            part.model,
                                        ]
                                            .filter(Boolean)
                                            .join(" ");
                                        const hasLinePrice =
                                            typeof part.lineTotal ===
                                                "number" && part.lineTotal > 0;
                                        const showUnitPrice =
                                            hasLinePrice &&
                                            typeof part.unitPrice ===
                                                "number" &&
                                            part.unitPrice > 0 &&
                                            part.quantity > 1;

                                        return (
                                            <li
                                                key={part.key}
                                                className="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-3 border-b border-outline-variant/15 pb-2 last:border-b-0 last:pb-0"
                                            >
                                                <div className="min-w-0 break-words">
                                                    <span className="text-on-surface">
                                                        {part.name}
                                                    </span>
                                                    {brandModel ? (
                                                        <span className="block text-xs text-on-surface-variant">
                                                            {brandModel}
                                                        </span>
                                                    ) : null}
                                                    {showUnitPrice ? (
                                                        <span className="block text-xs text-on-surface-variant/80">
                                                            {formatPackageAmount(
                                                                part.unitPrice!,
                                                            )}{" "}
                                                            {currency} /{" "}
                                                            {part.unit}
                                                        </span>
                                                    ) : null}
                                                </div>
                                                <div className="shrink-0 text-right">
                                                    <strong className="block text-on-surface">
                                                        {hasLinePrice
                                                            ? `${formatPackageAmount(part.lineTotal!)} ${currency}`
                                                            : `${part.quantity} ${part.unit}`}
                                                    </strong>
                                                    <span className="block text-xs text-on-surface-variant">
                                                        {hasLinePrice
                                                            ? `${part.quantity} ${part.unit}`
                                                            : text.onRequestShort}
                                                    </span>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>

                                {!pricing.hasFullPrice &&
                                pricing.pricedItemsSubtotal > 0 &&
                                pricing.unpricedItemsCount > 0 ? (
                                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3.5 py-2.5 text-xs sm:text-sm">
                                        <span className="text-on-surface-variant">
                                            {text.breakdownSubtotal}
                                        </span>
                                        <strong className="font-bold text-on-surface">
                                            {formatPackageAmount(
                                                pricing.pricedItemsSubtotal,
                                            )}{" "}
                                            {currency}
                                        </strong>
                                    </div>
                                ) : null}

                                <dl className="mt-5 grid grid-cols-2 gap-2 text-xs sm:text-sm">
                                    {(
                                        Object.keys(text.labels) as Array<
                                            keyof typeof text.labels
                                        >
                                    ).filter(key => key !== "tax" && !(item.equipmentListing && key === "cabling" && item.service.slug === "low-voltage-cabling")).map((key) => {
                                        const isIncluded =
                                            key === "installation"
                                                ? includeInstallation &&
                                                  item.inclusions.installation
                                                : item.inclusions[key];

                                        return (
                                            <div
                                                key={key}
                                                className="rounded-xl bg-surface-container-high p-3"
                                            >
                                                <dt className="text-on-surface-variant">
                                                    {text.labels[key]}
                                                </dt>
                                                <dd
                                                    className={
                                                        isIncluded
                                                            ? "font-semibold text-success"
                                                            : "font-semibold text-on-surface-variant"
                                                    }
                                                >
                                                    {isIncluded
                                                        ? text.included
                                                        : text.excluded}
                                                </dd>
                                            </div>
                                        );
                                    })}
                                </dl>
                                </details>

                                {item.warranty || item.availability ? (
                                    <div className="mt-4 space-y-1 text-xs leading-5 text-on-surface-variant">
                                        {item.availability ? (
                                            <p>{item.availability}</p>
                                        ) : null}
                                        {item.warranty ? (
                                            <p>{item.warranty}</p>
                                        ) : null}
                                    </div>
                                ) : null}

                                <div className="mt-auto space-y-2.5 pt-6">
                                    <p className="text-sm leading-6 text-on-surface">
                                        {{ka: "ფასისა და მარაგის გადასამოწმებლად მოგვწერეთ ან დაგვიკავშირდით ნომერზე", en: "Message us to check price and availability or call", ru: "Для уточнения цены и наличия напишите нам или позвоните"}[locale]}{" "}
                                        {phone ? <a className="inline-flex min-h-11 items-center font-bold text-secondary underline" onClick={()=>trackEvent("equipment_call",{package_slug:item.slug})} href={toPhoneHref(phone)}>{phone}</a> : <LocalizedLink href="/contact" className="underline">{{ka:"კონტაქტი",en:"Contact",ru:"Контакты"}[locale]}</LocalizedLink>}
                                    </p>
                                    <div
                                        className={`grid gap-2.5 ${
                                            whatsappHref
                                                ? "grid-cols-1 2xl:grid-cols-2"
                                                : "grid-cols-1"
                                        }`}
                                    >
                                        <ConsultationTrigger
                                            className="min-h-12 w-full rounded-xl bg-primary-container px-5 py-3 text-sm font-semibold text-on-primary-container transition hover:brightness-110 sm:text-base"
                                            prefill={{
                                                serviceSlug: item.service.slug,
                                                servicePackageSlug: item.equipmentListing ? undefined : item.slug,
                                                message: `${text.request}: ${item.title} (${activeModeLabel} · ${priceSummary})`,
                                            }}
                                        >
                                            {text.request}
                                        </ConsultationTrigger>
                                        {whatsappHref ? (
                                            <a
                                                onClick={()=>trackEvent("equipment_whatsapp",{package_slug:item.slug})}
                                                href={whatsappHref}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                data-analytics-package={item.slug}
                                                data-analytics-service={item.service.slug}
                                                aria-label={`${text.whatsappOrder}: ${item.title}`}
                                                className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-emerald-400/35 bg-emerald-500/15 px-5 py-3 text-center text-sm font-semibold text-on-surface transition hover:bg-emerald-500/25 sm:text-base"
                                            >
                                                <SocialIcon
                                                    network="whatsapp"
                                                    className="h-5 w-5 shrink-0"
                                                />
                                                <span>{text.whatsappOrder}</span>
                                            </a>
                                        ) : null}
                                    </div>
                                    {item.equipmentListing && <div className="flex flex-wrap items-center justify-center gap-2">
                                        <button type="button" className="min-h-11 text-sm font-semibold text-primary rounded-lg border border-outline-variant/40 px-4 hover:bg-surface-container-high"
                                            onClick={() => copyLink(item.slug)}>
                                            <span aria-live="polite">{copied === item.slug ? labels[7] : labels[6]}</span>
                                        </button>
                                        {manualLink === item.slug && <a href={itemPath(item.slug)} className="text-sm text-primary underline">{labels[8]}</a>}
                                    </div>}
                                    {item.equipmentListing && item.price.amount != null && <a
                                        href={pdfHref}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={`${text.pdfQuote}: ${item.title}`}
                                        onClick={() =>
                                            trackEvent("package_pdf_download", {
                                                package_slug: item.slug,
                                                service_slug: item.service.slug,
                                                include_installation: 0,
                                            })
                                        }
                                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-outline-variant/35 bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:opacity-90"
                                    >
                                        <svg
                                            aria-hidden="true"
                                            className="h-4 w-4 shrink-0"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="1.8"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M12 16V4m0 12-4-4m4 4 4-4M4 20h16"
                                            />
                                        </svg>
                                        <span>{text.pdfQuote}</span>
                                    </a>}
                                </div>
                            </article>
                        );
                    })}
                </div>
                <div className="mt-7 flex flex-col items-center gap-3">
                    <p role="status" className="text-sm tabular-nums text-on-surface-variant">
                        {{ka:"ნაჩვენებია",en:"Showing",ru:"Показано"}[locale]} {start + 1}–{start + shown.length} / {visiblePackages.length}
                    </p>
                    {pages > 1 && <nav aria-label={controls[0]} className="flex flex-wrap justify-center gap-1.5 rounded-2xl border border-outline-variant/30 bg-surface-container p-2">
                        <button type="button" aria-label={controls[1]} className="size-11 rounded-xl text-xl disabled:opacity-30 hover:bg-surface-container-high" disabled={page===1} onClick={()=>goToPage(page-1)}>←</button>
                        {Array.from({length:pages},(_,i)=>i+1).map(n => {
                            if (pages > 5 && n !== 1 && n !== pages && Math.abs(n-page)>1) {
                                return n===2 || n===pages-1 ? <span className="self-center" key={n}>…</span> : null;
                            }
                            return <button key={n} type="button" aria-label={controls[3]+" "+n} aria-current={n===page?"page":undefined}
                                onClick={()=>goToPage(n)} className={"size-11 rounded-xl font-semibold tabular-nums "+(n===page?"bg-primary text-on-primary":"text-on-surface hover:bg-surface-container-high")}>{n}</button>;
                        })}
                        <button type="button" aria-label={controls[2]} className="size-11 rounded-xl text-xl disabled:opacity-30 hover:bg-surface-container-high" disabled={page===pages} onClick={()=>goToPage(page+1)}>→</button>
                    </nav>}
                </div>
                </>
            )}
        </section>
    );
}
