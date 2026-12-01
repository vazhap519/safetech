import { ArrowRight } from "lucide-react";

import Image from "@/components/ui/Image";
import Icon from "@/components/ui/Icon";
import LocalizedLink from "@/components/ui/LocalizedLink";
import Typography from "@/components/ui/Typography";
import { CARD_ACTION_CLASS } from "@/components/ui/cardAction";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

type FeaturedService = {
    description: string;
    slug: string;
    title: string;
    image?: string | null;
    heroImage?: string | null;
    icon?: string | null;
};

export default async function FeaturedCardComponent({
    service,
}: {
    service: FeaturedService;
}) {
    const { locale, translations } = await getSiteSettings();
    const detailsLabel = translateText(
        translations,
        "common.readMore",
        locale,
        { ka: "დეტალურად", en: "View details", ru: "Подробнее" },
    );
    const imageAlt = translateText(
        translations,
        "services.featured.card.imageAlt",
        locale,
        service.title,
    );

    if (!service.slug || (!service.title && !service.description)) return null;

    const serviceImage = service.image || service.heroImage;

    return (
        <article className="group relative aspect-[4/5] overflow-hidden rounded-lg border border-outline-variant/20">
            {serviceImage ? (
                <Image
                    alt={imageAlt || service.title}
                    className="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-110"
                    sizes="(max-width: 768px) 100vw, 50vw"
                    src={serviceImage}
                />
            ) : (
                <div className="absolute inset-0 bg-gradient-to-br from-primary-container/35 via-surface-container to-secondary-container/25">
                    <Icon
                        aria-hidden="true"
                        className="absolute right-unit-lg top-unit-lg text-[88px] text-secondary/30 transition-transform duration-700 group-hover:scale-110 group-hover:text-secondary/45"
                        name={service.icon || "settings"}
                    />
                </div>
            )}
            <div className="absolute inset-0 bg-gradient-to-t from-background via-background/70 to-transparent" />
            <div className="absolute inset-x-0 bottom-0 flex flex-col p-unit-lg">
                {service.title ? (
                    <Typography
                        as="h3"
                        className="mb-2 line-clamp-2 font-headline-md text-headline-md text-white"
                        variant="why-component-header"
                    >
                        <LocalizedLink
                            className="transition-colors hover:text-secondary"
                            href={`/services/${service.slug}`}
                            prefetch={false}
                        >
                            {service.title}
                        </LocalizedLink>
                    </Typography>
                ) : null}
                {service.description ? (
                    <Typography
                        as="p"
                        className="font-body-md text-body-md text-white/80"
                        variant="description"
                    >
                        {service.description}
                    </Typography>
                ) : null}
                {detailsLabel ? (
                    <LocalizedLink
                        aria-label={`${detailsLabel}: ${service.title || service.slug}`}
                        className={`${CARD_ACTION_CLASS} group mt-4`}
                        href={`/services/${service.slug}`}
                        prefetch={false}
                    >
                        <span>{detailsLabel}</span>
                        <ArrowRight
                            aria-hidden="true"
                            className="h-4 w-4 shrink-0 transition-transform group-hover:translate-x-1"
                        />
                    </LocalizedLink>
                ) : null}
            </div>
        </article>
    );
}
