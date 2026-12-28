import { ElementType, HTMLAttributes, ReactNode } from "react";
import clsx from "clsx";

type TypographyVariant =
    | "hero"
    | "section-title"
    | "cta-title"
    | "contact-title"
    | "contact-intro-title"
    | "contact-support-title"
    | "contact-faq"
    | "contact-final-cta"
    | "contact-final"
    | "footer-title"
    | "description"
    | "section-description"
    | "why-component-header"
    | "[slug]-hero"
    | "step-title"
    | "step-description";

type TypographyProps = HTMLAttributes<HTMLElement> & {
    as?: ElementType;
    children: ReactNode;
    variant?: TypographyVariant;
};

const variantClasses: Record<TypographyVariant, string> = {
    "step-title": "mb-2 font-headline-md text-xl",
    "step-description":
        "font-body-md text-body-md leading-relaxed text-on-surface-variant",
    "footer-title":
        "font-label-md text-[15px] font-semibold text-primary",
    "why-component-header":
        "mb-2 font-headline-md text-xl sm:text-[22px]",
    "[slug]-hero":
        "mb-6 font-display text-[32px] font-semibold leading-[1.16] sm:text-[40px] md:text-[48px] lg:text-[54px]",
    description:
        "max-w-xl font-body text-base leading-[1.7] text-on-surface-variant md:text-[17px]",
    "section-description":
        "mt-4 text-base leading-[1.7] text-on-surface-variant md:text-[17px]",
    hero:
        "font-display-lg text-[26px] font-semibold leading-[1.16] sm:text-[34px] md:text-[38px] lg:text-[42px] 2xl:text-[46px]",
    "section-title":
        "font-headline-xl text-[23px] font-semibold leading-[1.22] sm:text-[27px] md:text-[32px] lg:text-[35px]",
    "cta-title":
        "font-display-lg text-[23px] font-semibold leading-[1.18] sm:text-[29px] md:text-[35px] lg:text-[40px]",
    "contact-title":
        "mb-unit-md font-display-lg text-[26px] font-semibold leading-[1.16] text-primary sm:text-[34px] md:text-[38px] lg:text-[43px]",
    "contact-intro-title":
        "mb-unit-lg font-headline-xl text-[23px] font-semibold leading-tight text-primary sm:text-[26px] md:text-[30px] lg:text-[34px]",
    "contact-support-title":
        "mb-unit-lg font-headline-xl text-[23px] font-semibold leading-tight text-primary sm:text-[26px] md:text-[30px] lg:text-[34px]",
    "contact-faq":
        "mb-unit-xl text-center font-headline-xl text-[23px] font-semibold leading-tight text-primary sm:text-[27px] md:text-[32px] lg:text-[35px]",
    "contact-final-cta":
        "mb-6 font-display-lg text-[23px] font-semibold leading-[1.18] text-on-surface sm:text-[29px] md:text-[35px] lg:text-[40px]",
    "contact-final":
        "rounded-xl bg-primary-container px-5 py-3 text-sm font-bold text-on-primary-container transition-all duration-300 hover:-translate-y-1 hover:shadow-[0_0_30px_rgba(37,99,235,0.4)] sm:px-8 sm:text-base md:px-10 md:py-4 md:text-lg",
};

export default function Typography({
    as: Component = "p",
    children,
    className,
    variant = "section-title",
    ...props
}: TypographyProps) {
    return (
        <Component
            className={clsx(
                "min-w-0 max-w-full break-words [overflow-wrap:anywhere] text-on-surface",
                variantClasses[variant],
                className,
            )}
            {...props}
        >
            {children}
        </Component>
    );
}
