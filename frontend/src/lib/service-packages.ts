import "server-only";

import { getServerApiBase } from "@/lib/backend-api";
import { getCurrentLocale } from "@/lib/locale-server";

export type ServicePackage = {
    id: number;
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
        "installation" | "cabling" | "transport" | "tax",
        boolean
    >;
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
            `${getServerApiBase()}/service-packages?locale=${locale}`,
            {
                next: { revalidate: 300, tags: ["cms"] },
                signal: AbortSignal.timeout(7000),
            },
        );

        if (!response.ok) return [];

        return ((await response.json()) as { data: ServicePackage[] }).data;
    } catch {
        return [];
    }
}
