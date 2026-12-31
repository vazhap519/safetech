const REQUIRED_HREFLANGS = ["ka-GE", "en-GE", "ru-GE", "x-default"];
// Audit the complete current multilingual catalogue (currently 270 URLs),
// while retaining a sensible ceiling for accidental sitemap explosions.
const MAX_SITEMAP_PAGES = 500;
// Keep the audit representative of a resource-constrained production host.
// Six simultaneous SSR page renders can turn a healthy 2 GB deployment into
// a load test and obscure the URL that actually failed.
const CONCURRENCY = 2;

function fail(message) {
    throw new Error(message);
}

function assert(condition, message) {
    if (!condition) fail(message);
}

function tags(html, name) {
    return [...html.matchAll(new RegExp(`<${name}\\b[^>]*>`, "gi"))].map(
        (match) => match[0],
    );
}

function attribute(tag, name) {
    const match = tag.match(
        new RegExp(`\\b${name}\\s*=\\s*["']([^"']*)["']`, "i"),
    );

    return match?.[1] || "";
}

function metaValue(html, attributeName, attributeValue) {
    const tag = tags(html, "meta").find(
        (item) =>
            attribute(item, attributeName).toLowerCase() ===
            attributeValue.toLowerCase(),
    );

    return tag ? attribute(tag, "content") : "";
}

function linkByRel(html, rel) {
    return tags(html, "link").find((item) =>
        attribute(item, "rel")
            .toLowerCase()
            .split(/\s+/)
            .includes(rel.toLowerCase()),
    );
}

function normalizeUrl(value) {
    const url = new URL(value);
    const path = url.pathname === "/" ? "/" : url.pathname.replace(/\/$/, "");
    return `${url.origin}${path}${url.search}`;
}

