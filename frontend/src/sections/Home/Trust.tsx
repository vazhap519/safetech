import Image from "@/components/ui/Image";
import Typography from "@/components/ui/Typography";
import { getBackendContent, resolveBackendAsset } from "@/lib/backend";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

const DEFAULT_HARDWARE_BRANDS = [
    { name: "HIKVISION", subtitle: "CCTV & NVR" },
    { name: "dahua", subtitle: "Video Security" },
    { name: "AJAX", subtitle: "Smart Alarms" },
    { name: "UBIQUITI", subtitle: "UniFi Wi-Fi" },
    { name: "MikroTik", subtitle: "Routing & LAN" },
] as const;

export default async function Trust() {
    const [content, { locale, translations }] = await Promise.all([
        getBackendContent(),
        getSiteSettings(),
    ]);
    const cmsPartners = (content.partners ?? []).filter((partner) => partner.name);
    const title = translateText(translations, "home.trust.title", locale, {
        ka: "პარტნიორი ბრენდები და აპარატურა",
        en: "Trusted Hardware Partners",
        ru: "Партнерское оборудование",
    });

    return (
        <section
            aria-label={title || undefined}
            className="border-y border-outline-variant/10 bg-surface-container-lowest/50 py-10 md:py-12"
        >
            <div className="mx-auto max-w-container-max px-5 md:px-8 xl:px-14">
                {title ? (
                    <Typography
                        as="h2"
                        className="mb-7 text-center uppercase tracking-[0.14em] text-on-surface-variant"
                        variant="footer-title"
                    >
                        {title}
                    </Typography>
                ) : null}

                {cmsPartners.length ? (
                    <div className="flex flex-wrap items-center justify-center gap-x-10 gap-y-6 opacity-80 grayscale transition-all duration-500 hover:opacity-100 hover:grayscale-0">
                        {cmsPartners.map((partner) =>
                            partner.logo ? (
                                <Image
                                    alt={partner.name}
                                    className="h-11 w-auto max-w-40 object-contain"
                                    height={44}
                                    key={partner.name}
                                    src={resolveBackendAsset(partner.logo, "")}
                                    variant="plain"
                                    width={160}
                                />
                            ) : (
                                <span
                                    className="whitespace-nowrap font-headline-md text-xl font-bold tracking-wider text-slate-300/80 transition-colors hover:text-white"
                                    key={partner.name}
                                >
                                    {partner.name}
                                </span>
                            ),
                        )}
                    </div>
                ) : (
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        {DEFAULT_HARDWARE_BRANDS.map((brand) => (
                            <li
                                className="flex flex-col items-center justify-center rounded-xl border border-white/10 bg-white/[0.02] px-5 py-4 text-center text-slate-300/75 transition-all duration-300 hover:border-white/25 hover:bg-white/[0.05] hover:text-white"
                                key={brand.name}
                            >
                                <span className="whitespace-nowrap text-lg font-extrabold tracking-[0.16em] sm:text-xl">
                                    {brand.name}
                                </span>
                                <span className="mt-1 whitespace-nowrap text-[11px] font-medium uppercase tracking-wider text-slate-400">
                                    {brand.subtitle}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}
