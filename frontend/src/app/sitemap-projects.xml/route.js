import {
  fetchPaginatedPages,
  isIndexableProject,
  localizedUrlEntries,
  urlset,
  xmlResponse,
} from "@/lib/sitemap";
import { addSitemapStylesheet } from "@/lib/sitemap-style";

export const dynamic = "force-dynamic";

export async function GET() {
  const { items: projects, incomplete } = await fetchPaginatedPages("/projects", { view: "sitemap" });
  if (incomplete) {
    return new Response(null, {
      status: 503,
      headers: { "Cache-Control": "no-store", "Retry-After": "60" },
    });
  }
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
