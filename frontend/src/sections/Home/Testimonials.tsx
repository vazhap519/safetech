import { Star } from "lucide-react";

import Image from "@/components/ui/Image";
import Typography from "@/components/ui/Typography";
import { getBackendContent, resolveBackendAsset } from "@/lib/backend";
import type { Locale } from "@/lib/locales";
import { getSiteSettings } from "@/lib/site-settings";
import { translateText } from "@/lib/translations";

type DisplayTestimonial = {
    id: string | number;
    quote: string;
    author: string;
    role?: string | null;
    company?: string | null;
    image?: string | null;
};

const FALLBACK_TESTIMONIALS: Record<Locale, DisplayTestimonial[]> = {
    ka: [
        {
            id: "fallback-1",
            quote: "საწყობში 12 კამერიანი IP სისტემა და სტრუქტურირებული ქსელი ზუსტად დათქმულ ვადაში გამართეს. ჩანაწერების ხარისხი ღამითაც იდეალურია.",
            author: "გიორგი მ.",
            role: "ოპერაციების მენეჯერი",
            company: "ლოგისტიკური საწყობი",
        },
        {
            id: "fallback-2",
            quote: "ოფისის Wi-Fi, MikroTik-ის მარშრუტიზაცია და ყოველთვიური IT მხარდაჭერა უხარვეზოდ მუშაობს. ნებისმიერ ტექნიკურ მოთხოვნაზე სწრაფად რეაგირებენ.",
            author: "ნინო კ.",
            role: "დირექტორი",
            company: "ბიზნეს ოფისი",
        },
        {
            id: "fallback-3",
            quote: "სასტუმროში დაშვების კონტროლი, დომოფონი და სართულებზე სტაბილური ინტერნეტი სუფთად და აკურატულად დამონტაჟდა.",
            author: "დავით ბ.",
            role: "მმართველი",
            company: "სასტუმრო და აპარტამენტები",
        },
    ],
    en: [
        {
            id: "fallback-1",
            quote: "They installed a 12-camera IP CCTV system and structured cabling in our warehouse right on schedule. Night vision clarity is outstanding.",
            author: "Giorgi M.",
            role: "Operations Manager",
            company: "Logistics Warehouse",
        },
        {
            id: "fallback-2",
            quote: "Our office Wi-Fi, MikroTik routing, and managed IT support run smoothly with fast response times whenever our team needs assistance.",
            author: "Nino K.",
            role: "Director",
            company: "Corporate Office",
        },
        {
            id: "fallback-3",
            quote: "Access control, intercoms, and full-floor Wi-Fi coverage were deployed cleanly across our property with thorough testing before handover.",
            author: "Davit B.",
            role: "Property Manager",
            company: "Hotel & Apartments",
        },
    ],
    ru: [
        {
            id: "fallback-1",
            quote: "Установили систему из 12 IP-камер и структурированную кабельную сеть на складе точно в срок. Качество записи ночью отличное.",
            author: "Гиорги М.",
            role: "Операционный менеджер",
            company: "Логистический склад",
        },
        {
            id: "fallback-2",
            quote: "Офисный Wi-Fi, маршрутизация MikroTik и IT-поддержка работают стабильно. На любые технические запросы реагируют оперативно.",
            author: "Нино К.",
            role: "Директор",
            company: "Бизнес-офис",
        },
        {
            id: "fallback-3",
            quote: "Контроль доступа, домофония и стабильный Wi-Fi по этажам смонтированы аккуратно и сданы с полной проверкой.",
            author: "Давит Б.",
            role: "Управляющий",
            company: "Гостиница и апартаменты",
        },
    ],
};

