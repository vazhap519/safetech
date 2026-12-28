import Typography from "@/components/ui/Typography";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Hero() {
    const { locale, translations } = await getSiteSettings();
    const title = translateText(translations, "contact.hero.title", locale, null);
    const heroCopy = translateText(
        translations,
        "contact.hero.description",
        locale,
        null,
    );
    // Old CMS introductions may contain both original phone numbers as plain text.
    const description = heroCopy?.replace(
        /\s*:\s*(?:\+?995[ -]*)?571[ -]*430[ -]*169\s*\/\s*(?:\+?995[ -]*)?557[ -]*316[ -]*310\.?\s*$/,
        ".",
    ).trim();
    const buttonLabel = translateText(
        translations,
        "contact.hero.button",
        locale,
        null,
    );

    if (!title && !description && !buttonLabel) return null;

    return (
        <section className="hero-mesh topology-grid relative flex items-center justify-center overflow-hidden px-5 pb-6 pt-24 sm:pb-7 md:pt-28">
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
                        className="mx-auto mb-4 max-w-2xl"
                        variant="description"
                    >
                        {description}
                    </Typography>
                ) : null}

                {buttonLabel ? (
                    <div className="flex justify-center">
                        <a
                            className="inline-flex min-h-11 items-center rounded-xl bg-primary-container px-6 py-3 font-semibold text-on-primary-container transition hover:brightness-110 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
                            href="#contact-form"
                        >
                            {buttonLabel}
                        </a>
                    </div>
                ) : null}
            </div>
        </section>
    );
}
