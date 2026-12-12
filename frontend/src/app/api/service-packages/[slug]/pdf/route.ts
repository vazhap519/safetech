import { buildServerApiUrl } from "@/lib/backend-api";

export async function GET(
    request: Request,
    { params }: { params: Promise<{ slug: string }> },
) {
    const { slug } = await params;

    if (!/^[a-z0-9-]+$/i.test(slug)) {
        return Response.json({ error: "invalid_slug" }, { status: 400 });
    }

    const requestUrl = new URL(request.url);
    const localeParam = requestUrl.searchParams.get("locale") || "ka";
    const locale =
        localeParam === "en" || localeParam === "ru" ? localeParam : "ka";
    const installation =
        requestUrl.searchParams.get("installation") === "0" ? "0" : "1";
    const download =
        requestUrl.searchParams.get("download") === "1" ? "1" : "0";

    const backendUrl = new URL(
        buildServerApiUrl(`/service-packages/${encodeURIComponent(slug)}/pdf`),
    );
    backendUrl.searchParams.set("locale", locale);
    backendUrl.searchParams.set("installation", installation);
    if (download === "1") {
        backendUrl.searchParams.set("download", "1");
    }

    try {
        const response = await fetch(backendUrl, {
            method: "GET",
            headers: {
                Accept: "application/pdf",
                "User-Agent":
                    request.headers.get("user-agent") ||
                    "SafeTech Frontend PDF Proxy",
            },
            cache: "no-store",
            signal: AbortSignal.timeout(20000),
        });

        if (!response.ok) {
            return new Response(null, { status: response.status });
        }

        const pdfBytes = await response.arrayBuffer();

        return new Response(pdfBytes, {
            status: 200,
            headers: {
                "Content-Type":
                    response.headers.get("content-type") || "application/pdf",
                "Content-Disposition":
                    response.headers.get("content-disposition") ||
                    `inline; filename="safetech-${slug}.pdf"`,
                "X-Content-Type-Options": "nosniff",
                "X-Robots-Tag": "noindex, nofollow",
                "Cache-Control": "public, max-age=300",
            },
        });
    } catch {
        return Response.json({ error: "pdf_unavailable" }, { status: 502 });
    }
}
