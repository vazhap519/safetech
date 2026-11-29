import type { Metadata } from "next";

import { normalizeLocale } from "@/lib/locales";
import { createMetadata } from "@/lib/seo";

const metadataCopy = {
  ka: {
    title: "მზა კომპლექტაციები და სისტემები",
    description: "კამერების, დომოფონის, დაშვების კონტროლისა და შლაგბაუმის კომპლექტაციები.",
  },
  en: {
    title: "Ready-made system packages",
    description: "CCTV, intercom, access control and barrier packages.",
  },
  ru: {
    title: "Готовые комплекты систем",
    description: "Комплекты видеонаблюдения, домофона, контроля доступа и шлагбаума.",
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
