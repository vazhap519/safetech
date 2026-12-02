import type { ServiceDetail } from "../model/types";

export default function ServiceOverview({
    service,
}: {
    service: ServiceDetail;
}) {
    const title = service.overview.title.trim() === service.title.trim()
        ? ""
        : service.overview.title;
    const paragraphs = service.overview.paragraphs.filter(
        (paragraph) => paragraph.trim() !== service.description.trim(),
    );
    const hasText = Boolean(title || paragraphs.length);
    const hasStats = service.overview.stats.length > 0;

    if (!hasText && !hasStats) return null;

    return (
        <section
            aria-labelledby={
                title ? "service-overview-title" : undefined
            }
            className="scroll-reveal mx-auto w-full max-w-container-max px-5 py-14 md:px-8 md:py-16 xl:px-14"
        >
            <div className={`glass-card grid gap-8 rounded-3xl p-6 sm:p-8 lg:gap-12 lg:p-10 ${hasText && hasStats ? "lg:grid-cols-[minmax(0,1.35fr)_minmax(280px,0.65fr)]" : ""}`}>
                {hasText ? <div className="min-w-0 space-y-unit-lg">
                    {title ? (
                        <h2
                            className="max-w-4xl font-headline-xl text-[30px] leading-tight text-white sm:text-[38px] md:text-[46px] lg:text-[48px]"
                            id="service-overview-title"
                        >
                            {title}
                        </h2>
                    ) : null}
                    {paragraphs.length ? (
                        <div className="max-w-4xl space-y-unit-md font-body-md leading-relaxed text-on-surface-variant">
                            {paragraphs.map((paragraph) => (
                                <p key={paragraph}>{paragraph}</p>
                            ))}
                        </div>
                    ) : null}
                </div> : null}

                {service.overview.stats.length ? (
                    <dl className="grid grid-cols-2 gap-4 self-start sm:gap-unit-lg lg:grid-cols-2">
                        {service.overview.stats.map((stat) => (
                            <div
                                className="rounded-2xl border border-outline-variant/20 bg-surface-container-low p-4"
                                key={`${stat.value}-${stat.label}`}
                            >
                                <dt className="mt-1 text-label-md text-on-surface-variant">
                                    {stat.label}
                                </dt>
                                <dd className="text-2xl font-bold text-secondary">
                                    {stat.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : null}
            </div>
        </section>
    );
}
