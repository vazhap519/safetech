import type { Metadata } from "next";

import { packagesMetadata } from "@/app/packages/page";
import { normalizeLocale } from "@/lib/locales";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const locale = normalizeLocale((await params).locale);

  return packagesMetadata(locale);
}

export { default } from "@/app/packages/page";
