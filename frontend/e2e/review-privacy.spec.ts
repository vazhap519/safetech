import { expect, test } from "@playwright/test";

test("review invitations do not expose their URL to analytics with consent", async ({ page }) => {
    await page.addInitScript(() => {
        localStorage.setItem("safetech_marketing_consent", "accepted");
    });
    const analytics: string[] = [];
    page.on("request", request => {
        if (request.url().includes("/api/analytics/events")) {
            analytics.push(request.postData() ?? "");
        }
    });
    const invitation = page.waitForResponse(response =>
        response.url().endsWith("/api/review-invitations/qa-review-route") && response.status() === 200,
    );
    const response = await page.goto("/en/review/qa-review-route");
    expect(response?.status()).toBe(200);
    await invitation;
    await expect(page.locator("form").first()).toBeVisible();
    await expect(page.locator('meta[name="referrer"]')).toHaveAttribute("content", "no-referrer");
    await expect(page.locator("#google-tag-manager, #google-analytics-library, #meta-pixel")).toHaveCount(0);
    expect(await page.evaluate(() => sessionStorage.getItem("safetech_campaign_attribution"))).toBeNull();
    await page.goto("/en");
    expect(analytics.join(" ")).not.toContain("qa-review-route");
});
