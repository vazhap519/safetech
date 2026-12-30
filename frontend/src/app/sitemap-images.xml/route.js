import { fetchImageSitemapItems, imageUrlset, unavailableSitemap, xmlResponse } from "@/lib/sitemap";
import { addSitemapStylesheet } from "@/lib/sitemap-style";

export const dynamic = "force-dynamic";

export async function GET() {
  const items = await fetchImageSitemapItems();
  if (!items) return unavailableSitemap();
  return xmlResponse(
    addSitemapStylesheet(imageUrlset(items)),
  );
}
