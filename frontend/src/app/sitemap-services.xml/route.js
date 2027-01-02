import {
  fetchPaginatedPages,
  isIndexableService,
  localizedUrlEntries,
  urlset,
  unavailableSitemap,
  xmlResponse,
} from "@/lib/sitemap";
import { addSitemapStylesheet } from "@/lib/sitemap-style";

export const dynamic = "force-dynamic";

export async function GET() {
  const { items: services, incomplete } = await fetchPaginatedPages("/services", { view: "sitemap" });
  if (incomplete) return unavailableSitemap();
  const urls = services
    .filter(isIndexableService)
    .flatMap((service) => localizedUrlEntries(`/services/${encodeURIComponent(service.slug)}`, {
      ...(service.updated_at ? { lastmod: service.updated_at } : {}),
      changefreq: "weekly",
      priority: "0.8",
    }));

  return xmlResponse(addSitemapStylesheet(urlset(urls)));
}
