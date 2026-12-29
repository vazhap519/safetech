import "server-only";

import { cache } from "react";
import { isCanonicalServiceSlug } from "@/lib/canonical-services";
import type { ServiceDetail } from "@/features/service-detail/model/types";
import { getPublicApiOrigin, getServerApiBase } from "@/lib/backend-api";
import {
    localizeLeadFormConfig,
    type ContactServiceOption,
    type RawLeadFormConfig,
} from "@/lib/lead-form";
import { getCurrentLocale } from "@/lib/locale-server";
import { supportedLocales, type Locale } from "@/lib/locales";
import type { ProjectDetail } from "@/lib/projectDetails";
import type { FeaturedProject, Project } from "@/lib/projects";
import { DEFAULT_SOCIAL_IMAGE } from "@/lib/seo";
import type { TeamMember } from "@/lib/team";
import {
    buildTranslationMap,
    CLIENT_TRANSLATION_PREFIXES,
    translateText,
    type TranslationFallback,
    type TranslationMap,
} from "@/lib/translations";

const serverApiBase = getServerApiBase();
const publicApiOrigin = getPublicApiOrigin();

export type ContentFilterKind = "services" | "projects";

export type ContentFilterCategory = {
    id?: number;
    name: string;
    slug: string;
};

type ServiceCardPayload = ServiceDetail & {
    category?: { slug?: string; name?: string };
    icon?: string;
    image?: string | null;
};

const SERVICE_IMAGE_FALLBACKS: Record<string, string> = {
    "network-installation-configuration": "/services/network-installation.webp",
    "low-voltage-cabling": "/services/low-voltage-cabling.webp",
};

function serviceImageFallback(slug: string) {
    return SERVICE_IMAGE_FALLBACKS[slug] || DEFAULT_SOCIAL_IMAGE;
}

export type FooterServiceLink = {
    slug: string;
    titles: Partial<Record<Locale, string>>;
};

export type BackendContent = {
    team?: TeamMember[];
    partners?: Array<{
        name: string;
        logo?: string;
        url?: string;
        category?: string;
    }>;
    testimonials?: Array<{
        id: number;
        quote: string;
        author: string;
        role?: string | null;
        company?: string | null;
        image?: string | null;
    }>;
    faqs?: Array<{
        id?: number;
        question: string;
        answer: string;
        context?: string;
    }>;
    settings?: Record<string, unknown>;
};

export type BackendSeoPage = {
    title?: string;
    description?: string;
    keywords?: string[];
    canonical?: string;
    noindex?: boolean;
    og?: {
        title?: string;
        description?: string;
        image?: string;
    };
    share_image?: string;
    schema?: Record<string, unknown> | Array<Record<string, unknown>>;
    schemaOverride?: Record<string, unknown> | Array<Record<string, unknown>>;
};

export type BackendPage = {
    id: number;
    slug: string;
    title: string;
    excerpt?: string | null;
    content: string;
    coverImage?: string | null;
    updated_at?: string;
    seo?: {
        title?: string;
        description?: string;
        keywords?: string[];
        image?: string | null;
        noindex?: boolean;
        canonical?: string;
        schemaType?: string;
        og?: { title?: string; description?: string };
        schema?: Record<string, unknown> | Array<Record<string, unknown>>;
    };
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === "object" && value !== null && !Array.isArray(value);
}

function normalizeContentList<T extends object>(value: unknown): T[] {
    const entries = Array.isArray(value)
        ? value
        : isRecord(value)
          ? Object.entries(value)
                .filter(([key]) => key !== "__PHP_Incomplete_Class_Name")
                .map(([, item]) => item)
          : [];

    return entries.filter((item): item is T => isRecord(item));
}

function normalizeBackendContent(value: unknown): BackendContent {
    if (!isRecord(value)) return {};

    return {
        team: normalizeContentList<TeamMember>(value.team),
        partners: normalizeContentList<
            NonNullable<BackendContent["partners"]>[number]
        >(value.partners),
        testimonials: normalizeContentList<
            NonNullable<BackendContent["testimonials"]>[number]
        >(value.testimonials),
        faqs: normalizeContentList<
            NonNullable<BackendContent["faqs"]>[number]
        >(value.faqs),
        settings: isRecord(value.settings) ? value.settings : {},
    };
}

