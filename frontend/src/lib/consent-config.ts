export const ANALYTICS_CONSENT_COOKIE = "safetech_marketing_consent";

export function isReviewInvitation(path: string) {
    return /^\/+(?:(?:ka|en|ru)\/+)?review\/+/i.test(path);
}

