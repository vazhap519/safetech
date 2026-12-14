import { expect, test } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";

import {
    getCompatibleComponents,
    initialCalculatorValues,
    withDerivedCalculatorValues,
    type CalculatorProfile,
} from "../src/lib/service-calculator";

const api = process.env.E2E_API_BASE || "http://127.0.0.1:8000/api";

async function profileFor(request: APIRequestContext, service: string) {
    const response = await request.get(
        `${api}/service-calculator/profiles?service=${encodeURIComponent(service)}&locale=en`,
    );
    expect(response.ok()).toBeTruthy();
    const payload = await response.json();
    const profiles = (Array.isArray(payload) ? payload : payload.data) as CalculatorProfile[];
    return profiles.find((profile) => profile.slug === service);
}

test("CCTV selection only exposes the matching camera, NVR and PoE class", async ({ request }) => {
    const profile = await profileFor(request, "security-camera-installation");
    expect(profile).toBeTruthy();

    const values = {
        ...initialCalculatorValues(profile!),
        camera_technology: "ip",
        camera_count: 12,
        resolution: "4mp",
    };
    const components = getCompatibleComponents(profile!, values, "small", "office", "standard");
    const keys = components.map(({ component }) => component.key);

    expect(keys).toContain("ip-camera-4mp");
    expect(keys).toContain("nvr-16ch-160mbps");
    expect(keys).toContain("poe-switch-16");
    expect(keys).not.toContain("ip-camera-2mp");
    expect(keys).not.toContain("nvr-8ch-80mbps");
});

test("low-voltage cable estimate uses area, points and reserve", async ({ request }) => {
    const profile = await profileFor(request, "low-voltage-cabling");
    expect(profile).toBeTruthy();

    const automatic = withDerivedCalculatorValues(profile!, {
        ...initialCalculatorValues(profile!),
        area_sqm: 400,
        network_points: 20,
        cable_estimation_mode: "auto",
    });
    expect(automatic.estimated_average_run_m).toBe(30);
    expect(automatic.estimated_cable_meters).toBe(672);
    expect(automatic.cable_meters).toBe(672);

    const manual = withDerivedCalculatorValues(profile!, {
        ...automatic,
        cable_estimation_mode: "manual",
        cable_meters: 725,
    });
    expect(manual.cable_meters).toBe(725);
});

test("CCTV enforces strict IP vs Analog and channel compatibility for 4 and 25 cameras", async ({ request }) => {
    const profile = await profileFor(request, "security-camera-installation");
    expect(profile).toBeTruthy();

    // 4 IP cameras -> 4ch NVR (no DVR, no analog PSU)
    const ip4 = getCompatibleComponents(profile!, {
        ...initialCalculatorValues(profile!),
        camera_technology: "ip",
        camera_count: 4,
        resolution: "4mp",
    }, "small", "office", "standard").map(({ component }) => component.key);
    expect(ip4).toContain("ip-camera-4mp");
    expect(ip4).toContain("nvr-4ch-40mbps");
    expect(ip4).toContain("poe-switch-4");
    expect(ip4).not.toContain("dvr-4ch");
    expect(ip4).not.toContain("analog-psu-12v");

    // 25 IP cameras -> 32ch NVR + 2x 24-port PoE (no 4/8/16ch NVR, no DVR)
    const ip25 = getCompatibleComponents(profile!, {
        ...initialCalculatorValues(profile!),
        camera_technology: "ip",
        camera_count: 25,
        resolution: "4mp",
    }, "large", "warehouse", "standard").map(({ component }) => component.key);
    expect(ip25).toContain("nvr-32ch-256mbps");
    expect(ip25).toContain("poe-switch-24");
    expect(ip25).not.toContain("nvr-4ch-40mbps");
    expect(ip25).not.toContain("nvr-8ch-80mbps");
    expect(ip25).not.toContain("nvr-16ch-160mbps");
    expect(ip25).not.toContain("dvr-32ch");

    // 4 Analog cameras -> 4ch DVR + 12V PSU + coaxial cable (no NVR, no PoE)
    const analog4 = getCompatibleComponents(profile!, {
        ...initialCalculatorValues(profile!),
        camera_technology: "analog",
        camera_count: 4,
        resolution: "2mp",
    }, "small", "office", "standard").map(({ component }) => component.key);
    expect(analog4).toContain("analog-camera");
    expect(analog4).toContain("dvr-4ch");
    expect(analog4).toContain("analog-psu-12v");
    expect(analog4).toContain("coaxial-cable");
    expect(analog4).not.toContain("nvr-4ch-40mbps");
    expect(analog4).not.toContain("poe-switch-4");

    // 25 Analog cameras -> 32ch DVR (no 4/8/16ch DVR, no NVR)
    const analog25 = getCompatibleComponents(profile!, {
        ...initialCalculatorValues(profile!),
        camera_technology: "analog",
        camera_count: 25,
        resolution: "4mp",
    }, "large", "warehouse", "standard").map(({ component }) => component.key);
    expect(analog25).toContain("analog-camera-5mp");
    expect(analog25).toContain("dvr-32ch");
    expect(analog25).not.toContain("dvr-4ch");
    expect(analog25).not.toContain("dvr-8ch");
    expect(analog25).not.toContain("dvr-16ch");
    expect(analog25).not.toContain("nvr-32ch-256mbps");
});

test("5 cameras + 4h UPS selects long-runtime external battery UPS and hides supplier links on public API", async ({ request }) => {
    const response = await request.get(`${api}/service-calculator/profiles?service=security-camera-installation&locale=ka`);
    expect(response.ok()).toBeTruthy();
    const rawText = await response.text();
    const rawLower = rawText.toLowerCase();

    for (const forbidden of ["intellcom", "neotech.ge", "supplier_url", "product_url", "purchase_price"]) {
        expect(rawLower).not.toContain(forbidden);
    }

    const payload = JSON.parse(rawText) as { data: CalculatorProfile[] };
    const profile = payload.data.find((item) => item.slug === "security-camera-installation");
    expect(profile).toBeTruthy();

    const derived = withDerivedCalculatorValues(profile!, {
        ...initialCalculatorValues(profile!),
        camera_technology: "ip",
        camera_count: 5,
        resolution: "4mp",
        backup_runtime_hours: 4,
    });
    expect(derived.ups_tier).toBe("long_runtime_external_battery");
    expect(derived.ups_requires_external_battery).toBe("1");

    const components = getCompatibleComponents(profile!, derived, "small", "office", "standard");
    const keys = components.map(({ component }) => component.key);
    expect(keys).toContain("ups-long-runtime-inverter");
    expect(keys).toContain("ups-external-battery");
    expect(keys).not.toContain("ups-line-interactive-1000va");
});
