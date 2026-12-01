"use client";

import PrivacyConsent from "@/components/forms/PrivacyConsent";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import Typography from "@/components/ui/Typography";
import { useLeadForm } from "@/hooks/useLeadForm";

type ServiceOption = {
    slug: string;
    label: string;
};

const PROPERTY_TYPE_OPTIONS = {
    ka: [
        { value: "house", label: "კერძო სახლი / ბინა" },
        { value: "office", label: "ოფისი / ბიზნეს ცენტრი" },
        { value: "shop", label: "მაღაზია / კომერციული ობიექტი" },
        { value: "warehouse", label: "საწყობი / წარმოება" },
        { value: "hotel", label: "სასტუმრო / აპარტამენტი" },
        { value: "other", label: "სხვა ობიექტი" },
    ],
    en: [
        { value: "house", label: "Private house / Apartment" },
        { value: "office", label: "Office / Business center" },
        { value: "shop", label: "Shop / Commercial space" },
        { value: "warehouse", label: "Warehouse / Industrial site" },
        { value: "hotel", label: "Hotel / Serviced apartments" },
        { value: "other", label: "Other property" },
    ],
    ru: [
        { value: "house", label: "Частный дом / Квартира" },
        { value: "office", label: "Офис / Бизнес-центр" },
        { value: "shop", label: "Магазин / Коммерческий объект" },
        { value: "warehouse", label: "Склад / Производство" },
        { value: "hotel", label: "Гостиница / Апартаменты" },
        { value: "other", label: "Другой объект" },
    ],
} as const;

