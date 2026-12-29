import type { Metadata } from "next";
import Link from "next/link";

import JsonLd from "@/components/seo/JsonLd";
import { createBrandedPageMetadata } from "@/lib/cms-metadata";
import { getCurrentLocale } from "@/lib/locale-server";
import { getLanguageTag } from "@/lib/locales";
import { absoluteLocalizedUrl, localizeHref } from "@/lib/seo";
import { buildBreadcrumbSchema } from "@/lib/structured-data";

const content = {
  ka: { title: "გადაწყვეტილებები ობიექტის ტიპის მიხედვით", description: "სახლების, ოფისების, მაღაზიების, საწყობების, სასტუმროების, კორპუსებისა და საწარმოებისთვის შესაბამისი IT და უსაფრთხოების სისტემები.", heading: "აირჩიეთ თქვენი ობიექტი", intro: "თითოეული ობიექტისთვის გაჩვენებთ შესაბამის სერვისებსა და საწყის კომპლექტაციებს. საბოლოო პროექტი ობიექტის პარამეტრებით ზუსტდება.", open: "კომპლექტაციების ნახვა", types: [["სახლი", "კამერები, Wi‑Fi, დომოფონი, დაშვება და სუსტი დენების კაბელირება."], ["ოფისი", "ქსელი, Wi‑Fi, IT მხარდაჭერა, დაშვება და ვიდეოსამეთვალყურეო სისტემა."], ["მაღაზია", "კამერები, ქსელი, POS ინფრასტრუქტურა და დისტანციური IT მხარდაჭერა."], ["საწყობი", "გარე/შიდა კამერები, დიდი არქივი, ქსელი, დაშვება და შლაგბაუმი."], ["სასტუმრო", "სტაბილური Wi‑Fi, კამერები, დაშვება, დომოფონი და ცენტრალიზებული ქსელი."], ["კორპუსი", "დომოფონი, ეზოს კამერები, შლაგბაუმი და საერთო ქსელური ინფრასტრუქტურა."], ["საწარმო", "ინდუსტრიული ქსელი, პერიმეტრის კამერები, LPR, დაშვება და სარეზერვო კვება."]] },
  en: { title: "Solutions by property type", description: "IT and security systems for homes, offices, shops, warehouses, hotels, apartment buildings and factories.", heading: "Choose your property", intro: "See relevant services and starter packages for each property. The final design is confirmed from actual site parameters.", open: "View packages", types: [["House", "CCTV, Wi‑Fi, intercom, access control and low-voltage cabling."], ["Office", "Network, Wi‑Fi, IT support, access control and CCTV."], ["Shop", "CCTV, networking, POS infrastructure and remote IT support."], ["Warehouse", "Indoor/outdoor cameras, long retention, networking, access and barriers."], ["Hotel", "Reliable Wi‑Fi, CCTV, access control, intercom and centralized networking."], ["Apartment building", "Intercom, common-area CCTV, barrier gate and shared network infrastructure."], ["Factory", "Industrial networking, perimeter CCTV, LPR, access control and backup power."]] },
  ru: { title: "Решения по типу объекта", description: "IT и системы безопасности для домов, офисов, магазинов, складов, гостиниц, жилых домов и предприятий.", heading: "Выберите тип объекта", intro: "Для каждого объекта показаны подходящие услуги и стартовые комплекты. Итоговый проект уточняется по параметрам объекта.", open: "Смотреть комплекты", types: [["Дом", "Камеры, Wi‑Fi, домофон, контроль доступа и слаботочная кабельная сеть."], ["Офис", "Сеть, Wi‑Fi, IT-поддержка, контроль доступа и видеонаблюдение."], ["Магазин", "Камеры, сеть, POS-инфраструктура и удалённая IT-поддержка."], ["Склад", "Внутренние и наружные камеры, архив, сеть, доступ и шлагбаум."], ["Гостиница", "Стабильный Wi‑Fi, камеры, доступ, домофон и централизованная сеть."], ["Жилой дом", "Домофон, камеры общих зон, шлагбаум и общая сетевая инфраструктура."], ["Предприятие", "Промышленная сеть, камеры периметра, LPR, доступ и резервное питание."]] },
} as const;

const solutionTargets = [
  ["house", "security-camera-installation"],
  ["office", "network-installation-configuration"],
  ["shop", "security-camera-installation"],
  ["warehouse", "security-camera-installation"],
  ["hotel", "network-installation-configuration"],
  ["apartment-building", "intercom-access-control-installation"],
  ["factory", "security-camera-installation"],
] as const;

export async function generateMetadata(): Promise<Metadata> {
  const locale = await getCurrentLocale();
  return createBrandedPageMetadata({ title: content[locale].title, description: content[locale].description, path: "/solutions", locale });
}

import { getSiteSettings } from "@/lib/site-settings";
export default async function SolutionsPage() {
  const { packagesEnabled } = await getSiteSettings();
  const locale = await getCurrentLocale();
  const text = content[locale];
  const pageUrl = absoluteLocalizedUrl("/solutions", locale);
  const schemas = [
    {
      "@context": "https://schema.org",
      ...buildBreadcrumbSchema([
        { name: "SafeTech", url: absoluteLocalizedUrl("/", locale) },
        { name: text.heading, url: pageUrl },
      ]),
    },
    {
      "@context": "https://schema.org",
      "@type": "CollectionPage",
      name: text.title,
      description: text.description,
      url: pageUrl,
      inLanguage: getLanguageTag(locale),
      mainEntity: {
        "@type": "ItemList",
        numberOfItems: text.types.length,
        itemListElement: text.types.map(([name, description], index) => {
          const [objectType, service] = solutionTargets[index];
          return {
            "@type": "ListItem",
            position: index + 1,
            name,
            description,
            url: absoluteLocalizedUrl(packagesEnabled ? `/packages?object=${objectType}&service=${service}` : `/services/${service}`, locale),
          };
        }),
      },
    },
  ];
  return <div className="mx-auto max-w-container-max px-5 pb-12 pt-28 md:px-8 md:pb-16 md:pt-32 xl:px-14"><JsonLd data={schemas} /><header className="mx-auto max-w-4xl text-center"><h1 className="text-4xl font-bold text-on-surface md:text-6xl">{text.heading}</h1><p className="mt-5 text-lg leading-8 text-on-surface-variant">{text.intro}</p></header><section className="mt-12 grid gap-5 md:grid-cols-2 xl:grid-cols-3">{text.types.map(([name, description], index) => { const [objectType, service] = solutionTargets[index]; return <article className="rounded-2xl border border-outline-variant/30 bg-surface-container p-6" key={name}><h2 className="text-2xl font-bold text-on-surface">{name}</h2><p className="mt-3 leading-7 text-on-surface-variant">{description}</p><Link className="mt-6 inline-flex font-semibold text-primary" href={localizeHref(packagesEnabled ? `/packages?object=${objectType}&service=${service}#quote-wizard` : `/services/${service}`, locale)}>{packagesEnabled ? text.open : {ka:"სერვისი",en:"Service",ru:"Услуга"}[locale]} →</Link></article>; })}</section></div>;
}
