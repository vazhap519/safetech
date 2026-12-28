import {
  buildSitemapApiUrl,
  localizedUrlEntries,
  safeFetchJson,
  urlset,
  xmlResponse,
} from "@/lib/sitemap";
import { addSitemapStylesheet } from "@/lib/sitemap-style";
import { blogGuides } from "@/lib/blog-guides";

export const dynamic = "force-dynamic";

export async function GET() {
  const [response, contentResponse, catalog] = await Promise.all([
    safeFetchJson(buildSitemapApiUrl("/seo")),
    safeFetchJson(buildSitemapApiUrl("/content")),
    safeFetchJson(buildSitemapApiUrl("/service-packages", { equipment: "1", locale: "ka" })),
  ]);
  const packagesEnabled = contentResponse?.data?.settings?.contact?.packages_enabled !== false;
  const seoPages = Array.isArray(response?.data) ? response.data : [];
  const team = Array.isArray(contentResponse?.data?.team)
    ? contentResponse.data.team
    : [];
  const seoByKey = new Map(seoPages.map((page) => [page.key, page]));
  const pages = [
    { key: "home", path: "/", changefreq: "daily", priority: "1.0" },
    { key: "about", path: "/about", changefreq: "monthly", priority: "0.6" },
    { key: "services", path: "/services", changefreq: "weekly", priority: "0.9" },
    { key: "projects", path: "/projects", changefreq: "weekly", priority: "0.7" },
    { key: "camera-planner", path: "/camera-planner", changefreq: "monthly", priority: "0.6" },
    { key: "calculators", path: "/calculators", changefreq: "monthly", priority: "0.7" },
    { key: "packages", path: "/packages", changefreq: "weekly", priority: "0.8" },
    { key: "solutions", path: "/solutions", changefreq: "monthly", priority: "0.7" },
    { key: "guide-how-many-cameras-for-a-house", path: "/guides/how-many-cameras-for-a-house", changefreq: "monthly", priority: "0.6" },
    { key: "contact", path: "/contact", changefreq: "monthly", priority: "0.5" },
  ];

  const xml = urlset(
    [
      ...pages
        .filter(page => packagesEnabled || page.key !== "packages")
        .filter((page) => seoByKey.get(page.key)?.noindex !== true)
        .flatMap((page) => {
          const seoPage = seoByKey.get(page.key);

          return localizedUrlEntries(page.path, {
            ...(seoPage?.updated_at ? { lastmod: seoPage.updated_at } : {}),
            changefreq: page.changefreq,
            priority: page.priority,
          });
        }),
      ...(Array.isArray(catalog?.data) ? catalog.data : [])
        .filter(item => packagesEnabled && item.equipmentListing && /^equipment-[a-z0-9-]+$/.test(item.slug))
        .flatMap(item => localizedUrlEntries("/packages/" + item.slug, {
          changefreq: "daily", priority: item.bundle ? "0.9" : "0.7",
        })),
      ...team.flatMap((member) => {
        const id = String(member?.id ?? "").trim();

        if (!/^\d+$/.test(id)) return [];

        return localizedUrlEntries(`/about/team/${id}`, {
          changefreq: "monthly",
          priority: "0.5",
        });
      }),
      ...["/blog", ...blogGuides.map(({ slug }) => `/blog/${slug}`)]
        .flatMap((path) => localizedUrlEntries(path, {}, ["ka"])),
    ],
  );

  return xmlResponse(addSitemapStylesheet(xml));
}
