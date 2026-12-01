import { CheckCircle2 } from "lucide-react";

import type { Locale } from "@/lib/locales";

import type { ServiceDetail } from "../model/types";

const BUSINESS_IT_OVERVIEW_COPY: Record<
    Locale,
    { title: string; items: string[] }
> = {
    ka: {
        title: "რა შედის ბიზნეს IT მომსახურებაში",
        items: [
            "კომპიუტერების, ლეპტოპების და Windows სისტემების მხარდაჭერა, ოპტიმიზაცია და პროფილაქტიკა",
            "საოფისე ქსელის (LAN/Wi-Fi), როუტერების, სვიჩებისა და VPN კავშირების ადმინისტრირება",
            "Microsoft 365, კორპორატიული ელფოსტისა და მომხმარებელთა წვდომის უფლებების მართვა",
            "სერვერების, NAS საცავების და ავტომატური სარეზერვო ასლების (Backup) მუდმივი კონტროლი",
            "ქსელური პრინტერების, სკანერებისა და POS სალარო სისტემების ინტეგრაცია და გამართვა",
            "ოპერატიული დისტანციური დახმარება (Helpdesk) და საჭიროების შემთხვევაში ადგილზე ვიზიტი",
        ],
    },
    en: {
        title: "What Is Included in Business IT Support",
        items: [
            "Workstation, laptop, and Windows troubleshooting, optimization, and preventive care",
            "Office LAN/Wi-Fi network, router, switch, and secure VPN administration",
            "Microsoft 365, corporate email, and user access permissions management",
            "Server, NAS storage, and automated backup monitoring and verification",
            "Network printer, scanner, and POS retail workstation integration and support",
            "Fast remote helpdesk assistance combined with on-site technical visits",
        ],
    },
    ru: {
        title: "Что входит в IT-обслуживание бизнеса",
        items: [
            "Поддержка, оптимизация и профилактика компьютеров, ноутбуков и систем Windows",
            "Администрирование офисной сети LAN/Wi-Fi, роутеров, коммутаторов и VPN",
            "Управление Microsoft 365, корпоративной почтой и правами доступа пользователей",
            "Контроль серверов, NAS-хранилищ и автоматического резервного копирования (Backup)",
            "Интеграция и настройка сетевых принтеров, сканеров и POS-систем",
            "Оперативная удаленная поддержка (Helpdesk) и выезд специалиста на объект",
        ],
    },
};

function normalizeCopy(value: string) {
    return value.replace(/\s+/g, " ").trim().toLocaleLowerCase();
}

export default function ServiceOverview({
    locale = "ka",
    service,
}: {
    locale?: Locale;
    service: ServiceDetail;
}) {
    const normalizedHeroTitle = normalizeCopy(service.title || "");
    const normalizedHeroDescription = normalizeCopy(service.description || "");
    const normalizedOverviewTitle = normalizeCopy(service.overview.title || "");

    const isDuplicateTitle =
        Boolean(normalizedOverviewTitle) &&
        normalizedOverviewTitle === normalizedHeroTitle;
    const uniqueParagraphs = service.overview.paragraphs.filter((paragraph) => {
        const normalized = normalizeCopy(paragraph);
        return Boolean(normalized) && normalized !== normalizedHeroDescription;
    });

    const isBusinessItSupport = service.slug === "business-it-support";
    const useBusinessItChecklist =
        isBusinessItSupport &&
        (isDuplicateTitle || uniqueParagraphs.length <= 1);

    const displayTitle = useBusinessItChecklist
        ? BUSINESS_IT_OVERVIEW_COPY[locale].title
        : isDuplicateTitle
          ? ""
          : service.overview.title;
    const checklistItems = useBusinessItChecklist
        ? BUSINESS_IT_OVERVIEW_COPY[locale].items
        : isBusinessItSupport && uniqueParagraphs.length >= 4
          ? uniqueParagraphs
          : [];
    const displayParagraphs = checklistItems.length ? [] : uniqueParagraphs;

    const hasOverviewContent =
        Boolean(displayTitle) ||
        displayParagraphs.length > 0 ||
        checklistItems.length > 0 ||
        service.overview.stats.length > 0;

    if (!hasOverviewContent) return null;

    return (
        <section
            aria-labelledby={displayTitle ? "service-overview-title" : undefined}
            className="scroll-reveal mx-auto w-full max-w-container-max px-5 py-14 md:px-8 md:py-16 xl:px-14"
        >
            <div
                className={`glass-card grid gap-8 rounded-3xl p-6 sm:p-8 lg:gap-12 lg:p-10 ${
                    service.overview.stats.length
                        ? "lg:grid-cols-[minmax(0,1.35fr)_minmax(280px,0.65fr)]"
                        : "lg:grid-cols-1"
                }`}
            >
                <div className="space-y-unit-lg">
                    {displayTitle ? (
                        <h2
                            className="max-w-4xl font-headline-xl text-[30px] leading-tight text-white sm:text-[38px] md:text-[46px] lg:text-[48px]"
                            id="service-overview-title"
                        >
                            {displayTitle}
                        </h2>
                    ) : null}

                    {checklistItems.length ? (
                        <ul className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {checklistItems.map((item) => (
                                <li
                                    className="flex items-start gap-3 rounded-2xl border border-outline-variant/20 bg-surface-container-low/70 p-4 text-base leading-relaxed text-on-surface"
                                    key={item}
                                >
                                    <CheckCircle2
                                        aria-hidden="true"
                                        className="mt-0.5 h-5 w-5 shrink-0 text-secondary"
                                    />
                                    <span>{item}</span>
                                </li>
                            ))}
                        </ul>
                    ) : null}

                    {displayParagraphs.length ? (
                        <div className="max-w-4xl space-y-unit-md font-body-md leading-relaxed text-on-surface-variant">
                            {displayParagraphs.map((paragraph) => (
                                <p key={paragraph}>{paragraph}</p>
                            ))}
                        </div>
                    ) : null}
                </div>

                {service.overview.stats.length ? (
                    <dl className="grid grid-cols-2 gap-4 self-start sm:gap-unit-lg lg:grid-cols-2">
                        {service.overview.stats.map((stat) => (
                            <div
                                className="rounded-2xl border border-outline-variant/20 bg-surface-container-low p-4"
                                key={`${stat.value}-${stat.label}`}
                            >
                                <dt className="mt-1 text-label-md text-on-surface-variant">
                                    {stat.label}
                                </dt>
                                <dd className="whitespace-nowrap text-2xl font-bold text-secondary">
                                    {stat.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : null}
            </div>
        </section>
    );
}
