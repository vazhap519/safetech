import Image from "@/components/ui/Image";
import Typography from "@/components/ui/Typography";
import { getBackendContent, getBackendServices, resolveBackendAsset } from "@/lib/backend";
import { getLocalizedProjectPage } from "@/lib/project-api";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Trust() {
    const [content, { locale, translations }, { total }, services] = await Promise.all([
        getBackendContent(),
        getSiteSettings(),
        getLocalizedProjectPage(undefined, 1, 1),
        getBackendServices(),
    ]);
    const partners = (content.partners ?? []).filter((partner) => partner.name);

    const stats = [
        { value: total, label: { ka: "პროექტი პორტფოლიოში", en: "projects in our portfolio", ru: "проектов в портфолио" }[locale] },
        { value: services.length, label: { ka: "ძირითადი სერვისი", en: "core services", ru: "основных услуг" }[locale] },
    ].filter(({ value }) => value > 0);

    if (!partners.length && !stats.length) return null;

    const defaultTitle = {
        ka: "ტექნოლოგიური ბრენდები და აპარატურა",
        en: "Equipment & technology brands",
        ru: "Оборудование и технологические бренды",
    }[locale];
    const title = translateText(translations, "home.trust.title", locale, defaultTitle);

    return (
        <section className="border-y border-outline-variant/10 bg-surface-container-lowest/50 py-unit-xl">
            <div className="mx-auto max-w-container-max px-5 sm:px-6 md:px-8 lg:px-14">
                {partners.length && title ? (
                    <Typography
                        as="h2"
                        className="mb-unit-lg text-center"
                        variant="footer-title"
                    >
                        {title}
                    </Typography>
                ) : null}

                {partners.length ? (
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        {partners.map((partner) => (
                            <li
                                className="flex min-w-0 flex-col items-center justify-center rounded-2xl border border-outline-variant/25 bg-surface-container/60 px-4 py-3.5 text-center transition hover:border-primary/40"
                                key={partner.name}
                            >
                                {partner.logo ? (
                                    <Image
                                        alt={partner.name}
                                        className="h-10 w-auto max-w-36 object-contain"
                                        height={40}
                                        src={resolveBackendAsset(partner.logo, "")}
                                        variant="plain"
                                        width={144}
                                    />
                                ) : (
                                    <>
                                        <span className="truncate font-headline-sm text-base font-bold tracking-tight text-on-surface sm:text-lg">
                                            {partner.name}
                                        </span>
                                        {partner.category ? (
                                            <span className="mt-1 line-clamp-2 text-[11px] leading-snug text-on-surface-variant">
                                                {partner.category}
                                            </span>
                                        ) : null}
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                ) : null}
                {stats.length ? (
                    <section className={`mx-auto max-w-2xl text-center ${partners.length ? "mt-8" : ""}`}>
                        <h2 className="mb-4 text-xl font-semibold">
                            {{ ka: "SafeTech ციფრებში", en: "SafeTech in numbers", ru: "SafeTech в цифрах" }[locale]}
                        </h2>
                        <dl className="flex flex-wrap justify-center gap-4">
                            {stats.map(({ value, label }) => (
                                <div className="flex min-w-0 flex-1 flex-col rounded-xl border border-outline-variant/30 p-4" key={label}>
                                    <dt className="order-last text-on-surface-variant">{label}</dt>
                                    <dd className="text-3xl font-bold text-secondary">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                ) : null}
            </div>
        </section>
    );
}
