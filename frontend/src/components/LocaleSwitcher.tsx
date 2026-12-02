"use client";

import Link from "next/link";
import { usePathname, useSearchParams } from "next/navigation";

import { useLocalization } from "@/components/providers/LocalizationProvider";
import {
    localeLabels,
    localizePath,
    supportedLocales,
} from "@/lib/locales";

type LocaleSwitcherProps = {
    variant?: "header" | "footer";
};

export default function LocaleSwitcher({
    variant = "footer",
}: LocaleSwitcherProps) {
    const { locale: activeLocale } = useLocalization();
    const pathname = usePathname();
    const searchParams = useSearchParams();

    const wrapperClassName =
        variant === "header"
            ? "flex items-center gap-1 rounded-full border border-outline-variant/30 bg-surface-container/60 p-1"
            : "flex gap-unit-md";

    return (
        <div className={wrapperClassName}>
            {supportedLocales.map((locale) => {
                const isActive = locale === activeLocale;
                const query = searchParams.toString();
                const currentPath = pathname || "/";
                const nextPath = localizePath(
                    query ? `${currentPath}?${query}` : currentPath,
                    locale,
                );
                const href = !isActive && /^\/blog(?:\/|$)/.test(currentPath)
                    ? localizePath("/", locale)
                    : nextPath;
                const className =
                    variant === "header"
                        ? isActive
                            ? "inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-full bg-primary px-3 py-1.5 text-xs font-semibold text-on-primary"
                            : "inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-full px-3 py-1.5 text-xs font-medium text-on-surface-variant transition-colors hover:text-on-surface"
                        : isActive
                          ? "text-on-surface"
                          : "text-on-surface-variant transition-colors hover:text-on-surface";
                const label =
                    variant === "header"
                        ? locale.toUpperCase()
                        : localeLabels[locale];
                const style =
                    variant === "header"
                        ? { minHeight: 44, minWidth: 44 }
                        : undefined;

                return isActive ? (
                    <span
                        aria-current="page"
                        className={className}
                        key={locale}
                        style={style}
                    >
                        {label}
                    </span>
                ) : (
                    <Link
                        className={className}
                        href={href}
                        key={locale}
                        prefetch
                        replace
                        scroll={false}
                        style={style}
                    >
                        {label}
                    </Link>
                );
            })}
        </div>
    );
}
