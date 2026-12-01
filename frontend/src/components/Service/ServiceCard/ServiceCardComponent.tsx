"use client";

import { ArrowRight } from "lucide-react";

import { useLocalization } from "@/components/providers/LocalizationProvider";
import { CARD_ACTION_CLASS } from "@/components/ui/cardAction";
import Icon from "@/components/ui/Icon";
import LocalizedLink from "@/components/ui/LocalizedLink";

type Service = {
    slug: string;
    title: string;
    description: string;
    icon: string;
};

type Props = {
    service: Service;
};

export default function ServiceCardComponent({ service }: Props) {
    const { t } = useLocalization();
    const readMoreLabel = t("common.readMore", {
        ka: "დეტალურად",
        en: "View details",
        ru: "Подробнее",
    });

    return (
        <div className="glass-card flex h-full flex-col justify-between rounded-lg p-unit-lg">
            <div>
                <div className="mb-unit-md flex h-12 w-12 items-center justify-center rounded-lg bg-primary/10">
                    <Icon className="text-[28px] text-primary" name={service.icon} />
                </div>

                {service.title ? (
                    <h3 className="mb-unit-sm line-clamp-2 break-words font-headline-md text-headline-md">
                        {service.slug ? (
                            <LocalizedLink
                                className="transition-colors hover:text-secondary"
                                href={`/services/${service.slug}`}
                                prefetch={false}
                            >
                                {service.title}
                            </LocalizedLink>
                        ) : (
                            service.title
                        )}
                    </h3>
                ) : null}

                {service.description ? (
                    <p className="mb-unit-lg break-words font-body-md text-body-md text-on-surface-variant">
                        {service.description}
                    </p>
                ) : null}
            </div>

            {service.slug && readMoreLabel ? (
                <LocalizedLink
                    aria-label={`${readMoreLabel}: ${service.title || service.slug}`}
                    className={`${CARD_ACTION_CLASS} group mt-auto`}
                    href={`/services/${service.slug}`}
                    prefetch={false}
                >
                    <span>{readMoreLabel}</span>
                    <ArrowRight
                        aria-hidden="true"
                        className="h-4 w-4 shrink-0 transition-transform group-hover:translate-x-1"
                    />
                </LocalizedLink>
            ) : null}
        </div>
    );
}
