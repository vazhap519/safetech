import type { Metadata } from "next";
import {
    getLanguageTag,
    getOgLocale,
    supportedLocales,
    type Locale,
} from "@/lib/locales";
import { DEFAULT_LOCALE, localizePath } from "@/lib/locales";

export type SeoProps = {
    title: string;
    description: string;
    path: string;
    locale?: Locale;
    keywords?: string[];
    image?: string;
    siteName?: string;
    type?: "website" | "article";
    noindex?: boolean;
    canonical?: string;
    ogTitle?: string;
    ogDescription?: string;
    robotsIndex?: boolean;
    robotsFollow?: boolean;
    availableLocales?: readonly Locale[];
};

export const SITE_NAME = "SafeTech";
// Next.js intentionally skips some SVG image metadata in generated social tags.
// Keep a raster fallback so og:image and twitter:image remain present even when
// the CMS branding payload is unavailable during a deploy or cache refresh.
export const DEFAULT_SOCIAL_IMAGE = "/icon-512.png";

function resolveSiteUrl() {
    const configured = process.env.NEXT_PUBLIC_SITE_URL?.trim();
    const fallback = "https://safetech.ge";

    try {
        return new URL(configured || fallback).toString();
    } catch {
        return fallback;
    }
}

export const SITE_URL = resolveSiteUrl();

export function absoluteSiteUrl(pathOrUrl: string): string {
    return new URL(pathOrUrl, SITE_URL).toString();
}

export function absoluteLocalizedUrl(
    path: string,
    locale: Locale = DEFAULT_LOCALE,
): string {
    return absoluteSiteUrl(localizePath(path, locale));
}

export function buildLanguageAlternates(
    path: string,
    locales: readonly Locale[] = supportedLocales,
) {
    return Object.fromEntries(
        locales.map((locale) => [
            getLanguageTag(locale),
            absoluteLocalizedUrl(path, locale),
        ]),
    );
}

export function localizeHref<T extends string | { pathname?: string | null }>(
    href: T,
    locale: Locale = DEFAULT_LOCALE,
): T {
    if (typeof href === "string") {
        if (
            !href.startsWith("/") ||
            href.startsWith("//") ||
            href.startsWith("/api") ||
            href.startsWith("/admin")
        ) {
            return href;
        }

        return localizePath(href, locale) as T;
    }

    if (href && typeof href === "object" && typeof href.pathname === "string") {
        return {
            ...href,
            pathname: localizePath(href.pathname, locale),
        } as T;
    }

    return href;
}

export function withSiteTitle(title: string, siteName = SITE_NAME): string {
    const cleanTitle = cleanText(title);
    const cleanSiteName = cleanText(siteName) || SITE_NAME;

    if (!cleanTitle) return cleanSiteName;

    const brandNames = [...new Set([cleanSiteName, SITE_NAME].map(cleanText).filter(Boolean))]
        .sort((left, right) => right.length - left.length);
    const lowerBrands = brandNames.map((name) => name.toLocaleLowerCase());
    let baseTitle = cleanTitle;

    while (true) {
        const separatorMatch = baseTitle.match(/^(.*?)(?:\s*[|—-]\s*)([^|—-]+)\s*$/);
        if (!separatorMatch) break;

        const suffix = separatorMatch[2].trim().toLocaleLowerCase();
        if (!lowerBrands.includes(suffix)) break;

        baseTitle = separatorMatch[1].trim();
    }

    while (true) {
        const prefixMatch = baseTitle.match(/^(.+?)(?:\s*[|—–]\s*|\s+-\s+)(.+)$/);
        if (!prefixMatch) break;

        const prefix = prefixMatch[1].trim().toLocaleLowerCase();
        if (!lowerBrands.includes(prefix)) break;

        baseTitle = prefixMatch[2].trim();
    }

    if (!baseTitle || lowerBrands.includes(baseTitle.toLocaleLowerCase())) {
        return cleanSiteName;
    }

    const escapedSiteName = cleanSiteName.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    const containsFullSiteName = new RegExp(
        `(?:^|[\\s|—–:,\\-])${escapedSiteName}(?:$|[\\s|—–:,\\-])`,
        "i",
    ).test(baseTitle);

    if (containsFullSiteName) {
        return baseTitle;
    }

    return `${baseTitle} | ${cleanSiteName}`;
}

