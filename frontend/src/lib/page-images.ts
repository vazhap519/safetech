import "server-only";

import { cache } from "react";

import { getBackendContent, maybeBackendAsset } from "@/lib/backend";

export type PageImages = {
    homeHero: string | null;
    homeInfrastructure: string | null;
    servicesHero: string | null;
    projectsHero: string | null;
    aboutStory: string | null;
    contactIntro: string | null;
    contactSupport: string | null;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === "object" && value !== null && !Array.isArray(value);
}

function mediaUrl(branding: Record<string, unknown>, key: string): string | null {
    const value = branding[key];

    return typeof value === "string" && value.trim()
        ? maybeBackendAsset(value.trim())
        : null;
}

const DEFAULT_SERVICES_HERO = "/images/services-hero.webp";
const DEFAULT_PROJECTS_HERO = "/images/projects-hero.webp";

function normalizedAssetName(url: string | null): string {
    if (!url) return "";

    try {
        const parsed = new URL(url, "https://safetech.ge");
        return parsed.pathname.split("/").pop()?.toLowerCase() ?? "";
    } catch {
        return url.toLowerCase();
    }
}

function resolveDistinctHero(
    candidate: string | null,
    homeHero: string | null,
    fallback: string,
): string {
    if (!candidate) return fallback;

    if (
        homeHero &&
        (candidate === homeHero ||
            (normalizedAssetName(candidate) !== "" &&
                normalizedAssetName(candidate) ===
                    normalizedAssetName(homeHero)))
    ) {
        return fallback;
    }

    return candidate;
}

export const getPageImages = cache(async (): Promise<PageImages> => {
    const content = await getBackendContent();
    const settings = isRecord(content.settings) ? content.settings : {};
    const branding = isRecord(settings.branding) ? settings.branding : {};
    const homeHero = mediaUrl(branding, "home_hero");

    return {
        homeHero,
        homeInfrastructure: mediaUrl(branding, "home_infrastructure"),
        servicesHero: resolveDistinctHero(
            mediaUrl(branding, "services_hero"),
            homeHero,
            DEFAULT_SERVICES_HERO,
        ),
        projectsHero: resolveDistinctHero(
            mediaUrl(branding, "projects_hero"),
            homeHero,
            DEFAULT_PROJECTS_HERO,
        ),
        aboutStory: mediaUrl(branding, "about_story"),
        contactIntro: mediaUrl(branding, "contact_intro"),
        contactSupport: mediaUrl(branding, "contact_support"),
    };
});
