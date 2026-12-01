import { ArrowRight } from "lucide-react";

import { CARD_ACTION_CLASS } from "@/components/ui/cardAction";
import Link from "next/link";
import { localizeHref } from "@/lib/seo";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

type ProjectDetailsLinkProps = {
    className?: string;
    slug: string;
};

export default async function ProjectDetailsLink({
    className = "",
    slug,
}: ProjectDetailsLinkProps) {
    const { locale, translations } = await getSiteSettings();
    const label = translateText(translations, "common.details", locale, {
        ka: "პროექტის ნახვა",
        en: "View project",
        ru: "Смотреть проект",
    });

    return (
        <Link
            className={`${CARD_ACTION_CLASS} group ${className}`.trim()}
            href={localizeHref(`/projects/${slug}`, locale)}
            prefetch={false}
        >
            <span>{label}</span>
            <ArrowRight
                aria-hidden="true"
                className="h-4 w-4 shrink-0 transition-transform group-hover:translate-x-1"
            />
        </Link>
    );
}
