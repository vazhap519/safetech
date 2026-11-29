import type { Metadata } from "next";

import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import PackageRequestWizard from "@/components/packages/PackageRequestWizard";
import { getBackendContactServices } from "@/lib/backend";
import { getCurrentLocale } from "@/lib/locale-server";
import type { Locale } from "@/lib/locales";
import { createMetadata } from "@/lib/seo";
import { getServicePackages } from "@/lib/service-packages";

const copy = {
  ka: {
    title: "მზა კომპლექტაციები და სისტემები",
    description:
      "კამერების, დომოფონის, დაშვების კონტროლისა და შლაგბაუმის კომპლექტაციები.",
    heading: "მზა კომპლექტაციების კატალოგი",
    intro:
      "ფასები საორიენტაციოა და საბოლოოდ ზუსტდება ობიექტის, კაბელის სიგრძისა და არჩეული მოწყობილობების მიხედვით. საიტიდან ყიდვა არ ხდება.",
    from: "დან",
    quote: "ფასი მოთხოვნით",
    request: "შეთავაზების მოთხოვნა",
    included: "შედის",
    excluded: "არ შედის",
    items: "კომპლექტაცია",
    labels: {
      installation: "მონტაჟი",
      cabling: "კაბელი",
      transport: "ტრანსპორტი",
      tax: "გადასახადი",
    },
  },
  en: {
    title: "Ready-made system packages",
    description: "CCTV, intercom, access control and barrier packages.",
    heading: "System package catalog",
    intro:
      "Prices are indicative and are confirmed according to the site, cable length and selected equipment. Online purchasing is not available.",
    from: "From",
    quote: "Price on request",
    request: "Request a quote",
    included: "Included",
    excluded: "Not included",
    items: "Package contents",
    labels: {
      installation: "Installation",
      cabling: "Cable",
      transport: "Transport",
      tax: "Tax",
    },
  },
  ru: {
    title: "Готовые комплекты систем",
    description:
      "Комплекты видеонаблюдения, домофона, контроля доступа и шлагбаума.",
    heading: "Каталог готовых комплектов",
    intro:
      "Цены ориентировочные и уточняются с учётом объекта, длины кабеля и выбранного оборудования. Онлайн-покупка недоступна.",
    from: "От",
    quote: "Цена по запросу",
    request: "Запросить предложение",
    included: "Включено",
    excluded: "Не включено",
    items: "Состав комплекта",
    labels: {
      installation: "Монтаж",
      cabling: "Кабель",
      transport: "Транспорт",
      tax: "Налог",
    },
  },
} as const;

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

export default async function PackagesPage() {
  const locale = await getCurrentLocale();
  const text = copy[locale];
  const [packages, services] = await Promise.all([
    getServicePackages(),
    getBackendContactServices(),
  ]);

  return (
    <main className="mx-auto max-w-container-max px-5 py-12 md:px-8 md:py-16 xl:px-14">
      <header className="mx-auto max-w-4xl text-center">
        <h1 className="text-4xl font-bold text-on-surface md:text-6xl">
          {text.heading}
        </h1>
        <p className="mt-5 text-lg leading-8 text-on-surface-variant">
          {text.intro}
        </p>
      </header>
      <section
        className="mt-12 grid gap-6 lg:grid-cols-2"
        aria-label={text.heading}
      >
        {packages.map((item) => {
          const price =
            item.price.status === "quote" || item.price.amount === null
              ? text.quote
              : `${item.price.status === "from" ? `${text.from} ` : ""}${new Intl.NumberFormat(locale === "ka" ? "ka-GE" : locale).format(item.price.amount)} ${item.price.currency}`;
          return (
            <article
              key={item.id}
              className="flex flex-col rounded-3xl border border-outline-variant/30 bg-surface-container p-6 shadow-sm md:p-8"
            >
              <p className="text-sm font-semibold text-primary">
                {item.service.name}
              </p>
              <h2 className="mt-2 text-2xl font-bold text-on-surface">
                {item.title}
              </h2>
              <p className="mt-3 leading-7 text-on-surface-variant">
                {item.description}
              </p>
              <p className="mt-5 text-2xl font-bold text-on-surface">{price}</p>
              <h3 className="mt-6 font-semibold text-on-surface">
                {text.items}
              </h3>
              <ul className="mt-3 space-y-2 text-sm text-on-surface-variant">
                {item.items.map((part) => (
                  <li key={part.key} className="flex justify-between gap-4">
                    <span>
                      {part.name}
                      {part.brand || part.model
                        ? ` — ${[part.brand, part.model].filter(Boolean).join(" ")}`
                        : ""}
                    </span>
                    <strong className="shrink-0 text-on-surface">
                      {part.quantity} {part.unit}
                    </strong>
                  </li>
                ))}
              </ul>
              <dl className="mt-6 grid grid-cols-2 gap-2 text-sm">
                {(
                  Object.keys(text.labels) as Array<keyof typeof text.labels>
                ).map((key) => (
                  <div
                    key={key}
                    className="rounded-xl bg-surface-container-high p-3"
                  >
                    <dt className="text-on-surface-variant">
                      {text.labels[key]}
                    </dt>
                    <dd
                      className={
                        item.inclusions[key]
                          ? "font-semibold text-success"
                          : "font-semibold text-on-surface-variant"
                      }
                    >
                      {item.inclusions[key] ? text.included : text.excluded}
                    </dd>
                  </div>
                ))}
              </dl>
              <ConsultationTrigger
                className="mt-7 min-h-12 rounded-xl bg-primary-container px-6 py-3 font-semibold text-on-primary-container"
                prefill={{
                  serviceSlug: item.service.slug,
                  servicePackageSlug: item.slug,
                  message: `${text.request}: ${item.title}`,
                }}
              >
                {text.request}
              </ConsultationTrigger>
            </article>
          );
        })}
      </section>
      <PackageRequestWizard
        services={services}
        packages={packages.map((item) => ({
          slug: item.slug,
          title: item.title,
          serviceSlug: item.service.slug,
        }))}
      />
    </main>
  );
}
