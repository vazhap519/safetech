import { notFound } from "next/navigation";
import type { Metadata } from "next";

import PackageCatalogClient from "@/components/packages/PackageCatalogClient";
import PackageRequestWizard from "@/components/packages/PackageRequestWizard";
import { getServiceProjects } from "@/lib/project-api";
import JsonLd from "@/components/seo/JsonLd";
import { getBackendContactServices } from "@/lib/backend";
import { createBrandedPageMetadata } from "@/lib/cms-metadata";
import { getCurrentLocale } from "@/lib/locale-server";
import { getLanguageTag, type Locale } from "@/lib/locales";
import { firstSearchParam } from "@/lib/pagination";
import { absoluteLocalizedUrl } from "@/lib/seo";
import { getServicePackages } from "@/lib/service-packages";
import { getSiteSettings } from "@/lib/site-settings";
import { buildBreadcrumbSchema } from "@/lib/structured-data";

const copy = {
  ka: {
    title: "კამერების კომპლექტები, ქსელის კაბელები და მოწყობილობები",
    description:
      "შეადარეთ 2, 4, 8 და 16 კამერის კომპლექტები, PoE ჩამწერები, ქსელის კაბელები და დომოფონები. შეამოწმეთ ფასი და მარაგი SafeTech-თან.",
    heading: "პროდუქტები და კომპლექტები",
    intro:
      "შეადარეთ აღჭურვილობის ფასები. ინსტალაცია ამ ფასში არ შედის! ფასისა და მარაგის გადასამოწმებლად მოგვწერეთ ან დაგვირეკეთ.",
  },
  en: {
    title: "Ready-made system packages",
    description:
      "Starter, Standard and Premium packages for CCTV, networking, cabling, intercom, barriers and IT support.",
    heading: "Products and system packages",
    intro:
      "Compare equipment prices. Installation is not included. Contact us to confirm price and availability.",
  },
  ru: {
    title: "Готовые комплекты систем",
    description:
      "Стартовые, стандартные и премиум комплекты видеонаблюдения, сетей, СКС, домофонов, шлагбаумов и IT-поддержки.",
    heading: "Товары и комплекты",
    intro:
      "Сравните цены на оборудование. Монтаж в цену не входит. Уточните цену и наличие у нас.",
  },
} as const;

type PackagesPageProps = {
  searchParams?: Promise<{ service?: string | string[]; tier?: string | string[] }>;
};

export async function packagesMetadata(locale: Locale): Promise<Metadata> {
  if (!(await getSiteSettings()).packagesEnabled) notFound();
  return createBrandedPageMetadata({
    title: copy[locale].title,
    description: copy[locale].description,
    path: "/packages",
    locale,
  });
}

export async function generateMetadata(): Promise<Metadata> {
  return packagesMetadata(await getCurrentLocale());
}

export default async function PackagesPage({ searchParams }: PackagesPageProps) {
  const locale = await getCurrentLocale();
  if (!(await getSiteSettings()).packagesEnabled) notFound();
  const text = copy[locale];
  const resolvedSearchParams = searchParams ? await searchParams : undefined;
  const initialService = firstSearchParam(resolvedSearchParams?.service);
  const initialTier = firstSearchParam(resolvedSearchParams?.tier);
  const [packages, services, siteSettings] = await Promise.all([
    getServicePackages(),
    getBackendContactServices(),
    getSiteSettings(),
  ]);
  const categories = [...new Set(packages.filter(p => !p.equipmentListing).map(p => p.service.slug))];
  const examples = Object.fromEntries(await Promise.all(categories.map(async slug => {
    const photos = await getServiceProjects(slug, 5);
    const example = photos.find(p => p.image && !p.image.endsWith(".svg") && p.imageFit !== "contain");
    return [slug, example ? { image: example.image, title: example.title, slug: example.slug } : null];
  })));
  const whatsappPhone = siteSettings.contact.whatsappEnabled
    ? siteSettings.contact.whatsapp
    : "";
  const pageUrl = absoluteLocalizedUrl("/packages", locale);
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
        numberOfItems: packages.length,
        itemListElement: packages.map((item, index) => ({
          "@type": "ListItem",
          position: index + 1,
          url: item.equipmentListing
            ? absoluteLocalizedUrl("/packages/" + encodeURIComponent(item.slug), locale)
            : pageUrl + "#" + encodeURIComponent(item.slug),
          name: item.title,
          description: item.description,
        })),
      },
    },
  ];

  return (
    <div className="mx-auto max-w-container-max overflow-x-clip px-4 pb-14 pt-28 sm:px-5 sm:pb-16 sm:pt-32 md:px-8 md:pt-36 xl:px-14">
      <JsonLd data={schemas} />
      <header className="mx-auto max-w-4xl text-center">
        <h1 className="break-words text-[26px] font-bold leading-tight text-on-surface md:text-4xl">
          {text.heading}
        </h1>
        <p className="mt-3 text-base leading-7 text-on-surface-variant">
          {text.intro}
        </p>
      </header>
      <PackageCatalogClient
        examples={examples}
        packages={packages}
        locale={locale}
        initialService={initialService}
        initialTier={initialTier}
        whatsappPhone={whatsappPhone}
        phone={siteSettings.contact.phone}
      />
      <PackageRequestWizard
        services={services}
        packages={packages.filter((item) => !item.equipmentListing).map((item) => ({
          slug: item.slug,
          title: item.title,
          serviceSlug: item.service.slug,
        }))}
      />
    </div>
  );
}
