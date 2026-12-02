"use client";

import type { ConsultationPrefill } from "@/components/consultation/constants";
import PrivacyConsent from "@/components/forms/PrivacyConsent";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import { useLeadForm } from "@/hooks/useLeadForm";

const inputClass = "mt-2 w-full min-w-0 rounded-xl border border-outline-variant/40 bg-surface-container-low px-4 py-3 focus-visible:outline-primary";

export default function QuickConsultationForm({
    source,
    prefill,
}: {
    source: "contact-page" | "consultation-popup";
    prefill?: ConsultationPrefill;
}) {
    const { t } = useLocalization();
    const { status, message, submit } = useLeadForm(source);
    const name = t("forms.firstName", { ka: "სახელი", en: "Name", ru: "Имя" });
    const phone = t("forms.phone", { ka: "ტელეფონის ნომერი", en: "Phone number", ru: "Номер телефона" });
    const comment = t("consultation.quick.comment", { ka: "კომენტარი (არასავალდებულო)", en: "Comment (optional)", ru: "Комментарий (необязательно)" });
    const consent = t("forms.privacy", {
        ka: "ვეთანხმები ჩემი მონაცემების გამოყენებას კონსულტაციისთვის.",
        en: "I agree to the use of my contact details for this consultation.",
        ru: "Я согласен на использование моих контактных данных для консультации.",
    });

    return (
        <form className="mt-5 space-y-4" noValidate onSubmit={submit}>
            <input aria-hidden="true" autoComplete="off" className="sr-only" name="website" tabIndex={-1} />
            {prefill?.serviceSlug ? <input name="serviceSlug" type="hidden" value={prefill.serviceSlug} /> : null}
            {prefill?.details?.map(({ key, value, label, type }) => (
                <span key={key}>
                    <input name={`details__${key}`} type="hidden" value={value} />
                    <input name={`details_label__${key}`} type="hidden" value={label} />
                    <input name={`details_type__${key}`} type="hidden" value={type} />
                </span>
            ))}
            <div className="grid gap-4 sm:grid-cols-2">
                <label className="min-w-0">{name} *
                    <input autoComplete="given-name" className={inputClass} maxLength={60} name="firstName" required />
                </label>
                <label className="min-w-0">{phone} *
                    <input autoComplete="tel" className={inputClass} maxLength={24} name="phone" required type="tel" />
                </label>
            </div>
            <label className="block">{comment}
                <textarea className={inputClass} defaultValue={prefill?.message} maxLength={3000} name="message" rows={3} />
            </label>
            <PrivacyConsent label={consent} />
            <button className="min-h-11 rounded-xl bg-primary-container px-5 py-3 font-semibold text-on-primary-container disabled:opacity-60" disabled={status === "submitting"} type="submit">
                {status === "submitting"
                    ? t("forms.submitting", { ka: "იგზავნება…", en: "Sending…", ru: "Отправка…" })
                    : t("consultation.form.submit", { ka: "კონსულტაციის მიღება", en: "Get consultation", ru: "Получить консультацию" })}
            </button>
            {message ? <p role={status === "error" ? "alert" : "status"}>{message}</p> : null}
        </form>
    );
}
