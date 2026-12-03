export function toPhoneHref(phone: string) {
    const cleaned = phone.replace(/[^\d+]/g, "");
    if (!cleaned) return "";

    if (!cleaned.startsWith("+") && /^(?:5\d{8}|32\d{7})$/.test(cleaned)) {
        return `tel:+995${cleaned}`;
    }

    return `tel:${cleaned}`;
}

export function toEmailHref(email: string) {
    return `mailto:${email.trim()}`;
}
