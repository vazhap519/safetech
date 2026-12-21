import SocialIcon from "@/components/ui/SocialIcon";
import Brand from "@/components/Navbar/Brand";
import TranslatedText from "@/components/i18n/TranslatedText";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { buildWhatsAppUrl } from "@/lib/whatsapp";
import type { SiteSocialLink } from "@/lib/site-settings";

type FooterBranding = {
    siteName: string;
    tagline: string;
    logo: string | null;
    footerLogo: string | null;
};

type FooterContactDetails = {
    whatsapp: string;
    whatsappEnabled: boolean;
    whatsappMessage: string;
};

type FooterDescriptionProps = {
    branding: FooterBranding;
    contact: FooterContactDetails;
    socialLinks: SiteSocialLink[];
};

export default function FooterDescription({
    branding,
    contact,
    socialLinks,
}: FooterDescriptionProps) {
    const siteName = branding.siteName;
    const logo = branding.footerLogo || branding.logo;
    const footerSocialLinks = socialLinks.filter(
        (item) => item.network !== "whatsapp",
    );
    const whatsappHref = contact.whatsappEnabled
        ? buildWhatsAppUrl(contact.whatsapp, contact.whatsappMessage)
        : "";

    if (whatsappHref) {
        footerSocialLinks.push({
            network: "whatsapp",
            label: "WhatsApp",
            href: whatsappHref,
            openInNewTab: true,
        });
    }

    if (!logo && !siteName && !branding.tagline && !footerSocialLinks.length) {
        return null;
    }

    return (
        <div className="space-y-4">
            <div className="space-y-3">
                {logo || siteName ? (
                    <LocalizedLink
                        aria-label={siteName || "SafeTech"}
                        className="inline-flex min-h-11 items-center"
                        href="/"
                        prefetch={false}
                    >
                        <Brand stacked />
                    </LocalizedLink>
                ) : null}
                {branding.tagline ? (
                    <p className="max-w-sm text-[15px] leading-7 text-on-surface-variant">
                        <TranslatedText
                            fallback={branding.tagline}
                            translationKey="footer.tagline"
                        />
                    </p>
                ) : null}
            </div>
            {footerSocialLinks.length ? (
                <div aria-label={siteName} className="flex flex-wrap items-center gap-3">
                    {footerSocialLinks.map(
                        ({ network, label, href, openInNewTab }, index) => (
                            <a
                                aria-label={[siteName, label]
                                    .filter(Boolean)
                                    .join(" - ")}
                                className="grid size-10 place-items-center rounded-full border border-white/10 bg-white/5 text-on-surface-variant transition-all hover:-translate-y-1 hover:border-secondary/50 hover:bg-secondary/10 hover:text-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                                href={href}
                                key={`${network}-${href}-${index}`}
                                rel={openInNewTab ? "noopener noreferrer" : undefined}
                                target={openInNewTab ? "_blank" : undefined}
                                title={label}
                            >
                                <SocialIcon network={network} />
                            </a>
                        ),
                    )}
                </div>
            ) : null}
        </div>
    );
}
