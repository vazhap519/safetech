import type { Metadata } from "next";

import PackageCatalogClient from "@/components/packages/PackageCatalogClient";
import PackageRequestWizard from "@/components/packages/PackageRequestWizard";
import { getBackendContactServices } from "@/lib/backend";
import { getCurrentLocale } from "@/lib/locale-server";
import type { Locale } from "@/lib/locales";
import { firstSearchParam } from "@/lib/pagination";
import { createMetadata } from "@/lib/seo";
import { getServicePackages } from "@/lib/service-packages";

const copy = {
  ka: {
    title: "მზა კომპლექტაციები და სისტემები",
    description:
      "კამერების, ქსელის, კაბელირების, დომოფონის, შლაგბაუმისა და IT მხარდაჭერის დამწყები, საშუალო და უმაღლესი კომპლექტაციები.",
    heading: "მზა კომპლექტაციების კატალოგი",
    intro:
      "აირჩიეთ სერვისი და კომპლექტაციის დონე. ფასები საორიენტაციოა და საბოლოოდ ზუსტდება ობიექტის, კაბელის სიგრძისა და არჩეული მოწყობილობების მიხედვით.",
  },
  en: {
    title: "Ready-made system packages",
    description:
      "Starter, Standard and Premium packages for CCTV, networking, cabling, intercom, barriers and IT support.",
    heading: "System package catalog",
    intro:
      "Filter by service and tier. Prices are indicative and are confirmed according to the site, cable length and selected equipment.",
  },
  ru: {
    title: "Готовые комплекты систем",
    description:
      "Стартовые, стандартные и премиум комплекты видеонаблюдения, сетей, СКС, домофонов, шлагбаумов и IT-поддержки.",
    heading: "Каталог готовых комплектов",
    intro:
      "Выберите услугу и уровень комплекта. Цены ориентировочные и уточняются с учётом объекта, длины кабеля и выбранного оборудования.",
  },
} as const;

type PackagesPageProps = {
  searchParams?: Promise<{ service?: string | string[]; tier?: string | string[] }>;
};

function packagesMetadata(locale: Locale): Metadata {
  return createMetadata({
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
  const text = copy[locale];
  const resolvedSearchParams = searchParams ? await searchParams : undefined;
  const initialService = firstSearchParam(resolvedSearchParams?.service);
  const initialTier = firstSearchParam(resolvedSearchParams?.tier);
  const [packages, services] = await Promise.all([
    getServicePackages(),
    getBackendContactServices(),
  ]);

  return (
    <div className="mx-auto max-w-container-max overflow-x-clip px-4 pb-14 pt-28 sm:px-5 sm:pb-16 sm:pt-32 md:px-8 md:pt-36 xl:px-14">
      <header className="mx-auto max-w-4xl text-center">
        <h1 className="break-words text-3xl font-bold leading-tight text-on-surface sm:text-4xl md:text-6xl">
          {text.heading}
        </h1>
        <p className="mt-5 text-lg leading-8 text-on-surface-variant">
          {text.intro}
        </p>
      </header>
      <PackageCatalogClient
        packages={packages}
        locale={locale}
        initialService={initialService}
        initialTier={initialTier}
      />
      <PackageRequestWizard
        services={services}
        packages={packages.map((item) => ({
          slug: item.slug,
          title: item.title,
          serviceSlug: item.service.slug,
        }))}
      />
    </div>
  );
}