async function fetchData<T>(path: string): Promise<T | undefined> {
    for (let attempt = 0; attempt < 2; attempt += 1) {
        try {
            const response = await fetch(`${serverApiBase}${path}`, {
                next: { revalidate: 300, tags: ["cms"] },
                signal: AbortSignal.timeout(7000),
            });

            if (response.ok) {
                return ((await response.json()) as { data: T }).data;
            }

            if (response.status !== 429 && response.status < 500) {
                return undefined;
            }
        } catch {
            // Retry one transient timeout or network failure. The second
            // failure is handled below without turning a CMS outage into a
            // permanent 404 for an indexable page.
        }
    }

    return undefined;
}

export function resolveBackendAsset(
    path?: string | null,
    fallback = DEFAULT_SOCIAL_IMAGE,
) {
    if (!path) return fallback;
    if (path.startsWith("http")) return path;

    if (path.startsWith("/storage") || path.startsWith("/uploads")) {
        return publicApiOrigin ? `${publicApiOrigin}${path}` : path;
    }

    if (path.startsWith("/")) return path;

    return publicApiOrigin ? `${publicApiOrigin}/storage/${path}` : fallback;
}

export function maybeBackendAsset(path?: string | null) {
    const resolved = resolveBackendAsset(path, "");
    return resolved || null;
}

const getTranslationContext = cache(async () => {
    const [content, locale] = await Promise.all([
        getRawBackendContent(),
        getCurrentLocale(),
    ]);
    const settings = isRecord(content.settings) ? content.settings : {};

    return {
        locale: locale satisfies Locale,
        translations: buildTranslationMap(settings.translations) satisfies TranslationMap,
    };
});

type ContentTranslator = (
    key: string,
    fallback: TranslationFallback,
) => string;

function contentFallbackText(fallback: TranslationFallback) {
    return typeof fallback === "string" ? fallback.trim() : "";
}

function buildApiPath(
    path: string,
    params: Record<string, string | number | boolean | null | undefined> = {},
) {
    const query = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        if (value === null || value === undefined || value === "") continue;
        query.set(key, String(value));
    }

    const queryString = query.toString();

    return queryString ? `${path}?${queryString}` : path;
}

function createContentTranslator(
    translations: TranslationMap,
    locale: Locale,
): ContentTranslator {
    return (key, fallback) =>
        translateText(translations, key, locale, null) ||
        contentFallbackText(fallback);
}

function localizeStringArray(
    values: string[],
    prefix: string,
    t: ContentTranslator,
) {
    return values
        .map((value, index) => t(`${prefix}.${index}`, value))
        .filter(Boolean);
}

function firstConfiguredTranslation(
    translations: TranslationMap,
    locale: Locale,
    keys: string[],
    fallback: string,
) {
    for (const key of keys) {
        const translated = translateText(translations, key, locale, null);
        if (translated) return translated;
    }

    return fallback.trim();
}

type ProjectVideoFields = {
    videoUrl?: string | null;
    video_url?: string | null;
};

function normalizeProjectVideoUrl(project: ProjectVideoFields) {
    return project.videoUrl || project.video_url || "";
}

