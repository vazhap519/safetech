import { expect, test } from "@playwright/test";

const routes = [
    "/", "/services", "/about", "/contact", "/projects", "/calculators",
    "/camera-planner", "/packages", "/solutions", "/privacy", "/terms",
];

for (const scheme of ["light", "dark"] as const) {
    test.describe(`${scheme} public theme`, () => {
        test.use({ colorScheme: scheme });
        for (const path of routes) {
            test(`readable footer and viewport on ${path}`, async ({ page, isMobile }) => {
                test.skip(!isMobile && path !== "/", "Additional routes exercise the mobile viewport.");
                const response = await page.goto(path);
                expect(response?.ok()).toBe(true);
                await expect(page.locator("html")).toHaveCSS("color-scheme", scheme);
                await expect.poll(() => page.evaluate(() =>
                    document.documentElement.scrollWidth - document.documentElement.clientWidth,
                )).toBeLessThanOrEqual(1);
                for (const href of ["/privacy", "/terms"]) {
                    const link = page.locator(`footer a[href="${href}"]`);
                    await expect(link).toBeVisible();
                    const contrast = await link.evaluate((element) => {
                        const rgba = (css: string) => (css.match(/[\d.]+/g) ?? []).map(Number);
                        const luminance = (rgb: number[]) => rgb.slice(0, 3).reduce((sum, channel, index) => {
                            const x = channel / 255;
                            const linear = x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4;
                            return sum + linear * [0.2126, 0.7152, 0.0722][index];
                        }, 0);
                        const bg = rgba(getComputedStyle(element.closest("footer")!).backgroundColor);
                        const fg = rgba(getComputedStyle(element).color);
                        const alpha = fg[3] ?? 1;
                        const a = luminance(bg);
                        const b = luminance(fg.slice(0, 3).map((v, i) => v * alpha + bg[i] * (1 - alpha)));
                        return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
                    });
                    expect(contrast).toBeGreaterThanOrEqual(4.5);
                }
            });
        }
    });
}
