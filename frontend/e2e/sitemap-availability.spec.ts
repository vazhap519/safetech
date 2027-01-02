import { expect, test } from "@playwright/test";
import { GET as services } from "../src/app/sitemap-services.xml/route";
import { GET as projects } from "../src/app/sitemap-projects.xml/route";

import { GET as pages } from "../src/app/sitemap-pages.xml/route";
import { GET as images } from "../src/app/sitemap-images.xml/route";
import { GET as videos } from "../src/app/sitemap-videos.xml/route";
import { GET as local } from "../src/app/sitemap-local-services.xml/route";

for (const [name, handler] of Object.entries({ services, projects, pages })) {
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

            calls = 0;
            globalThis.fetch = async () => {
                calls++;
                return Response.json({ data: {}, meta: { last_page: 1000 } });
            };
            const malformed = await handler();
            expect(calls).toBe(1);
            expect(malformed.status).toBe(503);

            globalThis.fetch = async () => Response.json({ data: [] });
            const empty = await handler();
            expect(empty.status).toBe(200);
            expect(await empty.text()).toContain("<urlset");
        } finally {
            globalThis.fetch = original;
        }
    });
}

for (const [name, handler] of Object.entries({ images, videos, local })) {
    test(name + " sitemap distinguishes a failed source from empty content", async () => {
        const original = globalThis.fetch;
        try {
            let calls = 0;
            globalThis.fetch = async () => ++calls === 1
                ? new Response(null, { status: 404 })
                : Response.json({ data: [] });
            const failed = await handler();
            expect(failed.status).toBe(503);
            expect(failed.headers.get("cache-control")).toBe("no-store");
            globalThis.fetch = async () => Response.json({ data: [] });
            expect((await handler()).status).toBe(200);
        } finally {
            globalThis.fetch = original;
        }
    });
}
