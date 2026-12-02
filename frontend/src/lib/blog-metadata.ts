import { absoluteSiteUrl, createMetadata } from "@/lib/seo";

export function blogMetadata(title: string, description: string, path: string) {
    const metadata = createMetadata({ title, description, path });
    const url = absoluteSiteUrl(path);
    return {
        ...metadata,
        alternates: { canonical: url, languages: { "ka-GE": url, "x-default": url } },
        openGraph: { ...metadata.openGraph, alternateLocale: [] },
    };
}
