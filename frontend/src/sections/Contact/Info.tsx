import { ArrowRight, ExternalLink, MapPin } from "lucide-react";

import Icon from "@/components/ui/Icon";
import { toEmailHref, toPhoneHref } from "@/lib/contact-links";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

const DEFAULT_PHONES = ["+995 571 430 169", "+995 557 316 310"];

export default async function Info() {
    const { contact, locale, translations } = await getSiteSettings();
    const configuredPhones = contact.phones.length
        ? contact.phones
        : contact.phone
          ? [contact.phone]
          : [];
    const phoneNumbers = configuredPhones.length
        ? configuredPhones
        : DEFAULT_PHONES;
    const phoneLabel = translateText(translations, "contact.info.phone", locale, {
        ka: "ტელეფონი",
        en: "Phone",
        ru: "Телефон",
    });
    const resolvedAddress =
        contact.address ||
        (locale === "en"
            ? "Tbilisi, Georgia (Service areas: Tbilisi, Khashuri, Borjomi, Bakuriani)"
            : locale === "ru"
              ? "Тбилиси, Грузия (Зона обслуживания: Тбилиси, Хашури, Боржоми, Бакуриани)"
              : "თბილისი, საქართველო (მომსახურება: თბილისი, ხაშური, ბორჯომი, ბაკურიანი)");
    const resolvedHours =
        contact.hours ||
        (locale === "en"
            ? "Mon–Sat: 09:30 – 19:00"
            : locale === "ru"
              ? "Пн–Сб: 09:30 – 19:00"
              : "ორშ–შაბ: 09:30 – 19:00");
    const resolvedEmail = contact.email || "info@safetech.ge";
    const mapQuery = contact.address
        ? `${contact.address}, Georgia`
        : "Tbilisi, Georgia";
    const mapEmbedSrc = `https://maps.google.com/maps?q=${encodeURIComponent(mapQuery)}&t=&z=13&ie=UTF8&iwloc=&output=embed`;
    const mapOpenUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mapQuery)}`;
    const mapTitle =
        locale === "en"
            ? "Office location and service coverage map"
            : locale === "ru"
              ? "Расположение офиса и карта зоны обслуживания"
              : "ოფისის მდებარეობა და მომსახურების რუკა";
    const openMapLabel =
        locale === "en"
            ? "Open in Google Maps"
            : locale === "ru"
              ? "Открыть в Google Maps"
              : "Google Maps-ზე გახსნა";

    const details = [
        {
            icon: "mail",
            label: translateText(translations, "contact.info.email", locale, {
                ka: "ელფოსტა",
                en: "Email",
                ru: "Эл. почта",
            }),
            content: (
                <a
                    className="break-words text-base font-semibold text-on-surface transition-colors hover:text-primary focus-visible:text-primary"
                    href={toEmailHref(resolvedEmail)}
                >
                    {resolvedEmail}
                </a>
            ),
        },
        {
            icon: "location_on",
            label: translateText(translations, "contact.info.address", locale, {
                ka: "ოფისის მისამართი",
                en: "Office address",
                ru: "Адрес офиса",
            }),
            content: (
                <p className="break-words text-base font-semibold text-on-surface">
                    {resolvedAddress}
                </p>
            ),
        },
        {
            icon: "schedule",
            label: translateText(translations, "contact.info.hours", locale, {
                ka: "სამუშაო საათები",
                en: "Working hours",
                ru: "Часы работы",
            }),
            content: (
                <p className="break-words text-base font-semibold text-on-surface">
                    {resolvedHours}
                </p>
            ),
        },
    ];

    return (
        <section
            aria-label={phoneLabel || undefined}
            className="border-y border-outline-variant/15 bg-surface-container-lowest py-8 sm:py-10 lg:py-12"
        >
            <div className="mx-auto max-w-container-max px-margin-desktop">
                <div className="space-y-4 sm:space-y-5">
                    {phoneNumbers.length ? (
                        <article className="relative overflow-hidden rounded-2xl border border-primary/20 bg-gradient-to-br from-primary-container/20 via-surface-container-low to-surface-container-lowest shadow-[0_18px_45px_rgba(0,0,0,0.22)]">
                            <div
                                aria-hidden="true"
                                className="absolute -right-14 -top-16 h-44 w-44 rounded-full bg-primary/10 blur-3xl"
                            />

                            <div className="relative flex flex-col gap-5 p-5 sm:p-6 lg:flex-row lg:items-center lg:justify-between lg:gap-8">
                                <div className="flex items-center gap-4">
                                    <span
                                        aria-hidden="true"
                                        className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border border-secondary/30 bg-secondary/10 text-secondary shadow-[0_0_20px_rgba(76,215,246,0.12)]"
                                    >
                                        <Icon className="text-2xl" name="call" />
                                    </span>

                                    {phoneLabel ? (
                                        <div>
                                            <p className="text-xs font-semibold uppercase tracking-[0.12em] text-secondary">
                                                {phoneLabel}
                                            </p>
                                            <p className="mt-1 text-sm text-on-surface-variant">
                                                {locale === "ka"
                                                    ? "დაგვირეკეთ პირდაპირ"
                                                    : locale === "ru"
                                                      ? "Позвоните нам напрямую"
                                                      : "Call us directly"}
                                            </p>
                                        </div>
                                    ) : null}
                                </div>

                                <div
                                    className={`grid w-full gap-2 sm:gap-3 lg:w-auto lg:min-w-[25rem] ${
                                        phoneNumbers.length === 1
                                            ? "sm:grid-cols-1"
                                            : "sm:grid-cols-2"
                                    }`}
                                >
                                    {phoneNumbers.map((phone, index) => (
                                        <a
                                            aria-label={
                                                phoneLabel
                                                    ? `${phoneLabel}: ${phone}`
                                                    : phone
                                            }
                                            className="group flex min-h-14 items-center justify-between gap-3 rounded-xl border border-outline-variant/35 bg-background/60 px-4 py-3 text-base font-semibold text-on-surface transition duration-200 hover:-translate-y-0.5 hover:border-primary/60 hover:bg-primary-container hover:text-on-primary-container focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-surface-container-lowest sm:text-lg"
                                            href={toPhoneHref(phone)}
                                            key={`${phone}-${index}`}
                                        >
                                            <span className="whitespace-nowrap">{phone}</span>
                                            <ArrowRight
                                                aria-hidden="true"
                                                className="h-4 w-4 shrink-0 transition-transform duration-200 group-hover:translate-x-0.5"
                                            />
                                        </a>
                                    ))}
                                </div>
                            </div>
                        </article>
                    ) : null}

                    <div className="grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
                        {details.map((item) => (
                            <article
                                className="glass-panel flex min-h-28 items-start gap-3 rounded-xl border border-outline-variant/20 bg-surface-container/40 p-4 sm:p-5"
                                key={item.icon}
                            >
                                <Icon
                                    className="mt-0.5 shrink-0 text-xl text-primary"
                                    name={item.icon}
                                />
                                <div className="min-w-0">
                                    {item.label ? (
                                        <p className="mb-1 text-xs font-semibold uppercase tracking-[0.1em] text-on-surface-variant">
                                            {item.label}
                                        </p>
                                    ) : null}
                                    {item.content}
                                </div>
                            </article>
                        ))}
                    </div>

                    <div className="overflow-hidden rounded-2xl border border-outline-variant/20 bg-surface-container/40">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-outline-variant/15 px-5 py-4">
                            <div className="flex items-center gap-2.5">
                                <MapPin
                                    aria-hidden="true"
                                    className="h-5 w-5 shrink-0 text-secondary"
                                />
                                <div>
                                    <h3 className="text-base font-semibold text-on-surface">
                                        {mapTitle}
                                    </h3>
                                    <p className="text-sm text-on-surface-variant">
                                        {resolvedAddress}
                                    </p>
                                </div>
                            </div>
                            <a
                                className="inline-flex items-center gap-1.5 rounded-lg border border-outline-variant/40 px-3.5 py-2 text-sm font-medium text-primary transition hover:border-primary/60 hover:bg-primary/10"
                                href={mapOpenUrl}
                                rel="noopener noreferrer"
                                target="_blank"
                            >
                                <span>{openMapLabel}</span>
                                <ExternalLink
                                    aria-hidden="true"
                                    className="h-4 w-4 shrink-0"
                                />
                            </a>
                        </div>
                        <div className="relative h-[300px] w-full sm:h-[360px]">
                            <iframe
                                className="h-full w-full border-0"
                                loading="lazy"
                                referrerPolicy="no-referrer-when-downgrade"
                                src={mapEmbedSrc}
                                title={mapTitle}
                            />
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
