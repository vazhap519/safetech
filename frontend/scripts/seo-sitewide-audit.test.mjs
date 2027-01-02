import { test } from "node:test";
import assert from "node:assert/strict";
import { checkSitemapResponse } from "./seo-sitewide-audit.mjs";
import { addSitemapStylesheet } from "../src/lib/sitemap-style.js";

const origin = "https://local.example";
const check = (xml, mime = "application/xml; charset=utf-8", path = "/sitemap-images.xml") =>
    checkSitemapResponse(path, {
        response: new Response(xml, { headers: { "content-type": mime } }),
        body: xml,
    }, origin);

test("styled index and image map support external media on local pages", () => {
    check(addSitemapStylesheet('<?xml version="1.0"?><sitemapindex><sitemap><loc>https://local.example/sitemap-images.xml</loc></sitemap></sitemapindex>'), "text/xml", "/sitemap.xml");
    check('<urlset xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"><url><loc>https://local.example/ka</loc><image:image><image:loc>https://cdn.example/a.jpg</image:loc></image:image></url></urlset>');
    check("<urlset></urlset>");
});

test("a successful HTTP status cannot hide HTML, a foreign page or a truncated map", () => {
    assert.throws(() => check("<html></html>", "text/html"), /content type/);
    assert.throws(() => check("<html></html>"), /envelope/);
    assert.throws(() => check("<urlset>"), /envelope/);
    assert.throws(() => check("<urlset><url><loc>https://foreign.example/a</loc></url></urlset>"), /foreign location/);
});
