import { expect, test } from "@playwright/test";
import { GET as services } from "../src/app/sitemap-services.xml/route";
import { GET as projects } from "../src/app/sitemap-projects.xml/route";

for (const [name, handler] of Object.entries({ services, projects })) {
    test(name + " sitemap avoids caching incomplete results", async () => {
        const original = globalThis.fetch;
        let calls = 0;
        try {
            globalThis.fetch = async () => ++calls === 1
                ? Response.json({ data: [{ slug: "example" }], meta: { last_page: 2 } })
                : new Response(null, { status: 404 });
            const failed = await handler();
            expect(calls).toBe(2);
            expect(failed.status).toBe(503);
            expect(failed.headers.get("cache-control")).toBe("no-store");

            globalThis.fetch = async () => Response.json({ data: [] });
            const empty = await handler();
            expect(empty.status).toBe(200);
            expect(await empty.text()).toContain("<urlset");
        } finally {
            globalThis.fetch = original;
        }
    });
}