function localizeServiceDetail(
    service: ServiceDetail,
    locale: Locale,
    translations: TranslationMap,
) {
    const t = createContentTranslator(translations, locale);
    const prefix = `service.${service.slug}`;

    return {
        ...service,
        name: t(`${prefix}.name`, service.name),
        eyebrow: t(`${prefix}.eyebrow`, service.eyebrow),
        title: t(`${prefix}.title`, service.title),
        description: t(`${prefix}.description`, service.description),
        seoDescription: t(`${prefix}.seoDescription`, service.seoDescription),
        seo: service.seo
            ? {
                  ...service.seo,
                  title: t(
                      `${prefix}.seoTitle`,
                      service.seo.title || service.title,
                  ),
                  description: t(
                      `${prefix}.seoDescription`,
                      service.seo.description || service.seoDescription,
                  ),
              }
            : undefined,
        keywords: localizeStringArray(service.keywords, `${prefix}.keyword`, t),
        highlights: localizeStringArray(
            service.highlights,
            `${prefix}.highlight`,
            t,
        ),
        overview: {
            title: t(`${prefix}.overview.title`, service.overview.title),
            paragraphs: service.overview.paragraphs.map((paragraph, index) =>
                t(`${prefix}.overview.paragraph.${index}`, paragraph),
            ),
            stats: service.overview.stats.map((stat, index) => ({
                value: t(`${prefix}.overview.stat.${index}.value`, stat.value),
                label: t(`${prefix}.overview.stat.${index}.label`, stat.label),
            })),
        },
        benefits: service.benefits.map((benefit, index) => ({
            ...benefit,
            title: t(`${prefix}.benefit.${index}.title`, benefit.title),
            description: t(
                `${prefix}.benefit.${index}.description`,
                benefit.description,
            ),
        })),
        solutions: service.solutions.map((solution, index) => ({
            ...solution,
            title: t(`${prefix}.solution.${index}.title`, solution.title),
            description: t(
                `${prefix}.solution.${index}.description`,
                solution.description,
            ),
        })),
        industries: localizeStringArray(
            service.industries,
            `${prefix}.industry`,
            t,
        ),
        process: service.process.map((step, index) => ({
            title: t(`${prefix}.process.${index}.title`, step.title),
            description: t(
                `${prefix}.process.${index}.description`,
                step.description,
            ),
        })),
        faqs: service.faqs.map((faq, index) => ({
            question: t(`${prefix}.faq.${index}.question`, faq.question),
            answer: t(`${prefix}.faq.${index}.answer`, faq.answer),
        })),
        related: service.related.map((related, index) => ({
            ...related,
            title: t(`${prefix}.related.${index}.title`, related.title),
            description: t(
                `${prefix}.related.${index}.description`,
                related.description,
            ),
        })),
    } satisfies ServiceDetail;
}

function localizeProjectDetail(
    project: ProjectDetail,
    locale: Locale,
    translations: TranslationMap,
) {
    const t = createContentTranslator(translations, locale);
    const prefix = `project.${project.slug}`;

    return {
        ...project,
        name: t(`${prefix}.name`, project.name),
        title: t(`${prefix}.title`, project.title),
        description: t(`${prefix}.description`, project.description),
        seoDescription: t(
            `${prefix}.seoDescription`,
            project.seoDescription,
        ),
        seo: project.seo
            ? {
                  ...project.seo,
                  title: t(
                      `${prefix}.seoTitle`,
                      project.seo.title || project.title,
                  ),
                  description: t(
                      `${prefix}.seoDescription`,
                      project.seo.description || project.seoDescription,
                  ),
              }
            : undefined,
        imageAlt: t(`${prefix}.imageAlt`, project.imageAlt),
        meta: project.meta.map((item, index) => ({
            label: t(`${prefix}.meta.${index}.label`, item.label),
            value: t(`${prefix}.meta.${index}.value`, item.value),
        })),
        scope: project.scope.map((item, index) => ({
            label: t(`${prefix}.scope.${index}.label`, item.label),
            value: t(`${prefix}.scope.${index}.value`, item.value),
        })),
        specs: project.specs.map((item, index) => ({
            label: t(`${prefix}.spec.${index}.label`, item.label),
            value: t(`${prefix}.spec.${index}.value`, item.value),
        })),
        challenges: project.challenges.map((item, index) => ({
            ...item,
            title: t(`${prefix}.challenge.${index}.title`, item.title),
            description: t(
                `${prefix}.challenge.${index}.description`,
                item.description,
            ),
        })),
        solutions: project.solutions.map((item, index) => ({
            ...item,
            title: t(`${prefix}.solution.${index}.title`, item.title),
            description: t(
                `${prefix}.solution.${index}.description`,
                item.description,
            ),
        })),
        process: project.process.map((step, index) => ({
            title: t(`${prefix}.process.${index}.title`, step.title),
            description: t(
                `${prefix}.process.${index}.description`,
                step.description,
            ),
        })),
        gallery: project.gallery.map((item, index) => ({
            ...item,
            alt: t(`${prefix}.gallery.${index}.alt`, item.alt),
        })),
        results: project.results.map((item, index) => ({
            ...item,
            value: t(`${prefix}.result.${index}.value`, item.value),
            title: t(`${prefix}.result.${index}.title`, item.title),
            description: t(
                `${prefix}.result.${index}.description`,
                item.description,
            ),
        })),
        related: project.related.map((item, index) => ({
            ...item,
            title: t(
                `${prefix}.related.${item.translationIndex ?? index}.title`,
                item.title,
            ),
            category: t(
                `${prefix}.related.${item.translationIndex ?? index}.category`,
                item.category,
            ),
            imageAlt: t(
                `${prefix}.related.${item.translationIndex ?? index}.imageAlt`,
                item.imageAlt,
            ),
        })),
    } satisfies ProjectDetail;
}

