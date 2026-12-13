"use client";

import { trackEvent } from "@/lib/analytics";
import { hasAnalyticsConsent } from "@/lib/consent";
import { normalizeLocale, stripLocalePrefix } from "@/lib/locales";

export type AnalyticsEventType =
    | "service_view"
    | "whatsapp_click"
    | "phone_click"
    | "email_click"
    | "consultation_open"
    | "lead_created"
    | "ai_open"
    | "ai_message";

type AnalyticsPayload = {
    eventType: AnalyticsEventType;
    serviceSlug?: string | null;
    pagePath?: string | null;
    locale?: string | null;
    meta?: Record<string, string | number | boolean>;
};

const VISITOR_STORAGE_KEY = "safetech_visitor_id";

function generateVisitorId() {
    if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
        return crypto.randomUUID();
    }

    return `visitor-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function getVisitorId() {
    if (typeof window === "undefined") {
        return null;
    }

    try {
        const existing = window.localStorage.getItem(VISITOR_STORAGE_KEY);

        if (existing) {
            return existing;
        }

        const visitorId = generateVisitorId();
        window.localStorage.setItem(VISITOR_STORAGE_KEY, visitorId);

        return visitorId;
    } catch {
        return generateVisitorId();
    }
}

export function getCurrentPagePath() {
    if (typeof window === "undefined") {
        return null;
    }

    return window.location.pathname;
}

function extractServiceSlugFromPath(pagePath?: string | null) {
    if (!pagePath) {
        return null;
    }

    const match = stripLocalePrefix(pagePath).match(/^\/services\/([^/?#]+)\/?$/);

    return match?.[1] ?? null;
}

function buildRequestBody(payload: AnalyticsPayload) {
    const pagePath = payload.pagePath ?? getCurrentPagePath();
    const serviceSlug = payload.serviceSlug ?? extractServiceSlugFromPath(pagePath);

    return JSON.stringify({
        event_type: payload.eventType,
        service_slug: serviceSlug,
        page_path: pagePath,
        locale:
            payload.locale ||
            (typeof document !== "undefined"
                ? normalizeLocale(document.documentElement.lang)
                : undefined),
        visitor_id: getVisitorId(),
        meta: payload.meta,
    });
}

function sendAnalyticsEvent(
    payload: AnalyticsPayload,
    options?: { immediate?: boolean },
) {
    if (typeof window === "undefined" || !hasAnalyticsConsent()) {
        return false;
    }

    const body = buildRequestBody(payload);
    const url = "/api/analytics/events";

    if (options?.immediate && typeof navigator.sendBeacon === "function") {
        const blob = new Blob([body], { type: "application/json" });

        navigator.sendBeacon(url, blob);

        return true;
    }

    void fetch(url, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
        },
        body,
        keepalive: options?.immediate ?? false,
    }).catch(() => undefined);

    return true;
}

export function trackInternalEvent(
    eventType: AnalyticsEventType,
    options: Omit<AnalyticsPayload, "eventType"> = {},
    immediate = false,
) {
    return sendAnalyticsEvent(
        { eventType, ...options },
        immediate ? { immediate: true } : undefined,
    );
}

export function trackServiceView(serviceSlug: string, pagePath?: string | null) {
    return trackInternalEvent("service_view", { serviceSlug, pagePath });
}

export function trackWhatsAppClick(
    pagePath?: string | null,
    context?: {
        package_slug?: string;
        service_slug?: string;
    },
) {
    const eventParams = {
        method: "whatsapp",
        ...(context?.package_slug ? { package_slug: context.package_slug } : {}),
        ...(context?.service_slug ? { service_slug: context.service_slug } : {}),
    };

    trackEvent("contact", eventParams);

    return trackInternalEvent(
        "whatsapp_click",
        {
            pagePath,
            serviceSlug: context?.service_slug,
            meta: context?.package_slug
                ? { package_slug: context.package_slug }
                : undefined,
        },
        true,
    );
}

export function trackContactClick(
    method: "phone" | "email",
    pagePath?: string | null,
) {
    return trackInternalEvent(
        method === "phone" ? "phone_click" : "email_click",
        { pagePath, meta: { method } },
        true,
    );
}

export function trackConsultationOpen(pagePath?: string | null) {
    return trackInternalEvent("consultation_open", { pagePath });
}

export function trackLeadCreated(
    source: string,
    serviceSlug?: string | null,
    pagePath?: string | null,
) {
    return trackInternalEvent(
        "lead_created",
        {
            serviceSlug,
            pagePath,
            meta: { source },
        },
        true,
    );
}

export function trackAiEvent(
    eventType: "ai_open" | "ai_message",
    pagePath?: string | null,
) {
    return trackInternalEvent(eventType, { pagePath });
}
