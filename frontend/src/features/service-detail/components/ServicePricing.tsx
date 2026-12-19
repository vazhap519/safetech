import type { Locale } from "@/lib/locales";
import { getServicePackages } from "@/lib/service-packages";
import { getSiteSettings } from "@/lib/site-settings";
import { buildWhatsAppUrl } from "@/lib/whatsapp";
import { toPhoneHref } from "@/lib/contact-links";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { ProductPhoto } from "@/components/packages/Equipment";
import QuoteOptions from "./QuoteOptions";

const costFactors: Record<string, string[]> = {
    "barrier-gate-installation": [
        "შლაგბაუმის მექანიზმი და ისარი ცალკე პოზიციებია. მოგვწერეთ გასასვლელის სიგანე, მოძრაობის სიხშირე და როგორ გსურთ გახსნა — პულტით, ტელეფონით თუ ბარათით. შევამოწმებთ მოდელების თავსებადობას.",
        "The drive and arm are separate items. Tell us the opening width, traffic frequency and whether you prefer remote, phone or card access so we can check compatibility.",
        "Привод и стрела указаны отдельно. Сообщите ширину проезда, интенсивность движения и способ открытия — пультом, телефоном или картой. Проверим совместимость.",
    ],
    "security-camera-installation": [
        "მოგვწერეთ, რომელი ადგილები უნდა ჩანდეს კადრში და რამდენი დღის ჩანაწერი გჭირდებათ. საბაზისო კომპლექტს დისკი და კაბელი არ მოჰყვება. არქივის ვარიანტში შედის 6 TB დისკი და 305 მ კაბელი.",
        "Tell us which areas need coverage and how many days of footage you need. Base kits exclude disk and cable. Archive kits include a 6 TB disk and a 305 m reel.",
        "Укажите зоны наблюдения и нужный срок хранения. В базовых комплектах нет диска и кабеля. Варианты с архивом включают диск 6 ТБ и бухту 305 м.",
    ],
    "intercom-access-control-installation": [
        "მოგვწერეთ რამდენი შესასვლელი გაქვთ, რა ტიპის საკეტი დგას და გსურთ თუ არა ზარის ტელეფონზე მიღება. თუ კაბელი უკვე გაყვანილია, მიუთითეთ მისი ტიპი.",
        "Tell us the entrance count, lock type, existing wiring and whether calls should reach your phone.",
        "Укажите число входов, тип замка и проводки, а также хотите ли вы принимать вызовы на телефоне.",
    ],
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
        item.equipmentListing && item.inclusions.transport === false && !item.price.hasLaborItems
    ).sort((a, b) => Number(Boolean(b.bundle)) - Number(Boolean(a.bundle)) || Number(a.price.amount) - Number(b.price.amount));
    const phone = contact.phone || "571 43 01 69";
    const lang = { ka: 0, en: 1, ru: 2 }[locale];
    const factor = costFactors[slug]?.[lang];
    return (
        <div id="service-quote" className="mt-10 scroll-mt-28">
            {offers.length > 0 && (
                <a href="#equipment-prices" className="mb-5 inline-flex min-h-12 items-center rounded-xl border border-primary/40 bg-primary/10 px-5 py-3 font-semibold text-primary">
                    {["აღჭურვილობის ფასებზე გადასვლა", "See equipment prices", "Цены на оборудование"][lang]} ↓
                </a>
            )}
            {factor && <p className="max-w-4xl border-l-2 border-primary pl-5 leading-7 text-on-surface-variant">{factor}</p>}
            <QuoteOptions key={slug + "/" + town} slug={slug} title={title} locale={locale}
                initialTown={town} phone={contact.whatsappEnabled ? contact.whatsapp : ""} />
            {offers.length > 0 && (
                <section id="equipment-prices" className="mt-8 scroll-mt-28 rounded-3xl border border-outline-variant/40 bg-surface-container-low p-5 md:p-8">
                    <h2 className="text-2xl font-bold text-white">
                        {["აღჭურვილობის საორიენტაციო ფასები", "Estimated equipment prices", "Ориентировочные цены на оборудование"][lang]}
                    </h2>
                    <p className="mt-2 max-w-3xl leading-7 text-on-surface-variant">
                        {["მითითებულია მხოლოდ აღჭურვილობის ფასი. შეკვეთამდე დააზუსტეთ ფასი და ხელმისაწვდომი რაოდენობა.",
                        "Confirm price and quantity before ordering.",
                        "Уточните цену и количество перед заказом."][lang]}
                    </p>
                    <ul className="my-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {offers.map((item) => {
                            const { slug: key, title: name, price, description } = item;
                            const amount = price.amount?.toFixed(2).replace(/\.00$/, "") + " ₾";
                            const message = ["გთხოვთ, გადამიმოწმოთ ფასი და მარაგი", "Please confirm price and availability", "Уточните цену и наличие"][lang];
                            const whatsapp = contact.whatsappEnabled ? buildWhatsAppUrl(contact.whatsapp, [message, name, town].filter(Boolean).join(" — ")) : "";
                            return (
                                <li className="flex flex-col justify-between gap-3 rounded-2xl border border-primary/20 bg-primary/5 p-4" key={key}>
                                    <LocalizedLink href={`/packages/${key}`} prefetch={false} className="block hover:text-primary">
                                        <ProductPhoto item={item} />
                                        <h3 className="mt-3 break-words text-base font-semibold leading-6">{name}</h3>
                                    </LocalizedLink>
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
                                    <LocalizedLink prefetch={false} href={`/packages/${key}`} className="inline-flex min-h-11 items-center font-semibold text-secondary underline underline-offset-4">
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

        </div>
    );
}
