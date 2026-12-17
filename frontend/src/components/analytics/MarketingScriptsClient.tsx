"use client";

import { useEffect, useRef } from "react";
import Script from "next/script";
import { usePathname } from "next/navigation";

import {
    captureCampaignAttribution,
    withAnalyticsContext,
} from "@/lib/analytics";

declare global {
    interface Window {
        dataLayer?: unknown[];
        fbq?: (...args: unknown[]) => void;
        _fbq?: (...args: unknown[]) => void;
    }
}

function validId(value: string | undefined, pattern: RegExp) {
    const normalized = value?.trim() ?? "";
    return pattern.test(normalized) ? normalized : "";
}

function MarketingRouteTracker({
    googleTagManagerId,
    googleAnalyticsId,
    metaPixelId,
}: {
    googleTagManagerId: string;
    googleAnalyticsId: string;
    metaPixelId: string;
}) {
    const pathname = usePathname() || "/";
    const previousPath = useRef<string | null>(null);

    useEffect(() => {
        if (previousPath.current === null) {
            previousPath.current = pathname;
            return;
        }

        if (previousPath.current === pathname) return;
        previousPath.current = pathname;
        const pageViewParameters = withAnalyticsContext({
            page_location: window.location.href,
            page_path: pathname,
            page_title: document.title,
        });

        if (googleTagManagerId) {
            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({
                event: "virtual_page_view",
                ...pageViewParameters,
            });
        } else if (googleAnalyticsId && window.gtag) {
            window.gtag("event", "page_view", pageViewParameters);
        }

        if (metaPixelId && window.fbq) {
            window.fbq("track", "PageView");
        }
    }, [googleAnalyticsId, googleTagManagerId, metaPixelId, pathname]);

    return null;
}

export default function MarketingScriptsClient({
    googleTagManagerId,
    googleAnalyticsId,
    metaPixelId,
}: {
    googleTagManagerId?: string;
    googleAnalyticsId?: string;
    metaPixelId?: string;
}) {
    const configuredContainer = validId(googleTagManagerId, /^GTM-[A-Z0-9]+$/i);
    const gaId = validId(googleAnalyticsId, /^G-[A-Z0-9]+$/i);
    // The published SafeTech container has no GA tag. Use one delivery path
    // until the container is configured and explicitly enabled at build time.
    const directAnalytics = gaId && configuredContainer === "GTM-PHSJ3MHV" &&
        process.env.NEXT_PUBLIC_ANALYTICS_VIA_GTM !== "true";
    const gtmId = directAnalytics ? "" : configuredContainer;
    const pixelId = validId(metaPixelId, /^\d{5,30}$/);

    useEffect(() => {
        captureCampaignAttribution();
    }, []);

    return (
        <>
            {gtmId ? (
                <Script id="google-tag-manager" strategy="afterInteractive">
                    {`gtag('consent','update',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted'});(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','${gtmId}');`}
                </Script>
            ) : null}

            {/* GTM owns GA/Ads tags when configured. Loading gtag.js as well
                duplicates page views and adds substantial main-thread work. */}
            {gaId && !gtmId ? (
                <>
                    <Script
                        id="google-analytics-library"
                        src={`https://www.googletagmanager.com/gtag/js?id=${gaId}`}
                        strategy="afterInteractive"
                    />
                    <Script id="google-analytics-consent" strategy="afterInteractive">
                        {`window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments)};gtag('js',new Date());gtag('consent','update',{analytics_storage:'granted'});gtag('config','${gaId}',{anonymize_ip:true,send_page_view:true});`}
                    </Script>
                </>
            ) : null}

            {pixelId ? (
                <Script id="meta-pixel" strategy="lazyOnload">
                    {`!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','${pixelId}');fbq('track','PageView');`}
                </Script>
            ) : null}

            <MarketingRouteTracker
                googleAnalyticsId={gaId}
                googleTagManagerId={gtmId}
                metaPixelId={pixelId}
            />
        </>
    );
}
