import Script from "next/script";

import ConsentSettingsButton from "@/components/analytics/ConsentSettingsButton";
import FooterCopy from "@/components/Footer/components/FooterCopy";
import TranslatedText from "@/components/i18n/TranslatedText";
import LocalizedLink from "@/components/ui/LocalizedLink";

function extractTopGeSiteId(code: string): string | null {
    const trimmed = code.trim();
    if (!trimmed) {
        return null;
    }

    if (/^\d{3,10}$/.test(trimmed)) {
        return trimmed;
    }

    const match = trimmed.match(/data-site-id=["'](\d{3,10})["']/i);
    if (match && trimmed.includes("counter.top.ge/counter.js")) {
        return match[1];
    }

    return null;
}

export default async function FooterBottom({
    footerCounterCode = "",
    marketingEnabled = false,
}: {
    footerCounterCode?: string;
    marketingEnabled?: boolean;
}) {
    const topGeSiteId = extractTopGeSiteId(footerCounterCode);

    return (
        <div className="mx-auto mt-10 flex max-w-container-max flex-col items-center gap-unit-sm border-t border-outline-variant/10 px-5 pt-6 text-center font-label-md text-sm text-on-surface-variant sm:flex-row sm:justify-between sm:text-left md:px-8 xl:px-14">
            <div className="flex flex-col items-center gap-2 sm:flex-row sm:items-center">
                <FooterCopy />
                {topGeSiteId ? (
                    <div className="flex min-h-5 items-center justify-center">
                        <div
                            data-site-id={topGeSiteId}
                            id="top-ge-counter-container"
                        />
                        <Script
                            src="https://counter.top.ge/counter.js"
                            strategy="afterInteractive"
                        />
                    </div>
                ) : null}
            </div>
            <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 sm:justify-end">
                <LocalizedLink
                    className="underline-offset-4 transition-colors hover:text-on-surface hover:underline focus-visible:underline"
                    href="/privacy"
                >
                    <TranslatedText
                        fallback={{
                            ka: "კონფიდენციალურობა",
                            en: "Privacy",
                            ru: "Конфиденциальность",
                        }}
                        translationKey="footer.legal.privacy"
                    />
                </LocalizedLink>
                <LocalizedLink
                    className="underline-offset-4 transition-colors hover:text-on-surface hover:underline focus-visible:underline"
                    href="/terms"
                >
                    <TranslatedText
                        fallback={{
                            ka: "პირობები",
                            en: "Terms",
                            ru: "Условия",
                        }}
                        translationKey="footer.legal.terms"
                    />
                </LocalizedLink>
                <ConsentSettingsButton enabled={marketingEnabled} />
            </div>
        </div>
    );
}
