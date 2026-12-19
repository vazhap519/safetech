import FeaturedProjectCard from "@/components/Projects/FeaturedProjectCard";
import LocalizedLink from "@/components/ui/LocalizedLink";
import Typography from "@/components/ui/Typography";
import { getLocalizedFeaturedProjects } from "@/lib/project-api";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Projects() {
    const [published, { locale, translations }] = await Promise.all([
        getLocalizedFeaturedProjects(undefined, true, 10),
        getSiteSettings(),
    ]);

    const photos = published.filter(({ image, imageFit }) => image && !image.endsWith(".svg") && imageFit !== "contain");
    const projects = photos.length ? photos.slice(0, 6) : published.slice(0, 3);
    if (!projects.length) return null;

    const eyebrow = translateText(
        translations,
        "home.projects.eyebrow",
        locale,
        null,
    );
    const title = translateText(translations, "home.projects.title", locale, null);
    const description = translateText(
        translations,
        "home.projects.description",
        locale,
        null,
    );
    const action = translateText(
        translations,
        "home.projects.action",
        locale,
        {
            ka: "ყველა პროექტის ნახვა",
            en: "View all projects",
            ru: "Посмотреть все проекты",
        },
    );

    return (
        <section id="project-gallery" className="relative mx-auto max-w-container-max scroll-mt-24 px-5 py-12 md:px-8 lg:py-16 xl:px-14">
            {eyebrow || title || description ? (
                <div className="mb-7 border-l-2 border-cyan-300 pl-5">
                    {eyebrow ? (
                        <span className="mb-3 inline-block font-mono-sm text-mono-sm font-semibold uppercase text-primary">
                            {eyebrow}
                        </span>
                    ) : null}

                    {title ? (
                        <Typography as="h2" variant="section-title">
                            {title}
                        </Typography>
                    ) : null}

                    {description ? (
                        <p className="mt-3 max-w-2xl text-base leading-[1.7] text-on-surface-variant md:text-[17px]">
                            {description}
                        </p>
                    ) : null}
                </div>
            ) : null}

            <div className="grid grid-cols-1 gap-5 md:grid-cols-3">
                {projects.map((project) => (
                    <FeaturedProjectCard key={project.slug} project={project} />
                ))}
            </div>

            {action ? (
                <div className="mt-8 text-center">
                    <LocalizedLink
                        className="inline-flex min-h-11 items-center justify-center rounded-xl border border-outline-variant/40 px-5 py-2.5 font-medium text-on-surface transition hover:border-primary/60 hover:bg-primary/10"
                        href="/projects"
                    >
                        {action}
                    </LocalizedLink>
                </div>
            ) : null}

        </section>
    );
}