export function clampMetaDescription(
    value: string | null | undefined,
    maxLength = 160,
): string {
    const cleaned = cleanText(value);
    if (cleaned.length <= maxLength) {
        return cleaned;
    }

    const slice = cleaned.slice(0, maxLength - 1);
    const lastSentence = Math.max(
        slice.lastIndexOf(". "),
        slice.lastIndexOf("! "),
        slice.lastIndexOf("? "),
    );

    if (lastSentence >= 90) {
        return slice.slice(0, lastSentence + 1).trim();
    }

    const lastSpace = slice.lastIndexOf(" ");
    const trimmed = lastSpace >= 80 ? slice.slice(0, lastSpace) : slice;

    return `${trimmed.replace(/[,;:\-—–]+$/, "").trim()}…`;
}

export function createMetadata({
    title,
    description,
    path,
    locale = DEFAULT_LOCALE,
    image = DEFAULT_SOCIAL_IMAGE,
    siteName = SITE_NAME,
    type = "website",
    noindex = false,
    canonical,
    ogTitle,
    ogDescription,
    robotsIndex,
    robotsFollow,
    availableLocales,
}: SeoProps): Metadata {
    // A single CMS canonical override represents the default (KA) URL. Localized
    // pages must remain self-canonical so EN/RU are not incorrectly folded into KA.
    const url = canonical && locale === DEFAULT_LOCALE
        ? absoluteSiteUrl(canonical)
        : absoluteLocalizedUrl(path, locale);
    const resolvedSiteName = cleanText(siteName) || SITE_NAME;
    const resolvedTitle = cleanText(title) || resolvedSiteName;
    const suppliedDescription = cleanText(description);
    const genericDescription = defaultDescription(locale, resolvedSiteName);
    const resolvedDescription = suppliedDescription.length >= 20
        ? suppliedDescription
        : suppliedDescription
          ? `${suppliedDescription.replace(/[.!?]+$/, "")}. ${genericDescription}`
          : genericDescription;
    const fullTitle = withSiteTitle(resolvedTitle, resolvedSiteName);
    const socialImage = absoluteSiteUrl(image);
    const suppliedOgTitle = cleanText(ogTitle);
    const suppliedOgDescription = cleanText(ogDescription);
    const resolvedOgTitle = suppliedOgTitle.length >= 10
        ? suppliedOgTitle
        : fullTitle;
    const resolvedOgDescription = suppliedOgDescription.length >= 40
        ? suppliedOgDescription
        : resolvedDescription;
    const pageLocales = availableLocales ?? supportedLocales;
    const languageAlternates = buildLanguageAlternates(path, pageLocales);
    const alternateLocales = pageLocales
        .filter((item) => item !== locale)
        .map(getOgLocale);
    const indexAllowed = !noindex && (robotsIndex ?? true);
    const followAllowed = !noindex && (robotsFollow ?? true);

    return {
        title: {
            absolute: fullTitle,
        },
        description: resolvedDescription,
        alternates: {
            canonical: url,
            languages: {
                ...languageAlternates,
                "x-default": absoluteLocalizedUrl(
                    path,
                    pageLocales.includes(DEFAULT_LOCALE)
                        ? DEFAULT_LOCALE
                        : locale,
                ),
            },
        },
        openGraph: {
            title: resolvedOgTitle,
            description: resolvedOgDescription,
            url,
            siteName: resolvedSiteName,
            locale: getOgLocale(locale),
            alternateLocale: alternateLocales,
            type,
            images: [
                {
                    url: socialImage,
                    width: 1200,
                    height: 630,
                    alt: resolvedTitle,
                },
            ],
        },
        twitter: {
            card: "summary_large_image",
            title: resolvedOgTitle,
            description: resolvedOgDescription,
            images: [socialImage],
        },
        robots: {
            index: indexAllowed,
            follow: followAllowed,
            googleBot: {
                index: indexAllowed,
                follow: followAllowed,
                "max-image-preview": "large",
                "max-snippet": -1,
                "max-video-preview": -1,
            },
        },
    };
}

function defaultDescription(locale: Locale, siteName: string): string {
    switch (locale) {
        case "en":
            return `${siteName} provides professional IT infrastructure and security system solutions for businesses.`;
        case "ru":
            return `${siteName} предлагает профессиональные решения для IT-инфраструктуры и систем безопасности бизнеса.`;
        default:
            return `${siteName} ბიზნესს სთავაზობს IT ინფრასტრუქტურისა და უსაფრთხოების სისტემების პროფესიონალურ გადაწყვეტილებებს.`;
    }
}

function cleanText(value: unknown): string {
    return typeof value === "string"
        ? value.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim()
        : "";
}
