import { expect, test } from "@playwright/test";

const widths = [320, 390, 768, 1024, 1280, 1440, 1920];
const paths = ["/", "/about", "/services", "/projects", "/calculators", "/camera-planner", "/packages", "/solutions", "/contact"];

test.describe("responsive public layout", () => {
  test.skip(({ isMobile }) => isMobile, "This suite sets the full viewport matrix.");

  for (const prefix of ["", "/en", "/ru"]) {
    test(`primary navigation fits and opens in ${prefix || "ka"}`, async ({ page }) => {
      await page.goto(prefix || "/");
      const nav = page.getByRole("navigation").filter({ has: page.locator('summary') }).first();
      for (const width of widths) {
        await page.setViewportSize({ width, height: 800 });
        const headerItems = await nav.locator(":scope > div > :visible").evaluateAll((items) =>
          items.map((item) => {
            const { left, right } = item.getBoundingClientRect();
            return { left, right };
          }),
        );
        for (const [index, item] of headerItems.entries()) {
          expect(item.left).toBeGreaterThanOrEqual(headerItems[index - 1]?.right ?? 0);
          expect(item.right).toBeLessThanOrEqual(width);
        }
        const mobile = nav.locator("details").filter({ has: page.locator("summary[aria-label]") }).first();
        if (width < 1280) await mobile.locator(":scope > summary").click();
        const group = nav.locator("li > details > summary:visible").first();
        await group.click();
        const packages = group.locator("..").locator('a[href$="/packages"]');
        await expect(packages).toBeVisible();
        const box = (await packages.boundingBox())!;
        expect(box.x).toBeGreaterThanOrEqual(0);
        expect(box.x + box.width).toBeLessThanOrEqual(width);
        await packages.focus();
        await page.keyboard.press("Escape");
        await expect(packages).toBeHidden();
        if (width < 1280) await page.keyboard.press("Escape");
      }
    });
  }

  for (const path of paths) {
    test(`${path} fits across viewport sizes`, async ({ page }) => {
      await page.goto(path);
      for (const width of widths) {
        await page.setViewportSize({ width, height: 800 });
        await expect.poll(() => page.evaluate(() => Math.max(
          document.documentElement.scrollWidth,
          document.querySelector("main")?.scrollWidth ?? 0,
        ))).toBeLessThanOrEqual(width + 1);
      }
    });
  }
});
