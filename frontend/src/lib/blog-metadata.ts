import { createBrandedPageMetadata } from "@/lib/cms-metadata";
import { absoluteSiteUrl } from "@/lib/seo";

export async function blogMetadata(
    title: string,
    description: string,
    path: string,
    type: "website" | "article" = "website",
) {
    const metadata = await createBrandedPageMetadata({
        title,
        description,
        path,
        locale: "ka",
        type,
    });
    const url = absoluteSiteUrl(path);
    return {
        ...metadata,
        alternates: { canonical: url, languages: { "ka-GE": url, "x-default": url } },
        openGraph: { ...metadata.openGraph, alternateLocale: [] },
    };
}
