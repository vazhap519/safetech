import "server-only";

import { getServerApiBase } from "@/lib/backend-api";
import { getCurrentLocale } from "@/lib/locale-server";

export type ServicePackage = {
    id: number;
    equipmentListing?: boolean;
    bundle?: boolean;
    slug: string;
    title: string;
    description: string;
    service: { slug: string; name: string };
    price: {
        status: "fixed" | "from" | "quote";
        amount: number | null;
        compareAtAmount?: number | null;
        discountPercent?: number | null;
        promoBadge?: string | null;
        equipmentAmount?: number | null;
        laborAmount?: number | null;
        hasLaborItems?: boolean;
        equipmentComplete?: boolean;
        currency: string;
        complete?: boolean;
    };
    inclusions: Record<
        "installation" | "cabling" | "transport",
        boolean
    > & { tax: boolean | null };
    warranty: string;
    availability: string;
    items: Array<{
        key: string;
        name: string;
        brand?: string | null;
        model?: string | null;
        category: string;
        quantity: number;
        unit: string;
        unitPrice: number | null;
        lineTotal: number | null;
        warrantyMonths?: number | null;
    }>;
};

export async function getServicePackages(): Promise<ServicePackage[]> {
    const locale = await getCurrentLocale();

    try {
        const response = await fetch(
            `${getServerApiBase()}/service-packages?equipment=1&locale=${locale}`,
            {
                next: { revalidate: 300, tags: ["cms"] },
                signal: AbortSignal.timeout(7000),
            },
        );

        if (!response.ok) return [];

        const rows = ((await response.json()) as { data: ServicePackage[] }).data;
        // Keep custom requests without outdated supplier prices or stock claims.
        return rows.filter(row => !row.items.some(part => part.key.startsWith("neotech-kit-")))
            .map((row): ServicePackage => row.equipmentListing ? row : ({
                ...row, availability: "",
                price: { status: "quote", amount: null, currency: "GEL", hasLaborItems: row.price.hasLaborItems },
                items: row.items.map(part => ({ ...part, unitPrice: null, lineTotal: null })),
            }));
    } catch {
        return [];
    }
}
