import { cache } from "react";
import { notFound } from "next/navigation";
import { ProductPhoto, ProductActions } from "@/components/packages/Equipment";
import FeaturedProjectCard from "@/components/Projects/FeaturedProjectCard";
import LocalServiceLinks from "@/components/seo/LocalServiceLinks";
import JsonLd from "@/components/seo/JsonLd";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { getCurrentLocale } from "@/lib/locale-server";
import { getServicePackages, type ServicePackage } from "@/lib/service-packages";
import { absoluteLocalizedUrl, absoluteSiteUrl, createMetadata } from "@/lib/seo";
import { getServiceProjects } from "@/lib/project-api";
import { getSiteSettings } from "@/lib/site-settings";
import { buildBreadcrumbSchema } from "@/lib/structured-data";
import { buildWhatsAppUrl } from "@/lib/whatsapp";

type Props = {params:Promise<{slug:string}>};
const load = cache(async (slug:string) => {
    if (!(await getSiteSettings()).packagesEnabled) notFound();
    if(!/^equipment-(?:\d{5}|(?:starter-2|standard-4|premium-8|premium-16)(?:-archive)?)$/.test(slug)) notFound();
    const [locale,all] = await Promise.all([getCurrentLocale(),getServicePackages()]);
    if(!all.length) throw new Error("Equipment catalog unavailable");
    const products=all.filter(row=>row.equipmentListing);
    const item=products.find(row=>row.slug===slug);
    if(!item) notFound();
    const path="/packages/"+slug;
    const t=(ka:string,en:string,ru:string)=>({ka,en,ru})[locale];
    return {item,locale,t,products,path,url:absoluteLocalizedUrl(path,locale)};
});

export async function generateMetadata({params}:Props) {
    const {item,locale,t,path}=await load((await params).slug);
    return createMetadata({
        title:item.title+" | SafeTech",
        description:item.title+". "+item.description+" "+t("დაგვიკავშირდით ფასისა და მარაგის გადასამოწმებლად. ინსტალაცია ამ ფასში არ შედის!","Contact us to confirm price and stock. Installation excluded.","Уточните цену и наличие. Монтаж не включён."),
        locale,path,image:"/catalog-photo/"+item.items[0].key,
    });
}

