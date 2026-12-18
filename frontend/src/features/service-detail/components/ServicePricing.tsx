import type { Locale } from "@/lib/locales";
import { getServicePackages } from "@/lib/service-packages";
import { getSiteSettings } from "@/lib/site-settings";
import { buildWhatsAppUrl } from "@/lib/whatsapp";
import { toPhoneHref } from "@/lib/contact-links";
import LocalizedLink from "@/components/ui/LocalizedLink";
import QuoteOptions from "./QuoteOptions";

const costFactors: Record<string, string[]> = {
    "low-voltage-cabling": [
        "სტრუქტურირებული საკაბელო სისტემების ფასი დამოკიდებულია წერტილების რაოდენობასა და კაბელის მარშრუტზე. მოგვწერეთ, სად გჭირდებათ ქსელის როზეტები და დასრულებულია თუ არა კედლების მოპირკეთება.",
        "Structured cabling costs depend on the number of outlets and cable routes. Tell us where you need outlets and whether the walls are finished.",
        "Цена структурированной кабельной системы зависит от числа точек и трасс. Укажите, где нужны розетки и завершена ли отделка стен.",
    ],
    "business-it-support": [
        "ერთჯერადი IT მხარდაჭერისთვის აღწერეთ შეფერხება და მიუთითეთ, რამდენ თანამშრომელს ეხება. ყოველთვიური მომსახურებისთვის მოგვწერეთ კომპიუტერებისა და ოფისების რაოდენობაც.",
        "For one-time IT support, describe the issue and how many people it affects. For a monthly plan, include the number of computers and offices.",
        "Для разовой IT-поддержки опишите проблему и укажите, скольким сотрудникам она мешает. Для абонентского обслуживания добавьте число компьютеров и офисов.",
    ],
    "network-installation-configuration": [
        "ერთი ოთახის სუსტი სიგნალი და მთელი ოფისის Wi-Fi ქსელის მოწყობა სხვადასხვა სამუშაოა. მიუთითეთ ფართობი, სართულების რაოდენობა და სად წყდება კავშირი.",
        "A single weak spot and a new office Wi-Fi network need different equipment. Include the floor area, number of floors and where the connection drops.",
        "Слабый сигнал в комнате и новая сеть Wi-Fi в офисе требуют разного оборудования. Укажите площадь, этажи и где пропадает связь.",
    ],
    "operating-system-installation": [
        "Windows-ის გადაყენებისას მიუთითეთ, გჭირდებათ თუ არა ფაილების გადატანა. თუ კომპიუტერი აღარ ირთვება, ფაილების მდგომარეობა წინასწარ უნდა შევამოწმოთ.",
        "For a Windows reinstall, tell us whether you need files moved. If the computer will not start, we need to check the files first.",
        "Для переустановки Windows уточните, нужен ли перенос файлов. Если компьютер не включается, сначала проверим состояние данных.",
    ],
};

const equipmentSlugs = new Set(["security-camera-installation", "intercom-access-control-installation", "low-voltage-cabling", "network-installation-configuration", "barrier-gate-installation"]);