async function fetchServiceCards(locale: Locale, category?: string) {
    return fetchData<ServiceCardPayload[]>(
        buildApiPath("/services", {
            category,
            locale,
            view: "card",
        }),
    );
}

export async function getBackendServices(category?: string) {
    const locale = await getCurrentLocale();
    const [{ translations }, remote] = await Promise.all([
        getTranslationContext(),
        fetchServiceCards(locale, category),
    ]);

    if (!remote?.length) return [];

    return remote.filter((service) => isCanonicalServiceSlug(service.slug)).map((service) => {
        const prefix = `service.${service.slug}`;

        return {
            slug: service.slug,
            title: firstConfiguredTranslation(
                translations,
                locale,
                [`${prefix}.card.title`, `${prefix}.name`, `${prefix}.title`],
                service.name || service.title || service.slug,
            ),
            description: firstConfiguredTranslation(
                translations,
                locale,
                [`${prefix}.card.description`, `${prefix}.description`],
                service.description || "",
            ),
            category: service.category?.slug || "",
            icon: service.icon || "settings",
            image:
                maybeBackendAsset(service.image || service.heroImage) ||
                serviceImageFallback(service.slug),
            heroImage:
                maybeBackendAsset(service.heroImage || service.image) ||
                serviceImageFallback(service.slug),
        };
    });
}

/**
 * Root-layout server components persist during client-side locale changes.
 * Keep the small footer service list locale-aware without exposing every
 * service-detail translation to the browser.
 */
export async function getBackendFooterServices(): Promise<FooterServiceLink[]> {
    const localizedServiceLists = await Promise.all(
        supportedLocales.map(async (locale) => ({
            locale,
            services: (await fetchServiceCards(locale)) ?? [],
        })),
    );
    const services = new Map<string, FooterServiceLink>();

    for (const { locale, services: localizedServices } of localizedServiceLists) {
        for (const service of localizedServices) {
            const slug = service.slug?.trim();

            if (!isCanonicalServiceSlug(slug)) continue;

            const entry = services.get(slug) ?? {
                slug,
                titles: {},
            };
            const title = (service.name || service.title || "").trim();

            if (title) {
                entry.titles[locale] = title;
            }

            services.set(slug, entry);
        }
    }

    return [...services.values()].filter((service) =>
        Object.values(service.titles).some(Boolean),
    );
}

export async function getBackendFilterCategories(kind: ContentFilterKind) {
    const { locale } = await getTranslationContext();
    const endpoint =
        kind === "services" ? "/service-categories" : "/project-categories";

    return (
        (await fetchData<ContentFilterCategory[]>(
            buildApiPath(endpoint, { locale }),
        )) ?? []
    ).filter((category) => category.slug && category.name);
}

export async function getBackendContactServices(): Promise<
    ContactServiceOption[]
> {
    const [{ locale, translations }, remote] = await Promise.all([
        getTranslationContext(),
        fetchData<
            Array<{
                slug: string;
                name?: string;
                title?: string;
                leadForm?: RawLeadFormConfig | null;
            }>
        >("/services"),
    ]);
    const t = createContentTranslator(translations, locale);

    if (!remote?.length) return [];

    return remote.filter((service) => isCanonicalServiceSlug(service.slug)).map((service) => ({
        slug: service.slug,
        label: t(
            `service.${service.slug}.name`,
            service.name || service.title || service.slug,
        ),
        leadForm: localizeLeadFormConfig(service.leadForm ?? null, locale),
    }));
}

export async function getBackendSeoPage(
    key: string,
    locale?: Locale,
): Promise<BackendSeoPage | undefined> {
    const resolvedLocale = locale ?? (await getCurrentLocale());

    return fetchData<BackendSeoPage>(
        buildApiPath(`/seo/${encodeURIComponent(key)}`, {
            locale: resolvedLocale,
        }),
    );
}