const gel=(amount:number)=>amount.toFixed(2).replace(/\.00$/,"")+" ₾";
function guidance(item:ServicePackage):readonly [string,string,string] {
    if(item.slug==="equipment-premium-16-archive") return [
        "ჩამწერს 16 PoE პორტი აქვს. კაბელის რაოდენობა შეადარეთ 16 ხაზის ჯამურ სიგრძეს. დისკის შევსების დრო ბიტრეიტზეა დამოკიდებული, ხოლო UPS-ის მუშაობის დრო დატვირთვაზე.",
        "The recorder has 16 PoE ports. Check total cable length across all 16 runs. Retention depends on bitrate and UPS runtime on load.",
        "У регистратора 16 портов PoE. Сверьте суммарную длину линий. Глубина архива зависит от битрейта, а время работы ИБП от нагрузки."];
    if(item.bundle) return item.slug.endsWith("-archive")
        ? ["დისკი განკუთვნილია ადგილობრივი ჩანაწერისთვის. არქივის ხანგრძლივობა დამოკიდებულია ბიტრეიტსა და ჩაწერის რეჟიმზე. 305 მ კაბელი ერთი ხვეულია და რამდენიმე ხაზზე ნაწილდება.",
           "Recording time depends on bitrate and recording mode. The 305 m reel is for multiple cable runs.",
           "Срок хранения зависит от битрейта и режима записи. Бухта 305 м рассчитана на несколько линий." ] as const
        : ["კამერები და ჩამწერი შერჩეულია ერთად. ადგილობრივი არქივისთვის დაგჭირდებათ მყარი დისკიც. შეადარეთ ვერსია დისკითა და კაბელით.",
           "For local recording, add a hard drive. Compare the version with storage and cable.",
           "Для локальной записи нужен диск. Сравните комплект с диском и кабелем."] as const;
    switch(item.items[0].key) {
        case "16121": case "17842": case "14378":
            return ["შერჩევისთვის გამოგვიგზავნეთ ხედვის ადგილის ფოტო და მიუთითეთ მანძილი ობიექტამდე. თუ ჩამწერი უკვე გაქვთ, მოგვწერეთ მისი მოდელი.",
                "Send a photo of the area, viewing distance and your existing recorder model.",
                "Пришлите фото зоны наблюдения, расстояние до объекта и модель регистратора."] as const;
        case "21513":
            return ["დისკის შერჩევამდე შეამოწმეთ ჩამწერის მაქსიმალური ტევადობა და თავისუფალი SATA პორტი.","Check the recorder capacity limit and available SATA port.","Проверьте максимальный объём диска и свободный порт SATA."] as const;
        case "19050":
            return ["მოგვწერეთ რომელი მოწყობილობების კვება გჭირდებათ და რამდენი წუთით. მუშაობის დრო დამოკიდებულია დატვირთვაზე.","Share the connected devices and required runtime. Backup duration depends on load.","Укажите устройства и требуемое время работы. Оно зависит от нагрузки."] as const;
        case "19983": case "14298": case "14811": case "15756": case "15758":
            return ["მოგვწერეთ კამერების რაოდენობა და რეზოლუცია, ასევე რამდენი დღის ჩანაწერი გჭირდებათ. დისკი ცალკე შეირჩევა.","Tell us the camera count, resolution and days of recording required. Disk sold separately.","Укажите число камер, разрешение и срок хранения. Диск подбирается отдельно."] as const;
        case "11689": case "05099": case "05651":
            return ["ფასი მითითებულია სრულ ხვეულზე. კაბელის შესარჩევად მიუთითეთ თითოეული ხაზის სიგრძე და სად გადის ტრასა, შენობაში თუ გარეთ.","Priced per reel. Tell us the length of each run and whether it is indoors or outdoors.","Цена за бухту. Укажите длину каждой линии и место прокладки, в помещении или на улице."] as const;
        case "14285": case "15380":
            return ["მოგვწერეთ კარის ტიპი და არსებული გაყვანილობის შესახებ. ელექტროსაკეტის თავსებადობას ცალკე შევამოწმებთ.","Describe the door and existing wiring so we can check lock compatibility.","Укажите тип двери и проводки для проверки совместимости замка."] as const;
        case "19313": case "17193":
            return ["მოგვწერეთ გასასვლელის სიგანე და დამონტაჟების მხარე. ისრისა და მექანიზმის თავსებადობა გადაამოწმეთ შეკვეთამდე.","Send the opening width and mounting side. Confirm arm and drive compatibility before ordering.","Укажите ширину проезда и сторону установки. Уточните совместимость стрелы и привода."] as const;
        default:
            return ["მოგვწერეთ რამდენი მოწყობილობის შეერთება გჭირდებათ და რომელს სჭირდება ქსელის კაბელით კვება (PoE).","Tell us the device count and which devices need Power over Ethernet.","Укажите число устройств и каким из них нужно питание PoE."] as const;
    }
}

