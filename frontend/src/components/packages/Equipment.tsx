"use client";

import Image from "next/image";
import { useEffect } from "react";
import { trackEvent } from "@/lib/analytics";
import type { ServicePackage } from "@/lib/service-packages";
import type { Locale } from "@/lib/locales";
import { toPhoneHref } from "@/lib/contact-links";
import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";

export function ProductPhoto({item, large=false}:{item:ServicePackage;large?:boolean}) {
    return <div className={`flex items-center justify-center gap-2 rounded-2xl bg-white p-4 ${large?"min-h-64 flex-wrap":"h-36"}`}>
        {item.items.map(part=><div key={part.key} className={`relative min-w-0 ${large && item.bundle?"w-[29%]":"flex-1"}`}>
            <Image src={"/catalog-photo/"+part.key} alt={part.model || part.name} width={300} height={230}
                unoptimized loading={large?"eager":"lazy"}
                className={`mx-auto w-full object-contain ${large && !item.bundle?"h-56":"h-28"}`}/>
            {item.bundle && <span className="block text-center text-xs font-bold text-slate-800">{part.quantity} {part.unit}</span>}
        </div>)}
    </div>;
}

export function ProductActions({item,phone,wa,locale}:{item:ServicePackage;phone:string;wa:string;locale:Locale}) {
    const lang={ka:0,en:1,ru:2}[locale];
    const data={package_slug:item.slug, service_slug:item.service.slug};
    useEffect(()=>{
        trackEvent("equipment_view",{package_slug:item.slug,service_slug:item.service.slug});
    },[item.slug,item.service.slug]);
    const request=["ფასისა და მარაგის დაზუსტება","Confirm price and stock","Уточнить цену и наличие"][lang];
    return <div className="grid gap-3 sm:grid-cols-2">
        <div className="contents" onClickCapture={()=>trackEvent("equipment_quote_open",data)}>
            <ConsultationTrigger className="min-h-12 rounded-xl bg-primary-container p-3 font-semibold text-on-primary-container sm:col-span-2"
                prefill={{serviceSlug:item.service.slug,message:request+" · "+item.title+" ("+item.slug+")"}}>{request}</ConsultationTrigger>
        </div>
        {phone && <a className="rounded-xl border border-white/30 p-3 text-center font-bold" href={toPhoneHref(phone)}
           onClick={()=>trackEvent("equipment_call",data)}>{phone}</a>}
        {wa && <a className="rounded-xl bg-emerald-800 p-3 text-center font-bold text-white" href={wa}
            onClick={()=>trackEvent("equipment_whatsapp",data)} target="_blank" rel="noopener noreferrer">WhatsApp ↗</a>}
        {item.price.amount != null && <a className="inline-flex min-h-11 items-center text-secondary underline"
            onClick={()=>trackEvent("package_pdf_download",data)}
            href={`/api/service-packages/${item.slug}/pdf?locale=${locale}&installation=0`}>
            {["შეთავაზება PDF ფორმატში","PDF quote","Предложение PDF"][lang]} ↓</a>}
    </div>;
}
