import {
    getLanguageTag,
    supportedLocales,
    TARGET_COUNTRY_CODE,
    TARGET_COUNTRY_NAME,
} from "@/lib/locales";
import { absoluteSiteUrl, DEFAULT_SOCIAL_IMAGE } from "@/lib/seo";

type OrganizationContact = {
    phone?: string;
    phones?: string[];
    email?: string;
    address?: string;
    hours?: string;
};

type OrganizationBranding = {
    logo?: string | null;
    footerLogo?: string | null;
    defaultImage?: string | null;
};

const DEFAULT_BUSINESS_PHONES = ["+995 571 430 169", "+995 557 316 310"];
const SERVED_CITIES = [
    { "@type": "City", name: "Tbilisi" },
    { "@type": "City", name: "Khashuri" },
    { "@type": "City", name: "Borjomi" },
    { "@type": "City", name: "Bakuriani" },
];

export function buildOrganizationEntity({
    branding,
    contact,
    contactType,
    description,
    siteName,
    socialUrls = [],
    url,
}: {
    branding: OrganizationBranding;
    contact: OrganizationContact;
    contactType: "customer support" | "sales";
    description?: string;
    siteName: string;
    socialUrls?: string[];
    url: string;
}): Record<string, unknown> {
    const logo = absoluteSiteUrl(
        branding.logo ||
            branding.footerLogo ||
            branding.defaultImage ||
            DEFAULT_SOCIAL_IMAGE,
    );
    const configuredPhones = [
        ...(contact.phones ?? []),
        ...(contact.phone ? [contact.phone] : []),
    ].filter(Boolean);
    const uniquePhones = [
        ...new Set(
            configuredPhones.length
                ? configuredPhones
                : DEFAULT_BUSINESS_PHONES,
        ),
    ];
    const primaryPhone = uniquePhones[0];
    const availableLanguage = supportedLocales.map(getLanguageTag);
    const contactPoint = uniquePhones.map((phone) => ({
        "@type": "ContactPoint",
        contactType,
        telephone: phone,
        ...(contact.email ? { email: contact.email } : {}),
        areaServed: TARGET_COUNTRY_CODE,
        availableLanguage,
    }));

    return {
        "@type": ["LocalBusiness", "ProfessionalService", "Organization"],
        name: siteName,
        url,
        logo,
        image: logo,
        areaServed: {
            "@type": "Country",
            name: TARGET_COUNTRY_NAME,
            identifier: TARGET_COUNTRY_CODE,
        },
        serviceArea: SERVED_CITIES,
        ...(description ? { description } : {}),
        ...(primaryPhone ? { telephone: primaryPhone } : {}),
        ...(contact.email ? { email: contact.email } : {}),
        address: {
            "@type": "PostalAddress",
            ...(contact.address ? { streetAddress: contact.address } : {}),
            addressLocality: "Tbilisi",
            addressCountry: TARGET_COUNTRY_CODE,
        },
        openingHours: "Mo-Sa 09:30-19:00",
        openingHoursSpecification: [
            {
                "@type": "OpeningHoursSpecification",
                dayOfWeek: [
                    "Monday",
                    "Tuesday",
                    "Wednesday",
                    "Thursday",
                    "Friday",
                    "Saturday",
                ],
                opens: "09:30",
                closes: "19:00",
            },
        ],
        contactPoint,
        ...(socialUrls.length ? { sameAs: socialUrls } : {}),
    };
}
