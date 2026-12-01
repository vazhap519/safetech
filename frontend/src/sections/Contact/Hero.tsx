import { ArrowDown } from "lucide-react";

import Typography from "@/components/ui/Typography";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Hero() {
    const { locale, translations } = await getSiteSettings();
    const title = translateText(translations, "contact.hero.title", locale, null);
    const description = translateText(
        translations,
        "contact.hero.description",
        locale,
        null,
    );
    const buttonLabel = translateText(
        translations,
        "contact.hero.button",
        locale,
        {
            ka: "კონსულტაციის მიღება",
            en: "Get consultation",
            ru: "Получить консультацию",
        },
    );

    if (!title && !description && !buttonLabel) return null;

    return (
        <section className="hero-mesh topology-grid relative flex min-h-[clamp(22rem,46svh,30rem)] items-center justify-center overflow-hidden px-5 pb-10 pt-24 sm:pb-12 md:pt-28">
            <div className="pointer-events-none absolute inset-0">
                <div className="animated-glow absolute left-1/4 top-1/4 h-48 w-48 rounded-full bg-primary/10 blur-[80px] md:h-96 md:w-96 md:blur-[120px]" />
                <div
                    className="animated-glow absolute bottom-1/4 right-1/4 h-32 w-32 rounded-full bg-secondary/10 blur-[60px] md:h-64 md:w-64 md:blur-[100px]"
                    style={{ animationDelay: "-2s" }}
                />
            </div>

            <div className="relative z-10 mx-auto max-w-container-max px-0 text-center md:px-8 xl:px-14">
                {title ? (
                    <Typography
                        as="h1"
                        className="mx-auto max-w-5xl"
                        variant="contact-title"
                    >
                        {title}
                    </Typography>
                ) : null}

                {description ? (
                    <Typography
                        as="p"
                        className="mx-auto mb-unit-lg max-w-2xl"
                        variant="description"
                    >
                        {description}
                    </Typography>
                ) : null}

                {buttonLabel ? (
                    <div className="flex justify-center">
                        <a
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-sky-500 px-6 py-3 text-base font-semibold text-white shadow-lg shadow-sky-500/25 transition-all hover:bg-sky-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            href="#contact-form"
                        >
                            <span>{buttonLabel}</span>
                            <ArrowDown aria-hidden="true" className="h-4 w-4 shrink-0" />
                        </a>
                    </div>
                ) : null}
            </div>
        </section>
    );
}