export default async function ServicePricing({ slug, title, locale, town = "" }: {
    slug: string; title: string; locale: Locale; town?: string;
}) {
    const [{ contact }, packages] = await Promise.all([
        getSiteSettings(), equipmentSlugs.has(slug) ? getServicePackages() : [],
    ]);
    const offers = (packages ?? []).filter((item) =>
        item.service?.slug === slug && item.title && item.price?.complete === true &&
        ["fixed", "from"].includes(item.price.status) &&
        typeof item.price.amount === "number" && item.price.amount > 0 &&
        item.price.currency === "GEL" && item.inclusions?.installation === false &&
        item.inclusions.cabling === false && item.inclusions.transport === false &&
        item.inclusions.tax === false && !item.price.hasLaborItems
    ).sort((a, b) => Number(Boolean(b.bundle)) - Number(Boolean(a.bundle)) || Number(a.price.amount) - Number(b.price.amount));
    const phone = contact.phone || "571 43 01 69";
    const lang = { ka: 0, en: 1, ru: 2 }[locale];
    const factor = costFactors[slug]?.[lang];
    return (
        <div id="service-quote" className="mt-10 scroll-mt-28">
            {offers.length > 0 && (
                <section className="rounded-3xl border border-outline-variant/40 bg-surface-container-low p-5 md:p-8">
                    <h2 className="text-2xl font-bold text-white">
                        {["აღჭურვილობის საორიენტაციო ფასები", "Estimated equipment prices", "Ориентировочные цены на оборудование"][lang]}
                    </h2>
                    <p className="mt-2 max-w-3xl leading-7 text-on-surface-variant">
                        {["ფასები გადამოწმებულია 18.12.2026. მითითებულია მხოლოდ აღჭურვილობის ფასი. შეკვეთამდე დააზუსტეთ ფასი და ხელმისაწვდომი რაოდენობა.",
                        "Equipment prices checked 18 Dec 2026. Confirm price and quantity before ordering.",
                        "Цены на оборудование проверены 18.12.2026. Уточните цену и количество перед заказом."][lang]}
                    </p>
                    <ul className="my-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {offers.map(({ slug: key, title: name, price, description }) => {
                            const amount = price.amount + " ₾";
                            const message = ["გთხოვთ, გადამიმოწმოთ ფასი და მარაგი", "Please confirm price and availability", "Уточните цену и наличие"][lang];
                            const whatsapp = contact.whatsappEnabled ? buildWhatsAppUrl(contact.whatsapp, [message, name, town].filter(Boolean).join(" — ")) : "";
                            return (
                                <li className="flex flex-col justify-between gap-3 rounded-2xl border border-primary/20 bg-primary/5 p-4" key={key}>
                                    <h3 className="break-words text-base font-semibold leading-6 text-white">{name}</h3>
                                    <p className="break-words text-sm leading-6 text-on-surface-variant">{description}</p>
                                    <strong className="text-2xl text-primary">
                                        {price.status === "from" ? [amount + "-დან", "From " + amount, "От " + amount][lang] : amount}
                                    </strong>
                                    <span className="text-sm font-semibold leading-6 text-amber-200">
                                        {["ინსტალაცია ამ ფასში არ შედის!",
                                            "Installation is not included in this price!",
                                            "Монтаж в эту цену не входит!"][lang]}
                                    </span>
                                    <div className="mt-auto border-t border-white/10 pt-3 text-sm leading-6">
                                        <p>{["ფასისა და მარაგის გადასამოწმებლად მოგვწერეთ ან დაგვიკავშირდით ნომერზე", "Message us to check price and availability or call", "Для уточнения цены и наличия напишите нам или позвоните"][lang]}</p>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            <a href={toPhoneHref(phone)} className="inline-flex min-h-11 items-center rounded-xl bg-cyan-300 px-3 font-bold text-slate-950">{phone}</a>
                                            {whatsapp && <a href={whatsapp} data-analytics-service={slug} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center rounded-xl border border-emerald-300/50 px-3 font-bold text-emerald-200">WhatsApp ↗</a>}
                                        </div>
                                    </div>
                                    <LocalizedLink prefetch={false} href={`/packages#${key}`} className="inline-flex min-h-11 items-center font-semibold text-secondary underline underline-offset-4">
                                        {["დეტალები და PDF", "Details and PDF", "Подробнее и PDF"][lang]} →
                                    </LocalizedLink>
                                </li>
                            );
                        })}
                    </ul>
                    <LocalizedLink href={`/packages?service=${encodeURIComponent(slug)}`} prefetch={false} className="font-semibold text-secondary underline underline-offset-4">
                        {["შეადარეთ კომპლექტების შემადგენლობა", "Compare kit contents", "Сравнить состав комплектов"][lang]} →
                    </LocalizedLink>
                </section>
            )}
            {factor && <p className="max-w-4xl border-l-2 border-primary pl-5 leading-7 text-on-surface-variant">{factor}</p>}
            <QuoteOptions key={slug + "/" + town} slug={slug} title={title} locale={locale}
                initialTown={town} phone={contact.whatsappEnabled ? contact.whatsapp : ""} />
        </div>
    );
}
