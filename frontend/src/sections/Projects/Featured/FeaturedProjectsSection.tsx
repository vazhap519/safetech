import FeaturedProjectCard from "@/components/Projects/FeaturedProjectCard";
import ProjectsSectionHeader from "@/components/Projects/ProjectsSectionHeader";
import { getLocalizedFeaturedProjects, getServiceProjects } from "@/lib/project-api";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function FeaturedProjectsSection({
    limit = 2,
    serviceSlug,
}: {
    limit?: number;
    serviceSlug?: string;
} = {}) {
    const [featuredProjects, { locale, translations }] = await Promise.all([
        serviceSlug
            ? getServiceProjects(serviceSlug, limit)
            : getLocalizedFeaturedProjects(undefined, false, limit),
        getSiteSettings(),
    ]);
    const visibleProjects =
        typeof limit === "number"
            ? featuredProjects.slice(0, Math.max(0, limit))
            : featuredProjects;

    if (!visibleProjects.length) return null;

    return (
        <section
            className="bg-background py-unit-xl"
            aria-labelledby="featured-projects-title"
        >
            <div className="mx-auto max-w-container-max px-margin-desktop">
                <div id="featured-projects-title">
                    <ProjectsSectionHeader
                        title={translateText(
                            translations,
                            "projects.featured.title",
                            locale,
                            null,
                        )}
                        description={translateText(
                            translations,
                            "projects.featured.description",
                            locale,
                            null,
                        )}
                    />
                </div>
                <div className="grid grid-cols-1 gap-gutter md:grid-cols-2 xl:grid-cols-3">
                    {visibleProjects.map((project) => (
                        <FeaturedProjectCard key={project.slug} project={project} />
                    ))}
                </div>
            </div>
        </section>
    );
}
