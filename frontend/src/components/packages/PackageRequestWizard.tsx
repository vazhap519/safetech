"use client";

import { useRef, useState } from "react";
import { useSearchParams } from "next/navigation";

import PrivacyConsent from "@/components/forms/PrivacyConsent";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import { useLeadForm } from "@/hooks/useLeadForm";

type ServiceOption = { slug: string; label: string };
type PackageOption = { slug: string; title: string; serviceSlug: string };

const objectTypes = {
    ka: [["house", "სახლი"], ["office", "ოფისი"], ["shop", "მაღაზია"], ["warehouse", "საწყობი"], ["hotel", "სასტუმრო"], ["apartment-building", "კორპუსი"], ["factory", "საწარმო"]],
    en: [["house", "House"], ["office", "Office"], ["shop", "Shop"], ["warehouse", "Warehouse"], ["hotel", "Hotel"], ["apartment-building", "Apartment building"], ["factory", "Factory"]],
    ru: [["house", "Дом"], ["office", "Офис"], ["shop", "Магазин"], ["warehouse", "Склад"], ["hotel", "Гостиница"], ["apartment-building", "Жилой дом"], ["factory", "Предприятие"]],
} as const;

const copy = {
    ka: { title: "მიიღეთ ზუსტი შეთავაზება", intro: "შეავსეთ 4 მოკლე ეტაპი. მონაცემებთან ერთად შეგიძლიათ გამოგვიგზავნოთ ობიექტის ფოტოებიც.", back: "უკან", next: "შემდეგი", send: "მოთხოვნის გაგზავნა", sending: "იგზავნება…", steps: ["ობიექტი", "პარამეტრები", "კონტაქტი", "დეტალები"], service: "სერვისი", package: "სასურველი კომპლექტაცია", packageOptional: "კომპლექტაციის გარეშე", object: "ობიექტის ტიპი", city: "ქალაქი / მისამართი", area: "ფართობი (მ²)", cameras: "კამერების რაოდენობა", points: "ქსელის/სუსტი დენის წერტილები", budget: "სავარაუდო ბიუჯეტი", deadline: "სასურველი ვადა", firstName: "სახელი", lastName: "გვარი", phone: "ტელეფონი", email: "ელფოსტა", message: "დამატებითი ინფორმაცია", photos: "ობიექტის ფოტოები — მაქს. 5, თითო 8 MB", privacy: "ვეთანხმები ჩემი მონაცემების გამოყენებას ამ მოთხოვნაზე დასაკავშირებლად." },
    en: { title: "Get an accurate quote", intro: "Complete four short steps. You can also attach photos of the site.", back: "Back", next: "Next", send: "Send request", sending: "Sending…", steps: ["Property", "Parameters", "Contact", "Details"], service: "Service", package: "Preferred package", packageOptional: "No package selected", object: "Property type", city: "City / address", area: "Area (m²)", cameras: "Number of cameras", points: "Network/low-voltage points", budget: "Estimated budget", deadline: "Preferred deadline", firstName: "First name", lastName: "Last name", phone: "Phone", email: "Email", message: "Additional information", photos: "Site photos — max 5, 8 MB each", privacy: "I agree to the use of my details to contact me about this request." },
    ru: { title: "Получите точное предложение", intro: "Заполните четыре коротких шага. Можно приложить фотографии объекта.", back: "Назад", next: "Далее", send: "Отправить запрос", sending: "Отправка…", steps: ["Объект", "Параметры", "Контакты", "Детали"], service: "Услуга", package: "Предпочтительный комплект", packageOptional: "Без выбранного комплекта", object: "Тип объекта", city: "Город / адрес", area: "Площадь (м²)", cameras: "Количество камер", points: "Сетевые/слаботочные точки", budget: "Ориентировочный бюджет", deadline: "Желаемый срок", firstName: "Имя", lastName: "Фамилия", phone: "Телефон", email: "Эл. почта", message: "Дополнительная информация", photos: "Фото объекта — до 5, по 8 МБ", privacy: "Согласен на использование данных для связи по этому запросу." },
} as const;

