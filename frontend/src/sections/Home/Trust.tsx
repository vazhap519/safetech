import Image from "@/components/ui/Image";
import Typography from "@/components/ui/Typography";
import { getBackendContent, resolveBackendAsset } from "@/lib/backend";
import { getLocalizedProjectPage } from "@/lib/project-api";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Trust() {
    const [content, { locale, translations }, { total }] = await Promise.all([
        getBackendContent(),
        getSiteSettings(),
        getLocalizedProjectPage(undefined, 1, 1),
    ]);
    const partners = (content.partners ?? []).filter((partner) => partner.name);

    if (!partners.length && !total) return null;

    const title = translateText(translations, "home.trust.title", locale, null);

    return (
        <section className="border-y border-outline-variant/10 bg-surface-container-lowest/50 py-unit-xl">
            <div className="mx-auto max-w-container-max px-margin-desktop">
                {partners.length && title ? (
                    <Typography
                        as="h2"
                        className="mb-unit-lg text-center"
                        variant="footer-title"
                    >
                        {title}
                    </Typography>
                ) : null}

                <div className="flex flex-wrap items-center justify-center gap-8">
                    {partners.map((partner) =>
                        partner.logo ? (
                            <Image
                                alt={partner.name}
                                className="h-12 w-auto max-w-40 object-contain"
                                height={48}
                                key={partner.name}
                                src={resolveBackendAsset(partner.logo, "")}
                                variant="plain"
                                width={160}
                            />
                        ) : (
                            <div
                                className="font-headline-md text-headline-md font-bold"
                                key={partner.name}
                            >
                                {partner.name}
                            </div>
                        ),
                    )}
                </div>
                {total > 0 ? (
                    <dl className={`text-center ${partners.length ? "mt-8" : ""}`}>
                        <div className="flex flex-wrap items-baseline justify-center gap-x-3 gap-y-1">
                            <dt className="order-last text-on-surface-variant">
                                {{ ka: "პროექტი პორტფოლიოში", en: "projects in our portfolio", ru: "проектов в портфолио" }[locale]}
                            </dt>
                            <dd className="text-3xl font-bold text-secondary">{total}</dd>
                        </div>
                    </dl>
                ) : null}
            </div>
        </section>
    );
}