function visibleText(html) {
    return html
        .replace(/<script\b[\s\S]*?<\/script>/gi, " ")
        .replace(/<style\b[\s\S]*?<\/style>/gi, " ")
        .replace(/<[^>]+>/g, " ")
        .replace(/&nbsp;|&#160;/gi, " ")
        .replace(/&[a-z0-9#]+;/gi, " ")
        .replace(/\s+/g, " ")
        .trim();
}

function jsonLdPayloads(html) {
    return [...html.matchAll(/<script\b[^>]*type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/gi)]
        .map((match) => match[1]?.trim())
        .filter(Boolean);
}

export function checkSitemapResponse(path, { response, body }, publicSiteUrl) {
    const root = path === "/sitemap.xml" ? "sitemapindex" : "urlset";
    const mime = response.headers.get("content-type")?.split(";")[0].trim().toLowerCase();
    assert(mime === "application/xml" || mime === "text/xml", `${path}: expected XML content type`);
    const xml = body.replace(/^\s*(?:<\?[^?]*\?>\s*)*/u, "").trim();
    assert(new RegExp("^<" + root + "(?:\\s[^>]*)?>[\\s\\S]*</" + root + ">$").test(xml),
        `${path}: invalid ${root} envelope`);
    for (const url of extractXmlLocs(xml)) {
        assert(toLocalPath(url, publicSiteUrl), `${path}: foreign location ${url}`);
    }
}

function extractXmlLocs(xml) {
    return [...xml.matchAll(/<loc>([\s\S]*?)<\/loc>/gi)]
        .map((match) => match[1]?.trim())
        .filter(Boolean);
}

function toLocalPath(value, publicSiteUrl) {
    const target = new URL(value);
    const site = new URL(publicSiteUrl);
    if (target.origin !== site.origin) return null;
    return `${target.pathname}${target.search}`;
}

function logicalPath(path) {
    const normalized = path.replace(/^\/(?:en|ru)(?=\/|$)/, "");
    return normalized || "/";
}

async function request(baseUrl, path, userAgent, accept = "text/html,application/xhtml+xml") {
    try {
        const response = await fetch(`${baseUrl}${path}`, {
            redirect: "follow",
            signal: AbortSignal.timeout(20000),
            headers: {
                "user-agent": userAgent,
                accept,
            },
        });
        const body = await response.text();
        return { response, body };
    } catch (error) {
        throw new Error(`${path}: request failed (${error instanceof Error ? error.message : String(error)})`, {
            cause: error,
        });
    }
}

function auditHtmlPage(body, path, publicSiteUrl) {
    const title = body.match(/<title>([\s\S]*?)<\/title>/i)?.[1]?.trim() || "";
    const description = metaValue(body, "name", "description");
    const canonical = attribute(linkByRel(body, "canonical") || "", "href");
    const robots = metaValue(body, "name", "robots");
    const h1Tags = tags(body, "h1");
    const htmlLang = attribute(tags(body, "html")[0] || "", "lang");
    const expectedCanonical = `${publicSiteUrl}${path === "/" ? "/" : path}`;
    const alternates = tags(body, "link")
        .filter((tag) => attribute(tag, "rel").toLowerCase().includes("alternate"))
        .map((tag) => attribute(tag, "hreflang"));
    const images = tags(body, "img");
    const ogTitle = metaValue(body, "property", "og:title");
    const ogDescription = metaValue(body, "property", "og:description");
    const ogUrl = metaValue(body, "property", "og:url");
    const ogImage = metaValue(body, "property", "og:image");
    const twitterCard = metaValue(body, "name", "twitter:card");
    const structuredData = jsonLdPayloads(body);

    assert(title.length >= 10, `${path}: title is missing or too short`);
    assert(description.length >= 40, `${path}: meta description is missing or too short`);
    assert(canonical, `${path}: canonical is missing`);
    assert(
        normalizeUrl(canonical) === normalizeUrl(expectedCanonical),
        `${path}: canonical mismatch (${canonical} != ${expectedCanonical})`,
    );
    assert(!/noindex/i.test(robots), `${path}: sitemap URL must be indexable`);
    assert(h1Tags.length === 1, `${path}: expected exactly one H1, found ${h1Tags.length}`);
    assert(htmlLang, `${path}: html lang attribute is missing`);
    assert(visibleText(body).length >= 80, `${path}: rendered page content is too thin`);
    assert(ogTitle.length >= 10, `${path}: Open Graph title is missing or too short`);
    assert(ogDescription.length >= 40, `${path}: Open Graph description is missing or too short`);
    assert(ogUrl, `${path}: og:url is missing`);
    assert(normalizeUrl(ogUrl) === normalizeUrl(expectedCanonical), `${path}: og:url mismatch`);
    let parsedOgImage;
    try {
        parsedOgImage = new URL(ogImage);
    } catch {
        fail(`${path}: absolute Open Graph image is missing`);
    }
    assert(
        ["http:", "https:"].includes(parsedOgImage.protocol),
        `${path}: Open Graph image must use HTTP(S)`,
    );
    assert(
        new URL(publicSiteUrl).protocol !== "https:" || parsedOgImage.protocol === "https:",
        `${path}: production Open Graph image must use HTTPS`,
    );
    assert(twitterCard === "summary_large_image", `${path}: large Twitter card is missing`);
    assert(structuredData.length > 0, `${path}: structured data is missing`);
    for (const payload of structuredData) {
        try {
            JSON.parse(payload);
        } catch {
            fail(`${path}: structured data contains invalid JSON`);
        }
    }

    const requiredHreflangs = /^\/blog(?:\/|$)/.test(path) ? ["ka-GE", "x-default"] : REQUIRED_HREFLANGS;
    for (const hreflang of requiredHreflangs) {
        assert(alternates.includes(hreflang), `${path}: missing hreflang ${hreflang}`);
    }

    for (const image of images) {
        assert(/\balt\s*=/i.test(image), `${path}: image is missing an alt attribute`);
    }

    return { title, description };
}

async function mapConcurrent(items, worker, concurrency = CONCURRENCY) {
    let nextIndex = 0;
    const results = new Array(items.length);

    async function run() {
        while (true) {
            const index = nextIndex;
            nextIndex += 1;
            if (index >= items.length) return;
            results[index] = await worker(items[index], index);
        }
    }

    await Promise.all(
        Array.from({ length: Math.min(concurrency, items.length) }, () => run()),
    );

    return results;
}

function findDuplicates(records, key) {
    const values = new Map();
    for (const record of records) {
        const value = record[key]?.trim().toLocaleLowerCase();
        if (!value) continue;
        const paths = values.get(value) ?? [];
        paths.push(record.path);
        values.set(value, paths);
    }

    return [...values.entries()].filter(([, paths]) => {
        if (paths.length < 2) return false;
        return new Set(paths.map(logicalPath)).size > 1;
    });
}

export async function runSitewideSeoAudit({
    baseUrl,
    publicSiteUrl,
    googlebotUserAgent,
    expectCategorySitemapsUnavailable = false,
}) {
    const index = await request(
        baseUrl,
        "/sitemap.xml",
        googlebotUserAgent,
        "application/xml",
    );
    assert(index.response.status === 200, "sitewide audit: sitemap.xml must return HTTP 200");

    checkSitemapResponse("/sitemap.xml", index, publicSiteUrl);
    const sitemapUrls = extractXmlLocs(index.body);
    assert(sitemapUrls.length > 0, "sitewide audit: sitemap index has no child sitemaps");

    // The existing CI flag simulates a complete CMS outage. The main sitemap
    // remains static. Never accept a 503 in an ordinary, connected audit.
    const cmsPaths = new Set([
        "/sitemap-services.xml", "/sitemap-local-services.xml",
        "/sitemap-service-categories.xml", "/sitemap-project-categories.xml",
        "/sitemap-projects.xml", "/sitemap-videos.xml", "/sitemap-pages.xml",
        "/sitemap-images.xml",
    ]);
    const listed = new Set(sitemapUrls.map((url) => toLocalPath(url, publicSiteUrl)));
    for (const path of ["/sitemap-main.xml", ...cmsPaths]) {
        assert(listed.has(path), `sitewide audit: missing sitemap ${path}`);
    }

    const sitemapBodies = await mapConcurrent(sitemapUrls, async (url) => {
        const path = toLocalPath(url, publicSiteUrl);
        assert(path, `sitewide audit: foreign sitemap URL ${url}`);
        const result = await request(baseUrl, path, googlebotUserAgent, "application/xml");
        if (expectCategorySitemapsUnavailable && cmsPaths.has(path)) {
            assert(result.response.headers.get("retry-after") === "60", `${path}: expected Retry-After 60`);
            assert(result.response.status === 503, `${path}: sitemap must return HTTP 503 when the CMS is unavailable`);
            assert(/(?:^|,)\s*no-store\s*(?:,|$)/i.test(result.response.headers.get("cache-control") ?? ""),
                `${path}: unavailable sitemap must set Cache-Control: no-store`);
            assert(extractXmlLocs(result.body).length === 0, `${path}: unavailable sitemap must not advertise URLs`);
            return "";
        }
        assert(result.response.status === 200, `${path}: sitemap must return HTTP 200`);
        checkSitemapResponse(path, result, publicSiteUrl);
        return path === "/sitemap-images.xml" ? "" : result.body;
    });

    const pageUrls = [...new Set(sitemapBodies.flatMap(extractXmlLocs))]
        .map((url) => toLocalPath(url, publicSiteUrl))
        .filter(Boolean)
        .slice(0, MAX_SITEMAP_PAGES);

    assert(pageUrls.length > 0, "sitewide audit: no indexable URLs found in sitemaps");

    const records = await mapConcurrent(pageUrls, async (path) => {
        const { response, body } = await request(baseUrl, path, googlebotUserAgent);
        const contentType = response.headers.get("content-type") || "";
        assert(response.status === 200, `${path}: sitemap URL returned HTTP ${response.status}`);
        assert(contentType.includes("text/html"), `${path}: sitemap URL must return HTML`);
        return { path, ...auditHtmlPage(body, path, publicSiteUrl) };
    });

    for (const [value, paths] of findDuplicates(records, "title")) {
        fail(`duplicate title across sitemap pages: ${paths.join(", ")} (${value})`);
    }

    for (const [value, paths] of findDuplicates(records, "description")) {
        fail(`duplicate meta description across sitemap pages: ${paths.join(", ")} (${value})`);
    }

    console.log(`Sitewide SEO audit passed for ${records.length} indexable sitemap URLs.`);
}
