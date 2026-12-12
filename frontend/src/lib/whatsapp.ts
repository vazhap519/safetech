export function normalizeWhatsAppPhone(value?: string | null): string {
    let digits = value?.replace(/[^\d]/g, "") || "";

    if (!digits) return "";

    if (digits.startsWith("00")) {
        digits = digits.slice(2);
    }

    if (/^(?:5\d{8}|32\d{7})$/.test(digits)) {
        return `995${digits}`;
    }

    const zeroPrefixedLocal = digits.match(/^0(5\d{8}|32\d{7})$/);
    if (zeroPrefixedLocal) {
        return `995${zeroPrefixedLocal[1]}`;
    }

    return digits;
}

export function buildWhatsAppUrl(
    phone?: string | null,
    message?: string | null,
): string {
    const normalizedPhone = normalizeWhatsAppPhone(phone);

    if (!normalizedPhone) return "";

    const text = typeof message === "string" ? message : "";

    return `https://wa.me/${normalizedPhone}${
        text ? `?text=${encodeURIComponent(text)}` : ""
    }`;
}
