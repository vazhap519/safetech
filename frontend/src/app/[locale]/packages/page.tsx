import type { Metadata } from "next";

import { normalizeLocale } from "@/lib/locales";
import { createMetadata } from "@/lib/seo";

const metadataCopy = {
  ka: {
    title: "მზა კომპლექტაციები და სისტემები",
    description:
      "კამერების, ქსელის, კაბელირების, დომოფონის, შლაგბაუმისა და IT მხარდაჭერის დამწყები, საშუალო და უმაღლესი კომპლექტაციები.",
  },
  en: {
    title: "Ready-made system packages",
    description:
      "Starter, Standard and Premium packages for CCTV, networking, cabling, intercom, barriers and IT support.",
  },
  ru: {
    title: "Готовые комплекты систем",
    description:
      "Стартовые, стандартные и премиум комплекты видеонаблюдения, сетей, СКС, домофонов, шлагбаумов и IT-поддержки.",
  },
} as const;

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const locale = normalizeLocale((await params).locale);

  return createMetadata({
    ...metadataCopy[locale],
    path: "/packages",
    locale,
  });
}

export { default } from "@/app/packages/page";
