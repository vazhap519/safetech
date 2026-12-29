"use client";

import { useEffect, useRef } from "react";
import { usePathname } from "next/navigation";

import LocaleSwitcher from "@/components/LocaleSwitcher";
import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import Brand from "./Brand";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { localizePath } from "@/lib/locales";
import { buildPrimaryNavigation, primaryNavigation } from "@/lib/navigation";

type NavbarClientProps = {
  siteName: string;
  packagesEnabled: boolean;
};

export default function NavbarClient({ siteName, packagesEnabled }: NavbarClientProps) {
  const { locale, t } = useLocalization();
  const pathname = usePathname() || "/";
  const navRef = useRef<HTMLElement>(null);
  const navigation = buildPrimaryNavigation().filter(item => packagesEnabled || item.href !== "/packages");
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
  const modeLabel = {
    ka: "დღის და ღამის რეჟიმის გადართვა",
    en: "Switch between day and night mode",
    ru: "Переключить дневной и ночной режим",
  }[locale];

  function toggleTheme() {
    const root = document.documentElement;
    const night = root.classList.toggle("dark");
    try {
      localStorage.setItem("safetech-theme", night ? "dark" : "light");
    } catch {
      // Storage may be unavailable in private browsing.
    }
  }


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
      <div className="mx-auto flex h-[76px] max-w-container-max items-center justify-between gap-2 px-4 md:px-8 xl:px-10 2xl:px-14">
          <LocalizedLink
            aria-label={[siteName, homeLabel].filter(Boolean).join(" - ")}
            className="group flex min-h-11 min-w-0 cursor-pointer items-center gap-3 text-primary"
            href="/"
            onClick={closeMenus}
            prefetch={false}
            title={homeLabel}
          >
            <Brand />
          </LocalizedLink>

        <ul key={`desktop-${pathname}`} className="ml-auto hidden items-center gap-2 min-[1280px]:flex">
          {renderNavigation()}
        </ul>

        <button type="button" aria-label={modeLabel} title={modeLabel}
          onClick={toggleTheme}
          className="ml-auto grid size-11 shrink-0 place-items-center rounded-full border border-outline-variant/40 bg-surface-container text-primary hover:bg-surface-container-high min-[1280px]:ml-0">
          <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" fill="none">
            <path className="dark:hidden" d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z" />
            <g className="hidden dark:block">
              <circle cx="12" cy="12" r="4" />
              <path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>
            </g>
          </svg>
        </button>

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
          className="group/mobile relative shrink-0 min-[1280px]:hidden"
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
          <div className="absolute right-0 top-14 max-h-[calc(100dvh-6.5rem)] w-[min(20rem,calc(100vw-2.5rem))] overflow-y-auto rounded-lg border border-white/10 bg-surface p-4 text-on-surface shadow-2xl shadow-black/50">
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