export default function Left({
    serviceOptions = [],
}: {
    serviceOptions?: ServiceOption[];
}) {
    const { locale, t } = useLocalization();
    const { status, message, submit } = useLeadForm("contact-page");
    const propertyOptions =
        PROPERTY_TYPE_OPTIONS[locale] ?? PROPERTY_TYPE_OPTIONS.ka;

    const title = t("contact.form.title", {
        ka: "მიიღეთ ტექნიკური კონსულტაცია",
        en: "Get a technical consultation",
        ru: "Получите техническую консультацию",
    });
    const description = t("contact.intro.paragraph.0", {
        ka: "შეავსეთ ყველა სავალდებულო ველი — მოკლედ აღწერეთ ობიექტი, პრობლემა ან სასურველი სისტემა და ჩვენი გუნდი დაგიკავშირდებათ.",
        en: "Complete all required fields — briefly describe the property, issue, or desired system and our team will contact you.",
        ru: "Заполните все обязательные поля — кратко опишите объект, задачу или желаемую систему, и наша команда свяжется с вами.",
    });
    const firstNameLabel = t("forms.firstName", {
        ka: "სახელი",
        en: "First name",
        ru: "Имя",
    });
    const lastNameLabel = t("forms.lastName", {
        ka: "გვარი",
        en: "Last name",
        ru: "Фамилия",
    });
    const phoneLabel = t("forms.phone", {
        ka: "ტელეფონის ნომერი",
        en: "Phone number",
        ru: "Номер телефона",
    });
    const emailLabel = t("forms.email", {
        ka: "ელფოსტა",
        en: "Email",
        ru: "Электронная почта",
    });
    const propertyTypeLabel = t("forms.propertyType", {
        ka: "ობიექტის ტიპი",
        en: "Property type",
        ru: "Тип объекта",
    });
    const choosePropertyLabel = t("forms.choosePropertyType", {
        ka: "აირჩიეთ ობიექტის ტიპი",
        en: "Select property type",
        ru: "Выберите тип объекта",
    });
    const addressLabel = t("consultation.form.address", {
        ka: "ქალაქი / მომსახურების მისამართი",
        en: "City / service address",
        ru: "Город / адрес объекта",
    });
    const serviceLabel = t("forms.service", {
        ka: "საჭირო სერვისი",
        en: "Service",
        ru: "Услуга",
    });
    const chooseServiceLabel = t("forms.chooseService", {
        ka: "აირჩიეთ სერვისი",
        en: "Select a service",
        ru: "Выберите услугу",
    });
    const servicesUnavailableLabel = t("forms.servicesUnavailable", {
        ka: "სერვისების სია დროებით მიუწვდომელია",
        en: "The service list is temporarily unavailable",
        ru: "Список услуг временно недоступен",
    });
    const commentLabel = t("forms.details", {
        ka: "კომენტარი / მოთხოვნის დეტალები",
        en: "Comment / Project details",
        ru: "Комментарий / Детали задачи",
    });
    const privacyLabel = t("forms.privacy", {
        ka: "ვეთანხმები ჩემი საკონტაქტო მონაცემების გამოყენებას კონსულტაციასთან დაკავშირებით.",
        en: "I agree to the use of my contact details so SafeTech can contact me about this consultation.",
        ru: "Я согласен на использование моих контактных данных, чтобы SafeTech мог связаться со мной по поводу консультации.",
    });
    const submittingLabel = t("forms.submitting", {
        ka: "იგზავნება…",
        en: "Sending…",
        ru: "Отправка…",
    });
    const submitLabel = t("home.cta.submit", {
        ka: "კონსულტაციის მიღება",
        en: "Get consultation",
        ru: "Получить консультацию",
    });

    const inputClassName =
        "min-w-0 w-full rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 py-3 text-base text-on-surface outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20";
    const hasServices = serviceOptions.length > 0;

    return (
        <div className="glass-panel relative overflow-hidden rounded-2xl border border-outline-variant/20 bg-surface-container/60 p-unit-md sm:p-unit-lg lg:col-span-7">
            <div
                aria-hidden="true"
                className="absolute left-0 top-0 h-1 w-full bg-gradient-to-r from-primary to-secondary opacity-60"
            />

            {title ? (
                <Typography as="h2" className="mb-3" variant="section-title">
                    {title}
                </Typography>
            ) : null}

            {description ? (
                <p className="mb-6 max-w-2xl leading-relaxed text-on-surface-variant">
                    {description}
                </p>
            ) : null}

            <form className="space-y-4" onSubmit={submit}>
                <input
                    aria-hidden="true"
                    autoComplete="off"
                    className="sr-only"
                    name="website"
                    tabIndex={-1}
                    type="text"
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{firstNameLabel} *</span>
                        <input
                            autoComplete="given-name"
                            className={inputClassName}
                            maxLength={60}
                            minLength={2}
                            name="firstName"
                            required
                            type="text"
                        />
                    </label>
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{lastNameLabel} *</span>
                        <input
                            autoComplete="family-name"
                            className={inputClassName}
                            maxLength={60}
                            minLength={2}
                            name="lastName"
                            required
                            type="text"
                        />
                    </label>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{phoneLabel} *</span>
                        <input
                            autoComplete="tel"
                            className={inputClassName}
                            inputMode="tel"
                            maxLength={24}
                            minLength={7}
                            name="phone"
                            pattern="[+\(\)0-9\s\-]{7,24}"
                            placeholder="+995 5XX XX XX XX"
                            required
                            type="tel"
                        />
                    </label>
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{emailLabel} *</span>
                        <input
                            autoComplete="email"
                            className={inputClassName}
                            maxLength={160}
                            name="email"
                            placeholder="name@company.ge"
                            required
                            type="email"
                        />
                    </label>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{propertyTypeLabel}</span>
                        <select
                            className={`${inputClassName} cursor-pointer`}
                            defaultValue=""
                            name="propertyType"
                        >
                            <option value="">{choosePropertyLabel}</option>
                            {propertyOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="space-y-2 font-label-md text-label-md text-on-surface-variant">
                        <span>{addressLabel} *</span>
                        <input
                            autoComplete="street-address"
                            className={inputClassName}
                            maxLength={255}
                            minLength={2}
                            name="address"
                            required
                            type="text"
                        />
                    </label>
                </div>

                <label className="block space-y-2 font-label-md text-label-md text-on-surface-variant">
                    <span>{serviceLabel} *</span>
                    <select
                        className={`${inputClassName} cursor-pointer disabled:cursor-not-allowed disabled:opacity-60`}
                        defaultValue=""
                        disabled={!hasServices}
                        name="serviceSlug"
                        required
                    >
                        <option disabled value="">
                            {hasServices
                                ? chooseServiceLabel
                                : servicesUnavailableLabel}
                        </option>
                        {serviceOptions.map((service) => (
                            <option key={service.slug} value={service.slug}>
                                {service.label}
                            </option>
                        ))}
                    </select>
                    {!hasServices ? (
                        <div className="space-y-2 pt-1" role="alert">
                            <p className="text-sm text-error">
                                {servicesUnavailableLabel}
                            </p>
                            <a
                                className="inline-flex min-h-11 items-center rounded-lg border border-outline-variant px-4 py-2 text-sm font-medium text-primary underline underline-offset-4"
                                href="tel:+995571430169"
                            >
                                {t("consultation.form.callFallback", {
                                    ka: "დაგვირეკეთ: 571 430 169",
                                    en: "Call us: +995 571 430 169",
                                    ru: "Позвоните нам: +995 571 430 169",
                                })}
                            </a>
                        </div>
                    ) : null}
                </label>

                <label className="block space-y-2 font-label-md text-label-md text-on-surface-variant">
                    <span>{commentLabel} *</span>
                    <textarea
                        className={`${inputClassName} min-h-32 resize-y`}
                        maxLength={3000}
                        minLength={10}
                        name="message"
                        required
                        rows={4}
                    />
                </label>

                <PrivacyConsent label={privacyLabel} />

                {message ? (
                    <p
                        aria-live="polite"
                        className={
                            status === "error"
                                ? "rounded-xl border border-error/30 bg-error-container/20 px-4 py-3 text-sm text-error"
                                : "rounded-xl border border-success/30 bg-success/10 px-4 py-3 text-sm text-success"
                        }
                        role="status"
                    >
                        {message}
                    </p>
                ) : null}

                <div className="pt-2">
                    <button
                        className="inline-flex min-h-12 w-full items-center justify-center rounded-lg bg-sky-500 px-6 py-3 font-semibold text-white shadow-lg shadow-sky-500/25 transition hover:bg-sky-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:cursor-wait disabled:opacity-60 sm:w-auto"
                        disabled={status === "submitting" || !hasServices}
                        type="submit"
                    >
                        {status === "submitting"
                            ? submittingLabel || submitLabel
                            : submitLabel}
                    </button>
                </div>
            </form>
        </div>
    );
}