export default function PackageRequestWizard({ services, packages }: { services: ServiceOption[]; packages: PackageOption[] }) {
    const searchParams = useSearchParams();
    const requestedService = searchParams.get("service") || "";
    const requestedObject = searchParams.get("object") || "";
    const [step, setStep] = useState(0);
    const [serviceSlug, setServiceSlug] = useState(() => services.some((service) => service.slug === requestedService) ? requestedService : "");
    const formRef = useRef<HTMLFormElement>(null);
    const { locale } = useLocalization();
    const text = copy[locale];
    const { status, message, submit } = useLeadForm("package-wizard");
    const input = "w-full rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 py-3 text-on-surface outline-none focus:border-primary";

    return <section className="mt-16 rounded-3xl border border-outline-variant/30 bg-surface-container p-6 md:p-10" id="quote-wizard">
        <h2 className="text-3xl font-bold text-on-surface">{text.title}</h2>
        <p className="mt-3 text-on-surface-variant">{text.intro}</p>
        <ol className="mt-8 grid grid-cols-4 gap-2" aria-label={text.title}>{text.steps.map((label, index) => <li className={`rounded-lg px-2 py-3 text-center text-xs font-semibold md:text-sm ${index <= step ? "bg-primary-container text-on-primary-container" : "bg-surface-container-high text-on-surface-variant"}`} key={label}>{index + 1}. {label}</li>)}</ol>
        <form className="mt-8" onSubmit={submit} ref={formRef}>
            <div className={step === 0 ? "grid gap-4 md:grid-cols-2" : "hidden"}>
                <label className="space-y-2"><span>{text.service} *</span><select className={input} name="serviceSlug" required value={serviceSlug} onChange={(event) => setServiceSlug(event.target.value)}><option disabled value="">—</option>{services.map((service) => <option key={service.slug} value={service.slug}>{service.label}</option>)}</select></label>
                <label className="space-y-2"><span>{text.object} *</span><select className={input} name="propertyType" required defaultValue={objectTypes[locale].some(([value]) => value === requestedObject) ? requestedObject : ""}><option disabled value="">—</option>{objectTypes[locale].map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
                <label className="space-y-2 md:col-span-2"><span>{text.city} *</span><input className={input} name="address" required minLength={2} /></label>
                <label className="space-y-2 md:col-span-2"><span>{text.package}</span><select className={input} name="servicePackageSlug" defaultValue=""><option value="">{text.packageOptional}</option>{packages.filter((item) => item.serviceSlug === serviceSlug).map((item) => <option key={item.slug} value={item.slug}>{item.title}</option>)}</select></label>
            </div>
            <div className={step === 1 ? "grid gap-4 md:grid-cols-2" : "hidden"}>
                <label className="space-y-2"><span>{text.area}</span><input className={input} min="0" name="projectSize" type="number" /></label>
                <label className="space-y-2"><span>{text.cameras}</span><input className={input} min="0" name="details__camera_count" type="number" /><input name="details_label__camera_count" type="hidden" value={text.cameras} /><input name="details_type__camera_count" type="hidden" value="number" /></label>
                <label className="space-y-2"><span>{text.points}</span><input className={input} min="0" name="details__point_count" type="number" /><input name="details_label__point_count" type="hidden" value={text.points} /><input name="details_type__point_count" type="hidden" value="number" /></label>
                <label className="space-y-2"><span>{text.budget}</span><input className={input} min="0" name="details__budget" step="50" type="number" /><input name="details_label__budget" type="hidden" value={text.budget} /><input name="details_type__budget" type="hidden" value="money" /></label>
                <label className="space-y-2 md:col-span-2"><span>{text.deadline}</span><input className={input} name="details__deadline" type="date" /><input name="details_label__deadline" type="hidden" value={text.deadline} /><input name="details_type__deadline" type="hidden" value="date" /></label>
            </div>
            <div className={step === 2 ? "grid gap-4 md:grid-cols-2" : "hidden"}>
                <label className="space-y-2"><span>{text.firstName} *</span><input className={input} name="firstName" required minLength={2} /></label>
                <label className="space-y-2"><span>{text.lastName} *</span><input className={input} name="lastName" required minLength={2} /></label>
                <label className="space-y-2"><span>{text.phone} *</span><input className={input} name="phone" required type="tel" /></label>
                <label className="space-y-2"><span>{text.email} *</span><input className={input} name="email" required type="email" /></label>
            </div>
            <div className={step === 3 ? "space-y-5" : "hidden"}>
                <label className="block space-y-2"><span>{text.message} *</span><textarea className={`${input} min-h-28`} name="message" required minLength={10} /></label>
                <label className="block space-y-2"><span>{text.photos}</span><input accept="image/jpeg,image/png,image/webp" className={input} multiple name="photos" type="file" /></label>
                <PrivacyConsent label={text.privacy} />
                <input aria-hidden="true" className="hidden" name="website" tabIndex={-1} />
            </div>
            <p aria-live="polite" className={`mt-4 ${status === "error" ? "text-error" : "text-success"}`}>{message}</p>
            <div className="mt-7 flex justify-between gap-4">
                <button className="min-h-12 rounded-xl border border-outline-variant px-6 disabled:opacity-40" disabled={step === 0 || status === "submitting"} onClick={() => setStep((value) => Math.max(0, value - 1))} type="button">{text.back}</button>
                {step < 3 ? <button className="min-h-12 rounded-xl bg-primary-container px-7 font-semibold text-on-primary-container" onClick={() => {
                    const fields = formRef.current?.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(`:scope > div:not(.hidden) input, :scope > div:not(.hidden) select, :scope > div:not(.hidden) textarea`);
                    if (fields && Array.from(fields).some((field) => !field.reportValidity())) return;
                    setStep((value) => Math.min(3, value + 1));
                }} type="button">{text.next}</button> : <button className="min-h-12 rounded-xl bg-primary-container px-7 font-semibold text-on-primary-container disabled:opacity-60" disabled={status === "submitting"} type="submit">{status === "submitting" ? text.sending : text.send}</button>}
            </div>
        </form>
    </section>;
}