export async function getBackendPage(
    slug: string,
): Promise<BackendPage | undefined> {
    const locale = await getCurrentLocale();
    const page = await fetchData<BackendPage>(
        buildApiPath(`/pages/${encodeURIComponent(slug)}`, { locale }),
    );

    if (!page || typeof page.title !== "string" || typeof page.content !== "string") {
        return undefined;
    }

    return {
        ...page,
        coverImage: maybeBackendAsset(page.coverImage),
        seo: page.seo
            ? {
                  ...page.seo,
                  image: maybeBackendAsset(page.seo.image),
              }
            : undefined,
    };
}

export async function getBackendService(
    slug: string,
): Promise<ServiceDetail | undefined> {
    const [{ locale, translations }, remote] = await Promise.all([
        getTranslationContext(),
        fetchData<ServiceDetail>(
            buildApiPath(`/services/${encodeURIComponent(slug)}`, { locale: await getCurrentLocale() }),
        ),
    ]);

    if (!remote) return undefined;

    return localizeServiceDetail(
        {
            ...remote,
            heroImage: resolveBackendAsset(
                remote.heroImage,
                serviceImageFallback(remote.slug),
            ),
            keywords: remote.keywords ?? [],
            highlights: remote.highlights ?? [],
            overview: remote.overview ?? {
                title: remote.title || remote.name,
                paragraphs: remote.description ? [remote.description] : [],
                stats: [],
            },
            benefits: remote.benefits ?? [],
            solutions: remote.solutions ?? [],
            industries: remote.industries ?? [],
            process: remote.process ?? [],
            faqs: remote.faqs ?? [],
            related: remote.related ?? [],
        },
        locale,
        translations,
    );
}

export async function getBackendProjects(category?: string) {
    const locale = await getCurrentLocale();

    return (
        (await fetchData<
            Array<
                ProjectDetail & {
                    featured?: boolean;
                    category?: string;
                    technology?: string;
                    icon?: string;
                    accent?: "primary" | "secondary";
                    publishedAt?: string;
                    videoUrl?: string | null;
                    video_url?: string | null;
                }
            >
        >(
            buildApiPath("/projects", {
                category,
                locale,
                view: "summary",
            }),
        )) ?? []
    );
}

export async function getBackendFeaturedProjects(): Promise<FeaturedProject[]> {
    const [{ locale, translations }, remote] = await Promise.all([
        getTranslationContext(),
        fetchData<
            Array<
                ProjectDetail & {
                    featured?: boolean;
                    video_url?: string | null;
                }
            >
        >(
            buildApiPath("/projects", {
                featured: 1,
                locale: await getCurrentLocale(),
                view: "summary",
            }),
        ),
    ]);
    const t = createContentTranslator(translations, locale);

    if (!remote?.length) return [];

    return remote.map((item) => ({
        slug: item.slug,
        title: t(
            `project.${item.slug}.featured.title`,
            item.name || item.title || item.slug,
        ),
        category: t(
            `project.${item.slug}.featured.category`,
            item.meta?.[0]?.value || item.name || item.title || item.slug,
        ),
        image: resolveBackendAsset(item.image),
        imageAlt: t(
            `project.${item.slug}.featured.imageAlt`,
            item.imageAlt || item.name || item.title || item.slug,
        ),
        videoUrl: normalizeProjectVideoUrl(item),
        specs: (item.specs ?? []).map((spec, index) => ({
            value: t(
                `project.${item.slug}.featured.spec.${index}.value`,
                spec.value,
            ),
            label: t(
                `project.${item.slug}.featured.spec.${index}.label`,
                spec.label,
            ),
        })),
    }));
}

export async function getBackendProjectCards(
    category?: string,
): Promise<Project[]> {
    const [{ locale, translations }, remote] = await Promise.all([
        getTranslationContext(),
        getBackendProjects(category),
    ]);
    const t = createContentTranslator(translations, locale);

    if (!remote.length) return [];

    return remote.map((item) => ({
        slug: item.slug,
        title: t(
            `project.${item.slug}.card.title`,
            item.name || item.title || item.slug,
        ),
        description: t(
            `project.${item.slug}.card.description`,
            item.description,
        ),
        category: item.category || "",
        icon: item.icon || "business",
        accent: item.accent || "primary",
        technology: t(
            `project.${item.slug}.technology`,
            item.technology || "",
        ),
        videoUrl: normalizeProjectVideoUrl(item),
    }));
}

