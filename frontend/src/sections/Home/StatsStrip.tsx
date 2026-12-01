import { Award, Building2, Headphones, ShieldCheck } from "lucide-react";

import type { Locale } from "@/lib/locales";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

const DEFAULT_STATS: Record<
    Locale,
    Array<{ value: string; label: string }>
> = {
    ka: [
        { value: "8+", label: "წელი გამოცდილება" },
        { value: "350+", label: "დასრულებული ობიექტი" },
        { value: "24/7", label: "ტექნიკური მხარდაჭერა" },
        { value: "100%", label: "ოფიციალური გარანტია" },
    ],
    en: [
        { value: "8+", label: "Years of experience" },
        { value: "350+", label: "Completed projects" },
        { value: "24/7", label: "Technical support" },
        { value: "100%", label: "Official warranty" },
    ],
    ru: [
        { value: "8+", label: "Лет опыта" },
        { value: "350+", label: "Завершенных объектов" },
        { value: "24/7", label: "Техподдержка" },
        { value: "100%", label: "Официальная гарантия" },
    ],
};

const STAT_ICONS = [Award, Building2, Headphones, ShieldCheck] as const;

export default async function StatsStrip() {
    const { locale, translations } = await getSiteSettings();
    const defaults = DEFAULT_STATS[locale] ?? DEFAULT_STATS.ka;

    const items = defaults.map((fallback, index) => ({
        value:
            translateText(
                translations,
                `home.stats.item.${index}.value`,
                locale,
                null,
            ) ||
            translateText(
                translations,
                `about.numbers.item.${index}.value`,
                locale,
                null,
            ) ||
            fallback.value,
        label:
            translateText(
                translations,
                `home.stats.item.${index}.label`,
                locale,
                null,
            ) ||
            translateText(
                translations,
                `about.numbers.item.${index}.label`,
                locale,
                null,
            ) ||
            fallback.label,
        IconComponent: STAT_ICONS[index],
    }));

    return (
        <section
            aria-label={
                locale === "en"
                    ? "Key figures"
                    : locale === "ru"
                      ? "Ключевые показатели"
                      : "ძირითადი მაჩვენებლები"
            }
            className="border-t border-outline-variant/10 bg-surface-container-lowest/70 py-10 md:py-12"
        >
            <div className="mx-auto max-w-container-max px-5 md:px-8 xl:px-14">
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-6">
                    {items.map(({ IconComponent, label, value }) => (
                        <div
                            className="glass-card flex h-full items-center gap-4 rounded-2xl border border-outline-variant/15 bg-surface-container/40 p-4 sm:p-5"
                            key={`${value}-${label}`}
                        >
                            <span
                                aria-hidden="true"
                                className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-primary/20 bg-primary/10 text-secondary"
                            >
                                <IconComponent className="h-5 w-5" />
                            </span>
                            <div className="min-w-0">
                                <p className="whitespace-nowrap font-headline-lg text-2xl font-bold leading-tight text-white sm:text-3xl">
                                    {value}
                                </p>
                                <p className="mt-0.5 break-words text-xs font-medium leading-snug text-on-surface-variant sm:text-sm">
                                    {label}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}
