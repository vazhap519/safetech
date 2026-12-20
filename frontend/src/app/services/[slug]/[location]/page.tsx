import type { Metadata } from "next";
import { notFound } from "next/navigation";

import { tbilisiCameraSeo } from "@/lib/priority-service-seo";
import LocalServiceLandingView from "@/components/pages/LocalServiceLandingView";
import LocalServiceSiblingLinks from "@/components/pages/LocalServiceSiblingLinks";
import { confirmBackendResourceNotFound } from "@/lib/backend-resource-status";
import {
    getLocalServiceLanding,
    getLocalServiceLandings,
} from "@/lib/local-service-landings";
import { clampMetaDescription, createMetadata, withSiteTitle } from "@/lib/seo";
import { getSiteSettings } from "@/lib/site-settings";

type LocalServicePageProps = {
    params: Promise<{ slug: string; location: string }>;
};

export async function generateMetadata({
    params,
}: LocalServicePageProps): Promise<Metadata> {
    const { slug, location } = await params;
    const [{ branding, locale }, landing] = await Promise.all([
        getSiteSettings(),
        getLocalServiceLanding(slug, location),
    ]);

    if (!landing) {
        await confirmBackendResourceNotFound(
            `/local-service-landings/${encodeURIComponent(slug)}/${encodeURIComponent(location)}`,
            { locale },
        );

        return {
            title: withSiteTitle("Page not found", branding.siteName),
            robots: { index: false, follow: false },
        };
    }

    const tbilisi = locale === "ka" && location === "tbilisi";
    const titles: Record<string, string> = {
        "barrier-gate-installation": "შლაგბაუმის მონტაჟი თბილისში — ფასი და მართვის გზები",
        "security-camera-installation": tbilisiCameraSeo.title,
        "low-voltage-cabling": "სტრუქტურირებული საკაბელო სისტემები თბილისში | სუსტი დენები",
        "intercom-access-control-installation": "დომოფონის მონტაჟი თბილისში — ფასები და დაშვების კონტროლი",
    };
    const localTitle = tbilisi ? titles[slug] : undefined;
    const cameraCopy = tbilisi && slug === "security-camera-installation" ? tbilisiCameraSeo : undefined;
    return createMetadata({
        title: localTitle || landing.seo?.title || landing.title,
        description: clampMetaDescription(
            cameraCopy?.description || landing.seo?.description || landing.excerpt || landing.content,
        ),
        path: `/services/${landing.service.slug}/${landing.locationSlug}`,
        locale,
        keywords: landing.seo?.keywords?.length
            ? landing.seo.keywords
            : landing.keywords,
        image:
            landing.seo?.image ||
            landing.service.heroImage ||
            branding.defaultImage ||
            undefined,
        siteName: branding.siteName,
        noindex: Boolean(landing.seo?.noindex),
        canonical: landing.seo?.canonical,
        availableLocales: landing.availableLocales?.length
            ? landing.availableLocales
            : [locale],
        ogTitle: cameraCopy?.title || landing.seo?.og?.title,
        ogDescription: cameraCopy?.description || landing.seo?.og?.description,
    });
}

export default async function LocalServicePage({
    params,
}: LocalServicePageProps) {
    const { slug, location } = await params;
    const [{ locale }, landing, siblings] = await Promise.all([
        getSiteSettings(),
        getLocalServiceLanding(slug, location),
        getLocalServiceLandings(slug),
    ]);

    if (!landing) {
        await confirmBackendResourceNotFound(
            `/local-service-landings/${encodeURIComponent(slug)}/${encodeURIComponent(location)}`,
            { locale },
        );
        notFound();
    }

    return (
        <>
            <LocalServiceLandingView landing={landing} locale={locale} />
            <LocalServiceSiblingLinks
                currentLocation={landing.locationSlug}
                locale={locale}
                serviceSlug={landing.service.slug}
                siblings={siblings}
            />
        </>
    );
}
