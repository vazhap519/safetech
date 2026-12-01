import Left from "@/components/Contact/Form/Left";
import Right from "@/components/Contact/Form/Right";
import { buildServerApiUrl } from "@/lib/backend-api";
import { getCurrentLocale } from "@/lib/locale-server";

type ServiceOption = {
    slug: string;
    label: string;
};

async function getContactServiceOptions(locale: string): Promise<ServiceOption[]> {
    try {
        const response = await fetch(
            buildServerApiUrl(
                `/services/options?locale=${encodeURIComponent(locale)}`,
            ),
            {
                next: { revalidate: 300, tags: ["cms"] },
                signal: AbortSignal.timeout(3000),
            },
        );

        if (!response.ok) return [];

        const payload = (await response.json()) as { data?: ServiceOption[] };

        return (payload.data ?? []).filter(
            (service) => service.slug && service.label,
        );
    } catch {
        return [];
    }
}

export default async function Form() {
    const locale = await getCurrentLocale();
    const serviceOptions = await getContactServiceOptions(locale);

    return (
        <section
            id="contact-form"
            className="relative scroll-mt-24 py-10 sm:py-12 lg:py-16"
        >
            <div className="mx-auto max-w-container-max px-4 sm:px-6 lg:px-margin-desktop">
                <div className="grid grid-cols-1 items-start gap-5 sm:gap-6 lg:grid-cols-12 lg:gap-8">
                    <Left serviceOptions={serviceOptions} />
                    <Right />
                </div>
            </div>
        </section>
    );
}
