"use client";

import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    type ReactNode,
} from "react";
import { usePathname } from "next/navigation";

import {
    getLanguageTag,
    getLocaleFromPath,
    type Locale,
} from "@/lib/locales";
import {
    createTranslator,
    type TranslationFallback,
    type TranslationMap,
} from "@/lib/translations";

type LocalizationContextValue = {
    primaryPhone: string;
    locale: Locale;
    translations: TranslationMap;
    t: (key: string, fallback: TranslationFallback) => string;
};

const LocalizationContext = createContext<LocalizationContextValue | null>(null);

export default function LocalizationProvider({
    children,
    primaryPhone = "",
    locale,
    translations,
}: {
    children: ReactNode;
    primaryPhone?: string;
    locale: Locale;
    translations: TranslationMap;
}) {
    const pathname = usePathname();
    const activeLocale = pathname ? getLocaleFromPath(pathname) : locale;
    const value = useMemo(
        () => ({
            locale: activeLocale,
            primaryPhone,
            translations,
            t: createTranslator(translations, activeLocale),
        }),
        [activeLocale, translations, primaryPhone],
    );

    useEffect(() => {
        document.documentElement.lang = getLanguageTag(activeLocale);
    }, [activeLocale]);

    return (
        <LocalizationContext.Provider value={value}>
            {children}
        </LocalizationContext.Provider>
    );
}

export function useLocalization() {
    const context = useContext(LocalizationContext);

    if (!context) {
        throw new Error(
            "useLocalization must be used within LocalizationProvider.",
        );
    }

    return context;
}
