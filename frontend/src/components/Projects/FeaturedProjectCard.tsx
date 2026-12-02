import ProjectDetailsLink from "@/components/Projects/ProjectDetailsLink";
import Icon from "@/components/ui/Icon";
import Image from "@/components/ui/Image";
import LocalizedLink from "@/components/ui/LocalizedLink";

import type { FeaturedProject } from "@/lib/projects";
import { getYouTubeWatchUrl } from "@/lib/youtube";

export default function FeaturedProjectCard({
    project,
}: {
    project: FeaturedProject;
}) {
    const videoUrl = getYouTubeWatchUrl(project.videoUrl);

    return (
        <article className="glass-card group relative flex h-full min-w-0 flex-col overflow-hidden rounded-lg transition-transform duration-300 motion-safe:hover:scale-[1.02]">
            <div className={`relative aspect-[16/10] shrink-0 overflow-hidden ${project.imageFit === "contain" ? "bg-gradient-to-br from-primary/15 to-surface-container-high" : "bg-surface-container-lowest"}`}>
                <Image
                    alt={project.imageAlt || project.title}
                    className={project.imageFit === "contain" ? "object-contain" : "object-cover transition-transform duration-700 group-hover:scale-105"}
                    fill
                    sizes={project.imageFit === "contain" ? "(max-width: 639px) 48vw, 24vw" : "(max-width: 639px) 100vw, (max-width: 1279px) 50vw, 33vw"}
                    src={project.image}
                    unoptimized={project.image.endsWith(".svg")}
                />
                {videoUrl ? (
                    <a
                        aria-label={project.title || videoUrl}
                        className="absolute inset-0 flex items-center justify-center bg-black/10 transition-colors hover:bg-black/25 focus-visible:bg-black/25"
                        href={videoUrl}
                        rel="noopener noreferrer"
                        target="_blank"
                    >
                        <span className="flex size-16 items-center justify-center rounded-full border border-white/30 bg-black/60 text-white backdrop-blur">
                            <Icon className="text-4xl" name="play_circle" />
                        </span>
                    </a>
                ) : null}
            </div>
            <div className="flex min-w-0 flex-1 flex-col justify-between gap-5 p-5 sm:p-unit-lg">
                <div className="min-w-0">
                    {project.category ? (
                        <p className="mb-2 font-mono-sm text-mono-sm uppercase tracking-widest text-secondary">
                            {project.category}
                        </p>
                    ) : null}
                    {project.title ? (
                        <h3 className="mb-4 font-headline-md text-headline-md text-white">
                            <LocalizedLink
                                className="transition-colors hover:text-secondary"
                                href={`/projects/${project.slug}`}
                                prefetch={false}
                            >
                                {project.title}
                            </LocalizedLink>
                        </h3>
                    ) : null}
                    {project.specs.length ? (
                        <dl className="space-y-3 border-t border-outline-variant/20 pt-4">
                            {project.specs
                                .filter((spec) => spec.label || spec.value)
                                .map((spec) => (
                                    <div
                                        className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-x-3"
                                        key={`${spec.label}-${spec.value}`}
                                    >
                                        {spec.label ? (
                                            <dt className="text-label-md text-on-surface-variant [overflow-wrap:anywhere]">
                                                {spec.label}
                                            </dt>
                                        ) : null}
                                        {spec.value ? (
                                            <dd className="col-start-2 text-right font-bold text-white [overflow-wrap:anywhere]">
                                                {spec.value.replace(/^(\d+(?:[.,]\d+)?)\s+([მmм])$/u, "$1\u00a0$2")}
                                            </dd>
                                        ) : null}
                                    </div>
                                ))}
                        </dl>
                    ) : null}
                </div>
                <ProjectDetailsLink className="self-start" slug={project.slug} />
            </div>
        </article>
    );
}
