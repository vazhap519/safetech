"use client";

import { useEffect, useRef } from "react";
import { usePathname } from "next/navigation";

import LocaleSwitcher from "@/components/LocaleSwitcher";
import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import Image from "@/components/ui/Image";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { localizePath } from "@/lib/locales";
import { buildPrimaryNavigation, primaryNavigation } from "@/lib/navigation";

type NavbarClientProps = {
  logo: string | null;
  siteName: string;
};

export default function NavbarClient({ logo, siteName }: NavbarClientProps) {
  const { locale, t } = useLocalization();
  const pathname = usePathname() || "/";
  const navRef = useRef<HTMLElement>(null);
  const navigation = buildPrimaryNavigation();
  const homeLabel = t("nav.home", primaryNavigation[0].fallback);
  const consultationLabel = t("nav.consultation", {
    ka: "კონსულტაცია",
    en: "Consultation",
    ru: "Консультация",
  });
  const navigationLabel = t("nav.region", {
    ka: "მთავარი ნავიგაცია",
    en: "Main navigation",
    ru: "Основная навигация",
  });
  const mobileMenuLabel = t("nav.mobile.open", {
    ka: "მენიუს გახსნა",
    en: "Open menu",
    ru: "Открыть меню",
  });
  const navigationItems = navigation
    .map((item) => ({
      ...item,
      label: t(item.key, item.fallback),
    }))
    .filter((item) => item.label);
  const headerLogo = logo?.trim() || null;
  const hasBrand = Boolean(headerLogo || siteName);

  const groups = [
    { label: t("nav.services", { ka: "სერვისები", en: "Services", ru: "Услуги" }), paths: ["/services", "/solutions", "/packages", "/calculators"] },
    { label: t("nav.company", { ka: "კომპანია", en: "Company", ru: "Компания" }), paths: ["/about", "/projects"] },
  ];

  useEffect(() => {
    function dismiss(event: PointerEvent) {
      if (event.target instanceof Node && !navRef.current?.contains(event.target)) closeMenus();
    }
    document.addEventListener("pointerdown", dismiss);
    return () => document.removeEventListener("pointerdown", dismiss);
  }, []);

  function isCurrentPage(href: string) {
    const localizedHref = localizePath(href, locale);

    return href === "/"
      ? pathname === localizedHref
      : pathname === localizedHref || pathname.startsWith(`${localizedHref}/`);
  }

  function closeMenus() {
    navRef.current?.querySelectorAll<HTMLDetailsElement>("details[open]").forEach((menu) => { menu.open = false; });
  }

  function renderNavigation() {
    const link = (item: (typeof navigationItems)[number]) => (
      <LocalizedLink
        aria-current={isCurrentPage(item.href) ? "page" : undefined}
        className="flex min-h-11 items-center rounded-md px-2 py-2 text-sm font-semibold text-on-surface-variant hover:text-primary aria-[current=page]:text-primary"
        href={item.href}
        onClick={closeMenus}
        prefetch={false}
      >
        {item.label}
      </LocalizedLink>
    );

    return (
      <>
        {navigationItems.filter(({ href }) => href === "/").map((item) => <li key={item.href}>{link(item)}</li>)}
        {groups.map(({ label, paths }) => (
          <li key={paths[0]}>
            <details className="relative" onToggle={(event) => {
              const menu = event.currentTarget;
              if (menu.open) menu.closest("ul")?.querySelectorAll<HTMLDetailsElement>(":scope > li > details[open]").forEach((other) => {
                if (other !== menu) other.open = false;
              });
            }}>
              <summary className={`flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md px-2 text-sm font-semibold marker:hidden hover:text-primary ${paths.some(isCurrentPage) ? "text-primary" : "text-on-surface-variant"}`}>
                {label}
                <svg aria-hidden="true" className="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                  <path d="m6 9 6 6 6-6" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
              </summary>
              <ul className="ml-2 border-l border-outline-variant/40 pl-2 min-[1280px]:absolute min-[1280px]:left-0 min-[1280px]:top-full min-[1280px]:ml-0 min-[1280px]:w-56 min-[1280px]:rounded-lg min-[1280px]:border min-[1280px]:bg-surface min-[1280px]:p-2 min-[1280px]:shadow-xl">
                {paths.map((path) => {
                  const item = navigationItems.find(({ href }) => href === path);
                  return item ? <li key={path}>{link(item)}</li> : null;
                })}
              </ul>
            </details>
          </li>
        ))}
        {navigationItems.filter(({ href }) => href === "/contact").map((item) => <li key={item.href}>{link(item)}</li>)}
      </>
    );
  }

  return (
    <nav
      ref={navRef}
      onKeyDown={(event) => {
        if (event.key !== "Escape" || !(event.target instanceof HTMLElement)) return;
        const menu = event.target.closest<HTMLDetailsElement>("details[open]");
        if (menu) {
          menu.open = false;
          menu.querySelector("summary")?.focus();
        }
      }}
      aria-label={navigationLabel || undefined}
      className="fixed top-0 z-[95] w-full border-b border-outline-variant/20 bg-surface/95 shadow-lg shadow-black/20 backdrop-blur-xl"
    >
      <div className="mx-auto flex h-[76px] max-w-container-max items-center justify-between gap-4 px-5 md:px-8 xl:px-10 2xl:px-14">
        {hasBrand ? (
          <LocalizedLink
            aria-label={[siteName, homeLabel].filter(Boolean).join(" - ")}
            className="group flex min-h-11 min-w-0 cursor-pointer items-center gap-3 text-primary"
            href="/"
            onClick={closeMenus}
            prefetch={false}
            title={homeLabel}
          >
            {headerLogo ? (
              <Image
                alt={siteName || homeLabel}
                className="h-8 w-32 shrink-0 object-contain transition-transform duration-200 group-hover:scale-105 sm:h-10 sm:w-40"
                height={40}
                sizes="(min-width: 640px) 160px, 128px"
                src={headerLogo}
                variant="plain"
                width={160}
              />
            ) : null}
            {!headerLogo && siteName ? (
              <span className="truncate font-headline-md text-[22px] font-bold leading-none">
                {siteName}
              </span>
            ) : null}
          </LocalizedLink>
        ) : (
          <span aria-hidden="true" />
        )}

        <ul key={`desktop-${pathname}`} className="ml-auto hidden items-center gap-2 min-[1280px]:flex">
          {renderNavigation()}
        </ul>

        <div className="hidden shrink-0 items-center gap-2 min-[1280px]:flex">
          <LocaleSwitcher variant="header" />
          {consultationLabel ? (
            <ConsultationTrigger className="min-h-11 rounded-lg bg-primary-container px-5 py-3 text-sm font-semibold text-on-primary-container shadow-lg shadow-blue-500/20 transition-all hover:brightness-110">
              {consultationLabel}
            </ConsultationTrigger>
          ) : null}
        </div>

        <details
          key={`mobile-${pathname}`}
          className="group/mobile relative ml-auto shrink-0 min-[1280px]:hidden"
        >
          <summary
            aria-label={mobileMenuLabel || undefined}
            className="flex h-11 w-11 cursor-pointer list-none items-center justify-center rounded-lg border border-outline-variant/30 bg-surface-container/50 text-on-surface backdrop-blur-xl marker:hidden hover:bg-surface-container-high"
          >
            <svg
              aria-hidden="true"
              className="h-6 w-6 group-open/mobile:hidden"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.5"
              viewBox="0 0 24 24"
            >
              <path
                d="M3.75 6.75h16.5m-16.5 5.25h16.5m-16.5 5.25h16.5"
                strokeLinecap="round"
              />
            </svg>
            <svg
              aria-hidden="true"
              className="hidden h-6 w-6 group-open/mobile:block"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.5"
              viewBox="0 0 24 24"
            >
              <path d="M6 18 18 6M6 6l12 12" strokeLinecap="round" />
            </svg>
          </summary>
          <div className="absolute right-0 top-14 max-h-[calc(100dvh-6.5rem)] w-[min(20rem,calc(100vw-2.5rem))] overflow-y-auto rounded-lg border border-white/10 bg-[#0b111c] p-4 text-white shadow-2xl shadow-black/50">
            <ul className="flex flex-col gap-1">
              {renderNavigation()}
              <li className="pt-2">
                <LocaleSwitcher variant="header" />
              </li>
              {consultationLabel ? (
                <li>
                  <ConsultationTrigger className="min-h-11 w-full rounded-lg bg-primary-container px-6 py-3 text-center font-semibold text-on-primary-container">
                    {consultationLabel}
                  </ConsultationTrigger>
                </li>
              ) : null}
            </ul>
          </div>
        </details>
      </div>
    </nav>
  );
}
