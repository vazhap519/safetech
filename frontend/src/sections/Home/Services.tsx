import Servicecomponent from "@/components/Home/Servicecomponent";
import ActionLink from "@/components/ui/ActionLink";
import Typography from "@/components/ui/Typography";
import { getBackendServices } from "@/lib/backend";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Services() {
    const [services, { locale, translations, packagesEnabled }] = await Promise.all([
        getBackendServices(),
        getSiteSettings(),
    ]);

    if (!services.length) return null;

    const priority = [
        "security-camera-installation", "intercom-access-control-installation",
        "barrier-gate-installation", "low-voltage-cabling",
        "network-installation-configuration", "business-it-support",
        "operating-system-installation",
    ];
    function rank(slug: string) {
        const position = priority.indexOf(slug);
        return position < 0 ? priority.length : position;
    }
    const ordered = [...services].sort((a, b) => rank(a.slug) - rank(b.slug));

    const eyebrow = translateText(
        translations,
        "home.services.eyebrow",
        locale,
        null,
    );
    const title = translateText(translations, "home.services.title", locale, null);
    const description = translateText(
        translations,
        "home.services.description",
        locale,
        null,
    );

    return (
        <section className="relative mx-auto max-w-container-max overflow-hidden px-5 py-10 md:px-8 md:py-12 lg:py-14 xl:px-14">
            {eyebrow || title || description ? (
                <div className="mb-6 flex flex-col items-center text-center md:mb-8">
                    {eyebrow ? (
                        <span className="mb-3 font-mono-sm text-mono-sm font-semibold uppercase text-primary">
                            {eyebrow}
                        </span>
                    ) : null}

                    {title ? (
                        <Typography as="h2" className="max-w-4xl" variant="section-title">
                            {title}
                        </Typography>
                    ) : null}

                    {description ? (
                        <p className="mt-4 max-w-2xl text-base leading-[1.7] text-on-surface-variant md:text-[17px]">
                            {description}
                        </p>
                    ) : null}
                </div>
            ) : null}

            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {ordered.map((service) => (
                    <Servicecomponent key={service.slug} service={service} />
                ))}
                <div className="flex flex-col justify-center gap-5 rounded-lg border border-primary/30 bg-primary/10 p-6">
                    <h3 className="text-xl font-semibold text-white">
                        {{ ka: "რა დაჯდება სამუშაო?", en: "How much will it cost?", ru: "Сколько стоят работы?" }[locale]}
                    </h3>
                    <ActionLink href="/calculators" variant="glass">
                        {{ ka: "ფასის გამოთვლა", en: "Estimate cost", ru: "Рассчитать стоимость" }[locale]}
                    </ActionLink>
                    {packagesEnabled && <ActionLink href="/packages" variant="glass">
                        {{ ka: "კომპლექტაციების შედარება", en: "Compare packages", ru: "Сравнить комплекты" }[locale]}
                    </ActionLink>}
                </div>
            </div>
        </section>
    );
}
