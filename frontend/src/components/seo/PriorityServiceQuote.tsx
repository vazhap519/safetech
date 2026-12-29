import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import LocalizedLink from "@/components/ui/LocalizedLink";
import type { Locale } from "@/lib/locales";
import { priorityServiceSeo, tbilisiCameraSeo } from "@/lib/priority-service-seo";

import { getSiteSettings } from "@/lib/site-settings";
export default async function PriorityServiceQuote({
    slug,
    locale,
    tbilisi = false,
}: {
    slug: string;
    locale: Locale;
    tbilisi?: boolean;
}) {
    if (locale !== "ka") return null;
    const copy = tbilisi && slug === "security-camera-installation"
        ? tbilisiCameraSeo
        : priorityServiceSeo[slug];
    if (!copy) return null;

    const { packagesEnabled } = await getSiteSettings();
    return (
        <section className="mx-auto max-w-container-max px-5 py-12 md:px-8 xl:px-14">
            <div className="rounded-3xl border border-outline-variant/30 bg-surface-container p-6 sm:p-9">
                <h2 className="text-2xl font-semibold text-on-surface md:text-3xl">{copy.quoteHeading}</h2>
                <p className="mt-4 max-w-3xl leading-7 text-on-surface-variant">{copy.intro}</p>
                <ul className="mt-5 list-disc space-y-2 pl-6 leading-7 text-on-surface-variant">
                    {copy.quoteDetails.map((detail) => <li key={detail}>{detail}</li>)}
                </ul>
                <p className="mt-5 leading-7 text-on-surface-variant">
                    მოწყობილობების ფასები და მარაგი გადაამოწმეთ ჩვენთან. კომპლექტის ფასში ინსტალაცია არ შედის; მონტაჟის ღირებულება ცალკე განისაზღვრება.
                </p>
                <div className="mt-6 flex flex-wrap items-center gap-4">
                    <ConsultationTrigger
                        className="glow-button rounded-xl bg-primary-container px-6 py-4 font-semibold text-on-primary-container"
                        prefill={{ serviceSlug: slug, ...(tbilisi ? { message: "თბილისი — კამერების მონტაჟი" } : {}) }}
                    >
                        მოითხოვეთ შეთავაზება
                    </ConsultationTrigger>
                    <LocalizedLink className="font-semibold text-primary hover:underline" href="/contact">დაგვიკავშირდით</LocalizedLink>
                    {packagesEnabled && slug === "security-camera-installation" && (
                        <LocalizedLink className="font-semibold text-primary hover:underline" href="/packages">კამერების კომპლექტები</LocalizedLink>
                    )}
                    {slug === "network-installation-configuration" && (
                        <LocalizedLink className="font-semibold text-primary hover:underline" href="/services/low-voltage-cabling">ქსელის კაბელების გაყვანა</LocalizedLink>
                    )}
                </div>
            </div>
        </section>
    );
}
