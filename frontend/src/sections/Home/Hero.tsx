import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import LocalizedLink from "@/components/ui/LocalizedLink";
import Icon from "@/components/ui/Icon";
import Image from "@/components/ui/Image";
import Typography from "@/components/ui/Typography";
import { toPhoneHref } from "@/lib/contact-links";
import { getPageImages } from "@/lib/page-images";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

export default async function Hero() {
    const [{ branding, contact, locale, translations, packagesEnabled }, { homeHero }] = await Promise.all([
        getSiteSettings(),
        getPageImages(),
    ]);
    const eyebrow = translateText(translations, "home.hero.eyebrow", locale, null);
    const titlePrefix = translateText(
        translations,
        "home.hero.titlePrefix",
        locale,
        null,
    );
    const titleAccent = translateText(
        translations,
        "home.hero.titleAccent",
        locale,
        null,
    );
    const description = translateText(
        translations,
        "home.hero.description",
        locale,
        null,
    );
    const primaryCta = translateText(
        translations,
        "home.hero.primaryCta",
        locale,
        null,
    );
    const secondaryCta = translateText(
        translations,
        "home.hero.secondaryCta",
        locale,
        null,
    );
    const callCta = translateText(
        translations,
        "home.hero.callCta",
        locale,
        {
            ka: "დარეკვა",
            en: "Call now",
            ru: "Позвонить",
        },
    );
    const imageAlt = translateText(
        translations,
        "home.hero.imageAlt",
        locale,
        null,
    );
    const shortcuts = [
        ["security-camera-installation", { ka: "კამერების ფასები", en: "Camera prices", ru: "Цены на камеры" }],
        ["barrier-gate-installation", { ka: "შლაგბაუმის ფასი", en: "Barrier quote", ru: "Цена шлагбаума" }],
        ["intercom-access-control-installation", { ka: "დომოფონის ფასები", en: "Intercom prices", ru: "Цены на домофоны" }],
    ] as const;
    const phoneHref = contact.phone ? toPhoneHref(contact.phone) : "";

    if (
        !eyebrow &&
        !titlePrefix &&
        !titleAccent &&
        !description &&
        !primaryCta &&
        !secondaryCta
    ) {
        return null;
    }

    const intro = {
        ka: "მოგვწერეთ, რა გჭირდებათ და რომელ ქალაქში. შეგირჩევთ ტექნიკას და შევაფასებთ მონტაჟს.",
        en: "Need cameras, an intercom, a barrier or reliable Wi-Fi? Tell us about your property and we’ll recommend equipment and estimate installation.",
        ru: "Нужны камеры, домофон, шлагбаум или стабильный Wi-Fi? Опишите объект, и мы подберём оборудование и оценим монтаж.",
    }[locale];
    return (
        <section className="relative isolate overflow-hidden bg-[#080f1d]">
            {homeHero && (
                <div className="absolute inset-x-0 top-0 -z-10 h-[275px] md:h-full lg:left-[29%]">
                    <Image src={homeHero} alt={imageAlt || branding.siteName} fill priority
                        sizes="(min-width: 1024px) 71vw, 100vw" quality={75}
                        className="object-cover object-[68%_center]" />
                    <div className="absolute inset-0 bg-[linear-gradient(180deg,#080f1d80,transparent_42%,#080f1d_99%)] md:bg-[linear-gradient(90deg,#080f1d_2%,#080f1ddd_32%,#080f1d11_95%),linear-gradient(0deg,#080f1d,transparent_35%,#080f1d66)] lg:bg-[linear-gradient(90deg,#080f1d,#080f1dc9_23%,transparent_65%),linear-gradient(0deg,#080f1d,transparent_38%,#080f1d55)]" />
                </div>
            )}
            <div className={`mx-auto max-w-container-max px-5 pb-7 sm:px-8 md:pt-28 lg:px-14 lg:pt-28 ${homeHero ? "pt-48" : "pt-28"}`}>
                <div className="max-w-[38rem] md:w-[62%] lg:w-[52%]">
                    {eyebrow && <p className="mb-4 flex items-center gap-3 text-xs font-semibold text-cyan-200 sm:text-sm">
                        <span className="h-0.5 w-8 shrink-0 bg-cyan-300" />{eyebrow}
                    </p>}
                    <Typography as="h1" variant="hero" className="text-balance text-white max-sm:!text-[clamp(24px,7.3vw,32px)] md:max-lg:!text-[38px] lg:max-xl:!text-[42px]">
                        {titlePrefix} <span className="text-cyan-300">{titleAccent}</span>
                    </Typography>
                    <p className="mt-4 max-w-lg text-pretty text-[15px] leading-6 text-slate-200 md:mt-6 md:text-lg">{intro || description}</p>
                    <div className="mt-6 flex flex-wrap gap-3">
                        {primaryCta && <ConsultationTrigger className="inline-flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-cyan-300 px-5 py-3 text-center font-bold text-slate-950 transition hover:bg-cyan-200 sm:w-auto">
                            {primaryCta}<Icon aria-hidden="true" name="arrow_forward" />
                        </ConsultationTrigger>}
                        {phoneHref && <a href={phoneHref} className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-white/30 bg-slate-950/55 px-4 font-semibold text-white hover:border-cyan-300 sm:w-auto">
                            <Icon aria-hidden="true" name="call" /> <span className="sr-only">{callCta}</span>{contact.phone}
                        </a>}
                    </div>
                    {packagesEnabled && <LocalizedLink prefetch={false} href="/packages" className="mt-2 inline-flex min-h-11 items-center gap-2 font-semibold text-cyan-200 underline underline-offset-4 hover:text-white">
                        {{ka: "პროდუქტები და ფასები", en: "Products and prices", ru: "Товары и цены"}[locale]} <span aria-hidden="true">↗</span>
                    </LocalizedLink>}
                </div>
                <div className="mt-7 grid overflow-hidden rounded-2xl border border-white/15 bg-[#111e32]/95 md:mt-7 md:grid-cols-2 xl:grid-cols-4">
                    {shortcuts.map(([slug, names]) => (
                        <LocalizedLink key={slug} prefetch={false} href={`/services/${slug}#service-quote`}
                            className="group flex min-h-14 items-center justify-between gap-2 border-b border-white/10 px-5 py-3 font-semibold text-white transition hover:bg-cyan-300/10 md:min-h-20 md:border-r xl:border-b-0">
                            {names[locale]} <span aria-hidden="true" className="text-xl text-cyan-300 transition-transform group-hover:translate-x-1">↗</span>
                        </LocalizedLink>
                    ))}
                    <LocalizedLink href="/services" className="flex min-h-14 items-center justify-between gap-2 bg-cyan-300/10 px-5 py-3 font-semibold text-cyan-200 hover:bg-cyan-300/20">
                        {secondaryCta || {ka:"ყველა სერვისი", en:"All services", ru:"Все услуги"}[locale]} <Icon aria-hidden="true" name="arrow_forward" />
                    </LocalizedLink>
                </div>
            </div>
        </section>
    );
}
