import { expect, test } from "@playwright/test";

test("package wizard shows only parameters relevant to the selected service", async ({ page }) => {
    await page.goto("/packages#quote-wizard", { waitUntil: "domcontentloaded" });

    const form = page.locator("#quote-wizard form");
    const serviceSelect = form.locator('select[name="serviceSlug"]');
    const availableServices = await serviceSelect.locator("option").evaluateAll((options) =>
        options.map((option) => (option as HTMLOptionElement).value),
    );
    test.skip(
        !availableServices.includes("business-it-support") || !availableServices.includes("security-camera-installation"),
        "The local server has no seeded service API; CI exercises the full matrix.",
    );
    await form.locator('select[name="propertyType"]').selectOption("office");
    await form.locator('input[name="address"]').fill("Tbilisi");
    await serviceSelect.selectOption("business-it-support");
    await form.getByRole("button", { name: "შემდეგი" }).click();

    await expect(form.locator('input[name="details__device_count"]')).toBeVisible();
    await expect(form.locator('input[name="details__camera_count"]')).toHaveCount(0);
    await expect(form.locator('input[name="projectSize"]')).toHaveCount(0);

    await form.getByRole("button", { name: "უკან" }).click();
    await serviceSelect.selectOption("security-camera-installation");
    await form.getByRole("button", { name: "შემდეგი" }).click();

    await expect(form.locator('input[name="details__camera_count"]')).toBeVisible();
    await expect(form.locator('input[name="projectSize"]')).toBeVisible();
    await expect(form.locator('input[name="details__device_count"]')).toHaveCount(0);
});

test("packages page stays below the fixed navigation without horizontal overflow", async ({ page }) => {
    await page.goto("/packages", { waitUntil: "domcontentloaded" });

    const navigation = await page.locator("nav.fixed").first().boundingBox();
    const heading = await page.getByRole("heading", { level: 1 }).boundingBox();
    expect(navigation).not.toBeNull();
    expect(heading).not.toBeNull();
    expect(heading!.y).toBeGreaterThanOrEqual(navigation!.y + navigation!.height);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
});