export async function getBackendProject(
    slug: string,
): Promise<ProjectDetail | undefined> {
    const [{ locale, translations }, remote] = await Promise.all([
        getTranslationContext(),
        fetchData<ProjectDetail & { video_url?: string | null }>(
            `/projects/${encodeURIComponent(slug)}`,
        ),
    ]);

    if (!remote) return undefined;

    return localizeProjectDetail(
        {
            ...remote,
            image: resolveBackendAsset(remote.image),
            videoUrl: normalizeProjectVideoUrl(remote),
            gallery: (remote.gallery ?? []).map((image) => ({
                ...image,
                src: resolveBackendAsset(image.src),
            })),
            meta: remote.meta ?? [],
            scope: remote.scope ?? [],
            specs: remote.specs ?? [],
            challenges: remote.challenges ?? [],
            solutions: remote.solutions ?? [],
            process: remote.process ?? [],
            results: remote.results ?? [],
            related: remote.related ?? [],
        },
        locale,
        translations,
    );
}

export async function getBackendTeam(): Promise<TeamMember[]> {
    const [content, locale] = await Promise.all([
        getBackendContent(),
        getCurrentLocale(),
    ]);
    const settings = isRecord(content.settings) ? content.settings : {};
    const translations = buildTranslationMap(settings.translations);
    const t = createContentTranslator(translations, locale);

    if (!content?.team?.length) return [];

    return content.team.map((member) => ({
        ...member,
        firstName: t(`team.${member.id}.firstName`, member.firstName),
        lastName: t(`team.${member.id}.lastName`, member.lastName),
        position: t(`team.${member.id}.position`, member.position),
        bio: t(`team.${member.id}.bio`, member.bio || ""),
        image: resolveBackendAsset(member.image, "/team-avatar.svg"),
        certificates: (member.certificates ?? [])
            .map((certificate) => ({
                ...certificate,
                src: resolveBackendAsset(certificate.src, ""),
                thumbnail: resolveBackendAsset(
                    certificate.thumbnail || certificate.src,
                    "",
                ),
            }))
            .filter((certificate) => Boolean(certificate.src)),
        socials: member.socials ?? {},
    }));
}

export async function getBackendTeamMember(
    id: string | number,
): Promise<TeamMember | undefined> {
    const normalizedId = String(id).trim();

    if (!/^\d+$/.test(normalizedId)) return undefined;

    const members = await getBackendTeam();

    return members.find((member) => String(member.id) === normalizedId);
}

const getRawBackendContent = cache(async (): Promise<BackendContent> => {
    const locale = await getCurrentLocale();
    const path = buildApiPath("/content", {
        translation_locale: locale,
        client_translation_prefixes: CLIENT_TRANSLATION_PREFIXES.join(","),
    });

    return normalizeBackendContent(await fetchData<unknown>(path));
});

/**
 * Laravel keeps one locale-neutral bootstrap cache, then projects the active
 * locale for this request. Localize entries here alongside the remaining CMS
 * content before they are rendered by a locale route.
 */
export const getBackendContent = cache(async (): Promise<BackendContent> => {
    const [content, { locale, translations }] = await Promise.all([
        getRawBackendContent(),
        getTranslationContext(),
    ]);
    const t = createContentTranslator(translations, locale);

    return {
        ...content,
        faqs: (content.faqs ?? []).map((faq) => {
            const key = faq.id ? `faq.${faq.id}` : "";

            return {
                ...faq,
                question: key ? t(`${key}.question`, faq.question) : faq.question,
                answer: key ? t(`${key}.answer`, faq.answer) : faq.answer,
            };
        }),
        testimonials: (content.testimonials ?? []).map((testimonial) => {
            const key = `testimonial.${testimonial.id}`;

            return {
                ...testimonial,
                quote: t(`${key}.quote`, testimonial.quote),
                author: t(`${key}.author`, testimonial.author),
                role: testimonial.role
                    ? t(`${key}.role`, testimonial.role)
                    : testimonial.role,
                company: testimonial.company
                    ? t(`${key}.company`, testimonial.company)
                    : testimonial.company,
            };
        }),
    };
});
