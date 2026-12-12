import Image from "@/components/ui/Image";
import { getBackendContent, resolveBackendAsset } from "@/lib/backend";

export default async function PartnerSection() {
    const content = await getBackendContent();
    const partners = (content.partners ?? []).filter((partner) => partner.name);

    if (!partners.length) return null;

    return (
        <section className="border-y border-outline-variant/10 bg-surface-container-lowest/50 py-unit-lg">
            <div className="mx-auto max-w-container-max px-5 sm:px-6 md:px-8 lg:px-14">
                <ul className="flex flex-wrap items-center justify-center gap-3">
                    {partners.map((partner) => (
                        <li
                            className="flex min-w-0 items-center justify-center rounded-2xl border border-outline-variant/25 bg-surface-container/70 px-4 py-2.5 text-center transition hover:border-primary/40"
                            key={partner.name}
                        >
                            {partner.logo ? (
                                <Image
                                    alt={partner.name}
                                    className="h-9 w-auto max-w-36 object-contain"
                                    height={36}
                                    src={resolveBackendAsset(partner.logo, "")}
                                    variant="plain"
                                    width={144}
                                />
                            ) : (
                                <div className="min-w-0">
                                    <span className="block font-headline-sm text-sm font-bold tracking-tight text-on-surface sm:text-base">
                                        {partner.name}
                                    </span>
                                    {partner.category ? (
                                        <span className="block text-[11px] text-on-surface-variant">
                                            {partner.category}
                                        </span>
                                    ) : null}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
