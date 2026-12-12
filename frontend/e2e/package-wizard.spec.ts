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
    const pageErrors: string[] = [];
    page.on("pageerror", (error) => pageErrors.push(error.message));

    await page.goto("/packages", { waitUntil: "domcontentloaded" });

    const navigation = await page.locator("nav.fixed").first().boundingBox();
    const heading = await page.getByRole("heading", { level: 1 }).boundingBox();
    expect(navigation).not.toBeNull();
    expect(heading).not.toBeNull();
    expect(heading!.y).toBeGreaterThanOrEqual(navigation!.y + navigation!.height);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    expect(pageErrors).toEqual([]);
});

test("packages catalog shows component price breakdown, priced filter, and WhatsApp order links", async ({ page }) => {
    const pageErrors: string[] = [];
    page.on("pageerror", (error) => pageErrors.push(error.message));

    await page.goto("/packages", { waitUntil: "domcontentloaded" });

    const cards = page.locator("article");
    const totalCards = await cards.count();
    test.skip(totalCards === 0, "The local server has no seeded service packages; CI exercises the full catalog.");

    const pricedFilter = page.getByRole("button", { name: /^ფასით/ });
    if ((await pricedFilter.count()) > 0) {
        await pricedFilter.click();
        await expect(pricedFilter).toHaveAttribute("aria-pressed", "true");
        const pricedCards = await cards.count();
        expect(pricedCards).toBeGreaterThan(0);
        expect(pricedCards).toBeLessThanOrEqual(totalCards);
        await expect(cards.first()).toContainText("GEL");

        await pricedFilter.click();
        await expect(cards).toHaveCount(totalCards);
    }

    const whatsappOrderLink = cards.first().locator('a[href^="https://wa.me/"]');
    if ((await whatsappOrderLink.count()) > 0) {
        const href = await whatsappOrderLink.getAttribute("href");
        expect(href).toMatch(/^https:\/\/wa\.me\/(?!5\d{8}\?)\d{10,15}\?text=/);
    }

    const equipmentOnlyBtn = page.getByRole("button", { name: "მხოლოდ აპარატურა" });
    if ((await equipmentOnlyBtn.count()) > 0) {
        await equipmentOnlyBtn.click();
        await expect(equipmentOnlyBtn).toHaveAttribute("aria-pressed", "true");
        const pdfLink = cards.first().locator('a[href*="/pdf?"]');
        await expect(pdfLink).toHaveAttribute("href", /installation=0/);
        await page.getByRole("button", { name: "აპარატურა + მონტაჟი" }).click();
    }

    const firstPdfHref = await cards.first().locator('a[href*="/pdf?"]').getAttribute("href");
    expect(firstPdfHref).toMatch(/^\/api\/service-packages\/[a-z0-9-]+\/pdf\?/);
    if (firstPdfHref) {
        const pdfResponse = await page.request.get(firstPdfHref);
        expect(pdfResponse.status()).toBe(200);
        expect(pdfResponse.headers()["content-type"]).toContain("application/pdf");
    }

    expect(pageErrors).toEqual([]);
});