export default async function Testimonials() {
    const [content, { integrations, locale, translations }] = await Promise.all([
        getBackendContent(),
        getSiteSettings(),
    ]);
    const cmsTestimonials = (content.testimonials ?? [])
        .filter((testimonial) => testimonial.quote && testimonial.author)
        .slice(0, 3);
    const testimonials: DisplayTestimonial[] = cmsTestimonials.length
        ? cmsTestimonials
        : FALLBACK_TESTIMONIALS[locale] ?? FALLBACK_TESTIMONIALS.ka;

    const eyebrow = translateText(
        translations,
        "home.testimonials.eyebrow",
        locale,
        {
            ka: "კლიენტების შეფასებები",
            en: "Client feedback",
            ru: "Отзывы клиентов",
        },
    );
    const title = translateText(
        translations,
        "home.testimonials.title",
        locale,
        {
            ka: "რას ამბობენ ჩვენი დამკვეთები",
            en: "What our clients say",
            ru: "Отзывы наших заказчиков",
        },
    );
    const description = translateText(
        translations,
        "home.testimonials.description",
        locale,
        {
            ka: "შეფასებები ბიზნესისა და კერძო ობიექტების წარმომადგენლებისგან შესრულებული პროექტების შემდეგ.",
            en: "Verified feedback from business and property owners after completed deployments.",
            ru: "Отзывы владельцев бизнеса и объектов после завершения проектов.",
        },
    );
    const googleReviewsLabel = translateText(
        translations,
        "home.testimonials.googleReviews",
        locale,
        {
            ka: "Google-ზე შეფასებების ნახვა",
            en: "See reviews on Google",
            ru: "Смотреть отзывы в Google",
        },
    );
    const fiveStarsLabel =
        locale === "en"
            ? "5 out of 5 stars"
            : locale === "ru"
              ? "5 из 5 звезд"
              : "5-დან 5 ვარსკვლავი";

    return (
        <section
            aria-labelledby="home-testimonials-title"
            className="border-y border-outline-variant/10 bg-surface-container-low/40"
        >
            <div className="mx-auto max-w-container-max px-5 py-14 sm:px-6 md:px-8 md:py-16 lg:px-14 lg:py-20">
                <header className="mx-auto max-w-3xl text-center">
                    <p className="font-mono-sm text-mono-sm font-semibold uppercase tracking-wider text-primary">
                        {eyebrow}
                    </p>
                    <Typography
                        as="h2"
                        className="mt-3"
                        id="home-testimonials-title"
                        variant="section-title"
                    >
                        {title}
                    </Typography>
                    <p className="mx-auto mt-4 max-w-2xl text-base leading-[1.7] text-on-surface-variant md:text-[17px]">
                        {description}
                    </p>
                </header>

                <div className="mt-10 grid gap-5 md:mt-12 md:grid-cols-2 xl:grid-cols-3">
                    {testimonials.map((testimonial) => {
                        const identity = [testimonial.company, testimonial.role]
                            .filter(Boolean)
                            .join(" · ");

                        return (
                            <figure
                                className="flex h-full flex-col justify-between rounded-2xl border border-outline-variant/20 bg-surface-container p-6 shadow-lg shadow-black/5"
                                key={testimonial.id}
                            >
                                <div>
                                    <div
                                        aria-label={fiveStarsLabel}
                                        className="mb-4 flex items-center gap-1"
                                        role="img"
                                    >
                                        {[0, 1, 2, 3, 4].map((starIndex) => (
                                            <Star
                                                aria-hidden="true"
                                                className="h-4 w-4 fill-amber-400 text-amber-400"
                                                key={starIndex}
                                            />
                                        ))}
                                    </div>
                                    <blockquote className="break-words text-base leading-relaxed text-on-surface sm:text-[17px]">
                                        “{testimonial.quote}”
                                    </blockquote>
                                </div>
                                <figcaption className="mt-6 flex items-center gap-3 border-t border-outline-variant/15 pt-5">
                                    {testimonial.image ? (
                                        <Image
                                            alt={testimonial.author}
                                            className="size-11 shrink-0"
                                            height={44}
                                            src={resolveBackendAsset(testimonial.image, "")}
                                            variant="avatar"
                                            width={44}
                                        />
                                    ) : (
                                        <span
                                            aria-hidden="true"
                                            className="grid size-11 shrink-0 place-items-center rounded-full bg-primary/15 font-semibold text-primary"
                                        >
                                            {testimonial.author.slice(0, 1).toUpperCase()}
                                        </span>
                                    )}
                                    <span className="min-w-0">
                                        <cite className="block not-italic font-semibold text-on-surface">
                                            {testimonial.author}
                                        </cite>
                                        {identity ? (
                                            <span className="mt-0.5 block break-words text-sm text-on-surface-variant">
                                                {identity}
                                            </span>
                                        ) : null}
                                    </span>
                                </figcaption>
                            </figure>
                        );
                    })}
                </div>

                {integrations.googleReviewUrl ? (
                    <div className="mt-8 text-center">
                        <a
                            className="inline-flex min-h-11 items-center justify-center rounded-xl border border-outline-variant/40 px-5 py-2.5 font-medium text-on-surface transition hover:border-primary/60 hover:bg-primary/10"
                            href={integrations.googleReviewUrl}
                            rel="noopener noreferrer"
                            target="_blank"
                        >
                            {googleReviewsLabel}
                        </a>
                    </div>
                ) : null}
            </div>
        </section>
    );
}
