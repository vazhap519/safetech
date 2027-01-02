// Run from frontend after npm run build. All project data stays on loopback.
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { once } from "node:events";
import { createServer } from "node:http";
import { chromium } from "@playwright/test";

const host = "127.0.0.1";
const api = createServer((request, response) => {
    const url = new URL(request.url, "http://localhost");
    const page = Number(url.searchParams.get("page") || 1);
    const locale = url.searchParams.get("locale") || "ka";
    const listing = url.pathname.endsWith("/projects") && url.searchParams.has("page");
    const items = Array.from({ length: page === 1 ? 9 : 4 }, (_, i) => {
        const id = 9 * (page - 1) + i + 1;
        return {
            name: `Audit ${locale} project ${id}`,
            slug: `demo-${id}`,
            description: "სატესტო პროექტი",
            category: "camera",
        };
    });
    const data = listing ? items : url.pathname.endsWith("/content") ? { settings: {} } : [];
    response.setHeader("Content-Type", "application/json");
    response.end(JSON.stringify({ data, meta: { current_page: page, last_page: 2, total: 13 } }));
});

async function listen(server) {
    server.listen(0, host);
    await once(server, "listening");
    return server.address().port;
}

const probe = createServer();
const port = await listen(probe);
await new Promise(resolve => probe.close(resolve));
const origin = `http://${host}:${port}`;
const apiPort = await listen(api);
const next = spawn(process.execPath, [
    "node_modules/next/dist/bin/next", "start", "-H", host, "-p", String(port),
], {
    windowsHide: true,
    stdio: "inherit",
    env: { ...process.env, BACKEND_API_URL: `http://${host}:${apiPort}/api` },
});

let browser;
try {
    for (let i = 0; i < 60; i++) {
        assert.equal(next.exitCode, null, "Next exited before readiness");
        try {
            const response = await fetch(origin + "/robots.txt", {
                redirect: "error", signal: AbortSignal.timeout(2000),
            });
            await response.text();
            if (response.ok) break;
        } catch {
            // Initial connection can race the local Next server.
        }
        assert(i < 59, "Timed out waiting for Next");
        await new Promise(resolve => setTimeout(resolve, 500));
    }

    browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH });
    for (const width of [1440, 390]) {
        const page = await browser.newPage({ viewport: { width, height: 940 }, serviceWorkers: "block" });
        await page.route("**/*", route => new URL(route.request().url()).origin === origin
            ? route.continue() : route.abort());
        for (const prefix of ["", "/en", "/ru"]) {
            for (const number of [1, 2]) {
                const path = prefix + "/projects" + (number === 2 ? "?page=2" : "");
                const response = await page.goto(origin + path, { waitUntil: "domcontentloaded" });
                assert.equal(response.status(), 200);
                const bytes = (await response.body()).length;
                const count = await page.locator("article").count();
                assert(bytes < 200_000, `${path} exceeded HTML budget: ${bytes}`);
                assert.equal(count, number === 1 ? 9 : 4);
                const canonical = new URL(await page.locator('link[rel="canonical"]').getAttribute("href"));
                assert.equal(canonical.pathname + canonical.search, path);
                const rel = number === 1 ? "next" : "prev";
                const adjacent = await page.locator(`link[rel="${rel}"]`).getAttribute("href");
                assert.equal(adjacent, prefix + "/projects" + (number === 1 ? "?page=2" : ""));
                console.log({ width, path, bytes, count });
            }
        }
        await page.close();
    }
} finally {
    next.kill();
    api.close();
    await browser?.close();
}
