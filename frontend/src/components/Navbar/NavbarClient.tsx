"use client";

import { useEffect, useRef, useState } from "react";
import { usePathname } from "next/navigation";
import { ChevronDown } from "lucide-react";

import LocaleSwitcher from "@/components/LocaleSwitcher";
import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import Image from "@/components/ui/Image";
import LocalizedLink from "@/components/ui/LocalizedLink";
import { localizePath } from "@/lib/locales";
import { buildHeaderNavigation, primaryNavigation } from "@/lib/navigation";

type NavbarClientProps = {
  logo: string | null;
  siteName: string;
};

export default function NavbarClient({ logo, siteName }: NavbarClientProps) {
  const { locale, t } = useLocalization();
  const pathname = usePathname() || "/";
  const mobileMenuRef = useRef<HTMLDetailsElement>(null);
  const dropdownRef = useRef<HTMLLIElement>(null);
  const [openDropdown, setOpenDropdown] = useState<{
    href: string;
    pathname: string;
  } | null>(null);
  const navigation = buildHeaderNavigation();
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
      children: item.children
        ?.map((child) => ({
          ...child,
          label: t(child.key, child.fallback),
        }))
        .filter((child) => child.label),
    }))
    .filter((item) => item.label);
  const headerLogo = logo?.trim() || null;
  const hasBrand = Boolean(headerLogo || siteName);

  useEffect(() => {
    if (mobileMenuRef.current) mobileMenuRef.current.open = false;
  }, [pathname]);

  useEffect(() => {
    function handleDocumentClick(event: MouseEvent) {
      if (
        dropdownRef.current &&
        !dropdownRef.current.contains(event.target as Node)
      ) {
        setOpenDropdown(null);
      }
    }

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        setOpenDropdown(null);
        if (mobileMenuRef.current) mobileMenuRef.current.open = false;
      }
    }

    document.addEventListener("mousedown", handleDocumentClick);
    document.addEventListener("keydown", handleKeyDown);
    return () => {
      document.removeEventListener("mousedown", handleDocumentClick);
      document.removeEventListener("keydown", handleKeyDown);
    };
  }, []);

  function isCurrentPage(href: string) {
    const localizedHref = localizePath(href, locale);

    return href === "/"
      ? pathname === localizedHref
      : pathname === localizedHref || pathname.startsWith(`${localizedHref}/`);
  }

  function closeMobileMenu() {
    if (mobileMenuRef.current) mobileMenuRef.current.open = false;
  }

  return (
    <nav
      aria-label={navigationLabel || undefined}
      className="fixed top-0 z-[95] w-full border-b border-outline-variant/20 bg-surface/95 shadow-lg shadow-black/20 backdrop-blur-xl"
    >
      <div className="mx-auto flex h-[76px] max-w-container-max items-center justify-between gap-4 px-5 md:px-8 xl:px-10 2xl:px-14">
        {hasBrand ? (
          <LocalizedLink
            aria-label={[siteName, homeLabel].filter(Boolean).join(" - ")}
            className="group flex min-h-11 shrink-0 cursor-pointer items-center gap-3 text-primary"
            href="/"
            onClick={closeMobileMenu}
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
              <span className="whitespace-nowrap font-headline-md text-[22px] font-bold leading-none">
                {siteName}
              </span>
            ) : null}
          </LocalizedLink>
        ) : (
          <span aria-hidden="true" />
        )}

        <ul className="ml-auto hidden items-center gap-5 xl:flex min-[1440px]:gap-7">
          {navigationItems.map((item) => {
            const hasChildren = Boolean(item.children?.length);
            const isOpen =
              openDropdown?.href === item.href &&
              openDropdown.pathname === pathname;
            const isGroupActive =
              isCurrentPage(item.href) ||
              Boolean(item.children?.some((child) => isCurrentPage(child.href)));

            if (hasChildren) {
              return (
                <li
                  className="relative"
                  key={item.href}
                  onMouseEnter={() =>
                    setOpenDropdown({ href: item.href, pathname })
                  }
                  onMouseLeave={() => setOpenDropdown(null)}
                  ref={dropdownRef}
                >
                  <button
                    aria-expanded={isOpen}
                    aria-haspopup="menu"
                    className={`inline-flex min-h-11 items-center gap-1.5 whitespace-nowrap font-label-md text-[13px] font-semibold transition-colors hover:text-primary min-[1440px]:text-sm ${
                      isGroupActive ? "text-primary" : "text-on-surface-variant"
                    }`}
                    onClick={() =>
                      setOpenDropdown((current) =>
                        current?.href === item.href &&
                        current.pathname === pathname
                          ? null
                          : { href: item.href, pathname },
                      )
                    }
                    type="button"
                  >
                    <span>{item.label}</span>
                    <ChevronDown
                      aria-hidden="true"
                      className={`h-4 w-4 shrink-0 transition-transform duration-200 ${
                        isOpen ? "rotate-180" : ""
                      }`}
                    />
                  </button>

                  {isOpen ? (
                    <div
                      className="absolute right-0 top-full pt-2"
                      role="menu"
                    >
                      <ul className="min-w-[230px] rounded-xl border border-white/10 bg-[#0b111c]/95 p-2 shadow-2xl shadow-black/50 backdrop-blur-xl">
                        {item.children?.map((child) => (
                          <li key={child.href} role="none">
                            <LocalizedLink
                              aria-current={
                                isCurrentPage(child.href) ? "page" : undefined
                              }
                              className="flex min-h-10 items-center whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium text-slate-200 transition-colors hover:bg-white/5 hover:text-primary aria-[current=page]:bg-primary/10 aria-[current=page]:text-primary"
                              href={child.href}
                              onClick={() => setOpenDropdown(null)}
                              prefetch={false}
                              role="menuitem"
                            >
                              {child.label}
                            </LocalizedLink>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ) : null}
                </li>
              );
            }

            return (
              <li key={item.href}>
                <LocalizedLink
                  aria-current={isCurrentPage(item.href) ? "page" : undefined}
                  className="inline-flex min-h-11 items-center whitespace-nowrap font-label-md text-[13px] font-semibold text-on-surface-variant transition-colors hover:text-primary aria-[current=page]:text-primary min-[1440px]:text-sm"
                  href={item.href}
                  prefetch={false}
                >
                  {item.label}
                </LocalizedLink>
              </li>
            );
          })}
        </ul>

        <div className="hidden shrink-0 items-center gap-3 xl:flex">
          <LocaleSwitcher variant="header" />
          {consultationLabel ? (
            <ConsultationTrigger className="min-h-11 whitespace-nowrap rounded-lg bg-primary-container px-5 py-3 text-sm font-semibold text-on-primary-container shadow-lg shadow-blue-500/20 transition-all hover:brightness-110">
              {consultationLabel}
            </ConsultationTrigger>
          ) : null}
        </div>

        <details
          className="group relative ml-auto xl:hidden"
          ref={mobileMenuRef}
        >
          <summary
            aria-label={mobileMenuLabel || undefined}
            className="flex h-11 w-11 cursor-pointer list-none items-center justify-center rounded-lg border border-outline-variant/30 bg-surface-container/50 text-on-surface backdrop-blur-xl marker:hidden hover:bg-surface-container-high"
          >
            <svg
              aria-hidden="true"
              className="h-6 w-6 group-open:hidden"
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
              className="hidden h-6 w-6 group-open:block"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.5"
              viewBox="0 0 24 24"
            >
              <path d="M6 18 18 6M6 6l12 12" strokeLinecap="round" />
            </svg>
          </summary>
          <div className="absolute right-0 top-14 hidden max-h-[calc(100dvh-6.5rem)] w-[min(21rem,calc(100vw-2.5rem))] overflow-y-auto rounded-xl border border-white/10 bg-[#0b111c] p-5 text-white shadow-2xl shadow-black/50 group-open:block">
            <ul className="flex flex-col gap-2">
              {navigationItems.map((item) => (
                <li key={item.href}>
                  {item.children?.length ? (
                    <div className="space-y-1 py-1">
                      <span className="block px-1 text-xs font-semibold uppercase tracking-wider text-slate-400">
                        {item.label}
                      </span>
                      <ul className="flex flex-col gap-1 border-l border-white/10 pl-3">
                        {item.children.map((child) => (
                          <li key={child.href}>
                            <LocalizedLink
                              aria-current={
                                isCurrentPage(child.href) ? "page" : undefined
                              }
                              className="flex min-h-10 items-center whitespace-nowrap text-slate-200 transition-colors hover:text-primary aria-[current=page]:text-primary"
                              href={child.href}
                              onClick={closeMobileMenu}
                              prefetch={false}
                            >
                              {child.label}
                            </LocalizedLink>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ) : (
                    <LocalizedLink
                      aria-current={
                        isCurrentPage(item.href) ? "page" : undefined
                      }
                      className="flex min-h-11 items-center whitespace-nowrap text-slate-200 transition-colors hover:text-primary aria-[current=page]:text-primary"
                      href={item.href}
                      onClick={closeMobileMenu}
                      prefetch={false}
                    >
                      {item.label}
                    </LocalizedLink>
                  )}
                </li>
              ))}
              <li className="pt-3">
                <LocaleSwitcher variant="header" />
              </li>
              {consultationLabel ? (
                <li className="pt-2">
                  <ConsultationTrigger className="min-h-11 w-full whitespace-nowrap rounded-lg bg-primary-container px-6 py-3 text-center font-semibold text-on-primary-container">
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
