import {
  fetchPaginatedPages,
  isIndexableProject,
  localizedUrlEntries,
  urlset,
  unavailableSitemap,
  xmlResponse,
} from "@/lib/sitemap";
import { addSitemapStylesheet } from "@/lib/sitemap-style";

export const dynamic = "force-dynamic";

export async function GET() {
  const { items: projects, incomplete } = await fetchPaginatedPages("/projects", { view: "sitemap" });
  if (incomplete) return unavailableSitemap();
  const urls = projects
    .filter(isIndexableProject)
    .flatMap((project) => localizedUrlEntries(`/projects/${encodeURIComponent(project.slug)}`, {
      ...(project.updated_at || project.publishedAt
        ? { lastmod: project.updated_at || project.publishedAt }
        : {}),
      changefreq: "weekly",
      priority: "0.7",
    }));

  return xmlResponse(addSitemapStylesheet(urlset(urls)));
}