export default async function Detail({params}:Props) {
    const {item,locale,t,products,url}=await load((await params).slug);
    const [{contact},projects]=await Promise.all([getSiteSettings(),getServiceProjects(item.service.slug,6)]);
    const gallery=projects.filter(p=>p.image && !p.image.endsWith(".svg") && p.imageFit!=="contain");
    const phone=contact.phone;
    const catalog=t("პროდუქტები","Products","Товары");
    const confirm=t("ფასისა და მარაგის გადასამოწმებლად მოგვწერეთ ან დაგვიკავშირდით ნომერზე","Message us to confirm price and stock or call","Чтобы уточнить цену и наличие, напишите или позвоните");
    const wa=contact.whatsappEnabled?buildWhatsAppUrl(contact.whatsapp,t("გთხოვთ, გადამიმოწმოთ ფასი და მარაგი","Please confirm price and stock","Уточните цену и наличие")+" · "+item.title+" "+url):"";
    const related=products.filter(p=>p.slug!==item.slug && p.service.slug===item.service.slug);
    const alternatives=related.filter(p=>item.bundle ? p.bundle : p.items.some(i=>i.key===item.items[0].key));
    const counterpart=related.find(p=>p.slug===item.slug.replace(/-archive$/,"") || p.slug===item.slug+"-archive");
    const choices=[...new Set([...(counterpart?[counterpart]:[]),...alternatives,...related])].slice(0,6);
    const catalogUrl=absoluteLocalizedUrl("/packages",locale);
    const product={"@context":"https://schema.org","@type":"Product",name:item.title,url,
        sku:item.bundle?item.slug:item.items[0].key,description:item.description,
        image:item.items.map(i=>absoluteSiteUrl("/catalog-photo/"+i.key)),
        ...(item.price.amount!=null?{offers:{"@type":"Offer",price:item.price.amount,priceCurrency:"GEL",url}}:{})};
    return <div className="mx-auto max-w-6xl break-words px-4 pb-24 pt-32 sm:px-8 md:pt-40">
        <JsonLd data={[{"@context":"https://schema.org",...buildBreadcrumbSchema([{name:"SafeTech",url:absoluteLocalizedUrl("/",locale)},{name:catalog,url:catalogUrl},{name:item.title,url}])},product]}/>
        <nav className="mb-6 flex flex-wrap gap-3 text-sm text-secondary">
            <LocalizedLink href="/packages">← {catalog}</LocalizedLink>
            <span>/</span><LocalizedLink href={"/services/"+item.service.slug}>{item.service.name}</LocalizedLink>
        </nav>
        <div className="grid gap-7 lg:grid-cols-2">
            <section className="space-y-5">
                <ProductPhoto item={item} large/>
                <p className="text-xs font-bold uppercase tracking-widest text-primary">SafeTech Georgia · {item.bundle?item.slug.slice(10):item.items[0].key}</p>
                <h1 className="text-2xl font-bold leading-snug md:text-4xl">{item.title}</h1>
                <a href="#offer" className="flex min-h-12 flex-wrap items-center justify-between gap-2 rounded-xl border border-primary/40 bg-primary/10 p-4 font-bold text-primary lg:hidden">
                    <span className="text-xl">{item.price.amount!=null?gel(item.price.amount):t("ფასი მოთხოვნით","Request price","Цена по запросу")}</span>
                    <span className="text-sm">{t("ფასისა და მარაგის დაზუსტება","Check price and stock","Уточнить цену и наличие")} ↓</span>
                    <span className="w-full text-xs text-amber-200">{t("ინსტალაცია ამ ფასში არ შედის!","Installation is not included in this price!","Монтаж в эту цену не входит!")}</span>
                </a>
                <p className="leading-7 text-on-surface-variant">{item.description}</p>
                <p className="rounded-xl border-l-4 border-primary bg-surface-container p-4 leading-7">{t(...guidance(item))}</p>
            </section>
            <section id="offer" className="scroll-mt-28 rounded-3xl border border-white/10 bg-surface-container p-5 sm:p-7">
                <h2 className="text-lg font-semibold">{t("შემადგენლობა და ფასი","Contents and price","Состав и цена")}</h2>
                {item.items.map(part=><div key={part.key} className="my-4 flex flex-wrap justify-between gap-2 border-b border-white/10 pb-4">
                    <div className="min-w-0">
                        {item.bundle?<LocalizedLink className="text-secondary underline" href={"/packages/equipment-"+part.key}>{part.model}</LocalizedLink>:part.model}
                        <p className="text-sm text-on-surface-variant">{part.name} · {part.quantity} {part.unit} {part.unitPrice!=null && " × "+gel(part.unitPrice)}</p>
                    </div>
                    {part.lineTotal!=null && <strong>{gel(part.lineTotal)}</strong>}
                </div>)}
                <p className="text-3xl font-bold text-primary">{item.price.amount!=null?gel(item.price.amount):t("ფასი მოთხოვნით","Request price","Цена по запросу")}</p>
                <p className="my-3 text-sm">{item.availability}</p>
                <p className="font-semibold text-amber-200">{t("ინსტალაცია ამ ფასში არ შედის!","Installation is not included in this price!","Монтаж в эту цену не входит!")}</p>
                <p className="my-4 text-sm leading-6">{confirm} {phone}</p>
                <ProductActions item={item} phone={phone} wa={wa} locale={locale}/>
            </section>
        </div>
        {choices.length>0 && <section className="mt-12"><h2 className="mb-5 text-2xl font-bold">{t("შეადარეთ სხვა ვარიანტებს","Compare options","Сравните варианты")}</h2>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{choices.map(p=><LocalizedLink prefetch={false} className="rounded-2xl border border-white/10 bg-surface-container p-4 hover:border-primary" key={p.slug} href={"/packages/"+p.slug}>
                <ProductPhoto item={p}/><span className="my-3 block">{p.title}</span><strong className="text-primary">{p.price.amount!=null && gel(p.price.amount)} →</strong>
            </LocalizedLink>)}</div>
        </section>}
        {gallery.length>0 && <section className="mt-12"><h2 className="mb-5 text-2xl font-bold">{t("ამ მიმართულებით შესრულებული პროექტები","Projects for this service","Проекты по этому направлению")}</h2>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{gallery.map(project=><FeaturedProjectCard key={project.slug} project={project}/>)}</div>
        </section>}
        <div className="mt-12"><LocalServiceLinks serviceSlug={item.service.slug} locale={locale}/></div>
    </div>;
}
