import { expect, test } from "@playwright/test";

for (const path of ["/services", "/en/services", "/ru/services"]) {
    test(`SEO content and mobile usability ${path}`, async ({ page }, testInfo) => {
        const response = await page.goto(path, { waitUntil: "domcontentloaded" });
        expect(response?.status()).toBe(200);
        const report = await page.evaluate(() => {
            const main = document.querySelector("main")!;
            const titles = Array.from(main.querySelectorAll("h1,h2,h3,h4,h5,h6"));
            const links = Array.from(main.querySelectorAll<HTMLAnchorElement>("a[href]"));
            return {
                headings: titles.map(node => Number(node.tagName.slice(1))),
                emptyHeadings: titles.filter(node => !node.textContent?.trim()).length,
                characters: main.innerText.trim().length,
                missingAlt: main.querySelectorAll("img:not([alt])").length,
                serviceLinks: new Set(links.filter(a => a.origin === location.origin &&
                    /\/services\/[^/]+/.test(a.pathname)).map(a => a.pathname)).size,
                overflow: document.documentElement.scrollWidth - innerWidth,
                responseMs: performance.getEntriesByType("navigation")[0]?.duration,
            };
        });
        await testInfo.attach("page-quality", { body: JSON.stringify(report), contentType: "application/json" });
        expect(report.headings.filter(level => level === 1)).toHaveLength(1);
        expect(report.headings).toContain(2);
        expect(report.emptyHeadings).toBe(0);
        expect(report.characters).toBeGreaterThan(100);
        expect(report.missingAlt).toBe(0);
        expect(report.serviceLinks).toBeGreaterThan(1);
        expect(report.overflow).toBeLessThanOrEqual(1);
    });
}
