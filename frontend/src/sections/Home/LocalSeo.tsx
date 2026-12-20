import ActionLink from "@/components/ui/ActionLink";
import Typography from "@/components/ui/Typography";
import { getLocalServiceLandings } from "@/lib/local-service-landings";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function LocalSeo() {
    const [{ locale, translations }, landings] = await Promise.all([
        getSiteSettings(),
        getLocalServiceLandings(),
    ]);

    if (!landings.length) return null;

    const eyebrow = translateText(translations, "home.localSeo.eyebrow", locale, {
        ka: "მომსახურება ქალაქების მიხედვით",
        en: "Services by location",
        ru: "Услуги по городам",
    });
    const title = translateText(translations, "home.localSeo.title", locale, {
        ka: "SafeTech თქვენს ქალაქშიც მუშაობს",
        en: "SafeTech works in your city too",
        ru: "SafeTech работает и в вашем городе",
    });
    const description = translateText(translations, "home.localSeo.description", locale, {
        ka: "იხილეთ კონკრეტული სერვისები და რეალური შეთავაზებები თქვენი ქალაქისთვის. ადგილზე ვემსახურებით თბილისსა და საქართველოს რეგიონებს შეთანხმებით.",
        en: "Explore services and tailored solutions available in your city. We provide on-site service in Tbilisi and across Georgia by arrangement.",
        ru: "Посмотрите услуги и решения для вашего города. Выезжаем по Тбилиси и регионам Грузии по договоренности.",
    });

    const unique = Array.from(
        new Map(
            landings.map((landing) => [
                `${landing.service.slug}:${landing.locationSlug}`,
                landing,
            ]),
        ).values(),
    );
    const cities = new Map<string, typeof unique>();
    for (const landing of unique) {
        const group = cities.get(landing.locationSlug) ?? [];
        group.push(landing);
        cities.set(landing.locationSlug, group);
    }

    const resorts = [
        { slug: "gudauri", label: "გუდაურში" },
        { slug: "bakuriani", label: "ბაკურიანში" },
        { slug: "borjomi", label: "ბორჯომში" },
        { slug: "abastumani", label: "აბასთუმანში" },
        { slug: "surami", label: "სურამში" },
    ];
    const resortServices = [
        { slug: "security-camera-installation", label: "კამერების მონტაჟი" },
        { slug: "intercom-access-control-installation", label: "დომოფონი და დაშვების კონტროლი" },
        { slug: "network-installation-configuration", label: "ქსელური სისტემების მონტაჟი" },
    ];
    const resortLinks = resorts.flatMap((resort) =>
        resortServices.flatMap((service) =>
            unique.some((landing) =>
                landing.locationSlug === resort.slug && landing.service.slug === service.slug && !landing.seo?.noindex,
            ) ? [{ href: `/services/${service.slug}/${resort.slug}`, label: `${service.label} ${resort.label}` }] : [],
        ),
    );

    return (
        <section className="mx-auto max-w-container-max px-5 py-14 sm:px-6 lg:px-14 lg:py-20">
            <div className="rounded-3xl border border-outline-variant/30 bg-surface-container/40 p-6 sm:p-8 lg:p-10">
                <div className="max-w-3xl">
                    <p className="text-sm font-semibold uppercase tracking-[0.14em] text-primary">
                        {eyebrow}
                    </p>
                    <Typography as="h2" className="mt-3" variant="section-title">
                        {title}
                    </Typography>
                    <Typography as="p" className="mt-4 max-w-2xl" variant="description">
                        {description}
                    </Typography>
                </div>

                {locale === "ka" && (
                    <div className="mt-8 grid gap-3 sm:grid-cols-2">
                        <ActionLink href="/services/security-camera-installation" variant="glass">სათვალთვალო კამერები და მონტაჟი</ActionLink>
                        {landings.some((landing) => landing.service.slug === "security-camera-installation" && landing.locationSlug === "tbilisi" && !landing.seo?.noindex) && (
                            <ActionLink href="/services/security-camera-installation/tbilisi" variant="glass">კამერების მონტაჟი თბილისში</ActionLink>
                        )}
                        <ActionLink href="/services/intercom-access-control-installation" variant="glass">დომოფონი და დაშვების კონტროლი</ActionLink>
                        <ActionLink href="/services/network-installation-configuration" variant="glass">ქსელური სისტემების მონტაჟი</ActionLink>
                    </div>
                )}
                {locale === "ka" && resortLinks.length > 0 && (
                    <div className="mt-10 border-t border-outline-variant/30 pt-8">
                        <h3 className="text-xl font-semibold text-on-surface">უსაფრთხოების სისტემები და ქსელები საკურორტო ზონებში</h3>
                        <p className="mt-3 max-w-3xl text-on-surface-variant">
                            სასტუმროს, კოტეჯისა და გასაქირავებელი აპარტამენტისთვის შეირჩევა ვიდეოსამეთვალყურეო სისტემა,
                            დაშვების კონტროლი და Wi-Fi ქსელი. ადგილზე ვიზიტის დრო და მონტაჟის პირობები წინასწარ შეთანხმდება.
                        </p>
                        <ActionLink className="mt-4" href="/blog/resort-hotel-cottage-security" variant="glass">სასტუმროსა და კოტეჯის უსაფრთხოების სისტემების დაგეგმვის გზამკვლევი</ActionLink>
                        <div className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {resortLinks.map((link) => (
                                <ActionLink key={link.href} href={link.href} variant="glass">{link.label}</ActionLink>
                            ))}
                        </div>
                    </div>
                )}
                <div className="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {Array.from(cities, ([slug, group]) => (
                        <details key={slug} className="self-start rounded-xl border border-outline-variant/40 p-4">
                            <summary className="cursor-pointer py-2 font-semibold text-white">
                                {group[0].locationName} ({group.length})
                            </summary>
                            <div className="mt-3 grid gap-2">
                                {group.map(({ service, locationSlug }) => (
                                    <ActionLink
                                        key={service.slug}
                                        className="min-h-12 justify-start whitespace-normal px-4 py-3 text-left"
                                        href={`/services/${service.slug}/${locationSlug}`}
                                        variant="glass"
                                    >
                                        {service.name}
                                    </ActionLink>
                                ))}
                            </div>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
