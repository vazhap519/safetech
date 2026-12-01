export type NavItem = {
    href: string;
    key: string;
    fallback: {
        ka: string;
        en: string;
        ru: string;
    };
};

export type HeaderNavItem = NavItem & {
    children?: readonly NavItem[];
};

const basePrimaryNavigation: readonly NavItem[] = [
    {
        href: "/",
        key: "nav.home",
        fallback: { ka: "მთავარი", en: "Home", ru: "Главная" },
    },
    {
        href: "/about",
        key: "nav.about",
        fallback: { ka: "ჩვენ შესახებ", en: "About", ru: "О нас" },
    },
    {
        href: "/services",
        key: "nav.services",
        fallback: { ka: "სერვისები", en: "Services", ru: "Услуги" },
    },
    {
        href: "/projects",
        key: "nav.projects",
        fallback: { ka: "პროექტები", en: "Projects", ru: "Проекты" },
    },
    {
        href: "/calculators",
        key: "nav.calculators",
        fallback: { ka: "კალკულატორები", en: "Calculators", ru: "Калькуляторы" },
    },
    {
        href: "/packages",
        key: "nav.packages",
        fallback: { ka: "კომპლექტაციები", en: "Packages", ru: "Комплекты" },
    },
    {
        href: "/solutions",
        key: "nav.solutions",
        fallback: { ka: "გადაწყვეტილებები", en: "Solutions", ru: "Решения" },
    },
    {
        href: "/contact",
        key: "nav.contact",
        fallback: { ka: "კონტაქტი", en: "Contact", ru: "Контакты" },
    },
];

const headerNavigation: readonly HeaderNavItem[] = [
    {
        href: "/",
        key: "nav.home",
        fallback: { ka: "მთავარი", en: "Home", ru: "Главная" },
    },
    {
        href: "/services",
        key: "nav.services",
        fallback: { ka: "სერვისები", en: "Services", ru: "Услуги" },
    },
    {
        href: "/projects",
        key: "nav.projects",
        fallback: { ka: "პროექტები", en: "Projects", ru: "Проекты" },
    },
    {
        href: "/solutions",
        key: "nav.solutions",
        fallback: { ka: "გადაწყვეტილებები", en: "Solutions", ru: "Решения" },
        children: [
            {
                href: "/solutions",
                key: "nav.solutions.overview",
                fallback: {
                    ka: "ყველა გადაწყვეტილება",
                    en: "All Solutions",
                    ru: "Все решения",
                },
            },
            {
                href: "/calculators",
                key: "nav.calculators",
                fallback: {
                    ka: "კალკულატორები",
                    en: "Calculators",
                    ru: "Калькуляторы",
                },
            },
            {
                href: "/packages",
                key: "nav.packages",
                fallback: {
                    ka: "კომპლექტაციები",
                    en: "Packages",
                    ru: "Комплекты",
                },
            },
            {
                href: "/about",
                key: "nav.about",
                fallback: { ka: "ჩვენ შესახებ", en: "About", ru: "О нас" },
            },
        ],
    },
    {
        href: "/contact",
        key: "nav.contact",
        fallback: { ka: "კონტაქტი", en: "Contact", ru: "Контакты" },
    },
];

export function buildPrimaryNavigation() {
    return basePrimaryNavigation;
}

export function buildHeaderNavigation() {
    return headerNavigation;
}

export function buildFooterNavigation() {
    return basePrimaryNavigation;
}

export const primaryNavigation = basePrimaryNavigation;
