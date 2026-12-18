"use client";

import { useState } from "react";
import ConsultationTrigger from "@/components/consultation/ConsultationTrigger";
import LocalizedLink from "@/components/ui/LocalizedLink";
import type { Locale } from "@/lib/locales";
import { buildWhatsAppUrl } from "@/lib/whatsapp";

const choices: Record<string, Record<Locale, string>> = {
    "security-camera-installation": {
        ka: "ეზო|შესასვლელი|პარკინგი|შიდა სივრცე",
        en: "Yard|Entrance|Parking|Indoors",
        ru: "Двор|Вход|Парковка|Помещение",
    },
    "intercom-access-control-installation": {
        ka: "ვიდეოზარი|ბარათი|კოდი|ელექტროსაკეტი",
        en: "Video intercom|Card|Keypad|Electric lock",
        ru: "Видеодомофон|Карта|Код|Электрозамок",
    },
    "barrier-gate-installation": {
        ka: "ეზო|პარკინგი|სასტუმრო|საწარმო",
        en: "Yard|Parking|Hotel|Industrial site",
        ru: "Двор|Парковка|Отель|Предприятие",
    },
    "network-installation-configuration": {
        ka: "სუსტი სიგნალი|კავშირი წყდება|ახალი ქსელი|სტუმრების Wi-Fi",
        en: "Weak signal|Disconnections|New network|Guest Wi-Fi",
        ru: "Слабый сигнал|Обрывы связи|Новая сеть|Гостевой Wi-Fi",
    },
    "low-voltage-cabling": {
        ka: "ინტერნეტი|კამერები|დომოფონი|ქსელის კარადა",
        en: "Internet|Cameras|Intercom|Network cabinet",
        ru: "Интернет|Камеры|Домофон|Сетевой шкаф",
    },
    "business-it-support": {
        ka: "კომპიუტერი|პრინტერი|ქსელი|ყოველთვიური მხარდაჭერა",
        en: "Computer|Printer|Network|Monthly support",
        ru: "Компьютер|Принтер|Сеть|Ежемесячная поддержка",
    },
    "operating-system-installation": {
        ka: "ახალი კომპიუტერი|გადაყენება|ფაილების გადატანა|დრაივერები",
        en: "New computer|Reinstallation|File transfer|Drivers",
        ru: "Новый компьютер|Переустановка|Перенос файлов|Драйверы",
    },
};

export default function QuoteOptions({ slug, title, locale, phone, initialTown = "" }: {
    slug: string; title: string; locale: Locale; phone: string; initialTown?: string;
}) {
    const [selected, setSelected] = useState<string[]>([]);
    const [requirements, setRequirements] = useState("");
    const [town, setTown] = useState(initialTown);
    const options = choices[slug]?.[locale].split("|") ?? [];
    const copy = {
        ka: ["რა გჭირდებათ?", "მაინტერესებს ფასი", "ფასის მოთხოვნა", "ფასის კალკულატორი"],
        en: ["What do you need?", "Please quote", "Request a quote", "Cost calculator"],
        ru: ["Что вам нужно?", "Хочу узнать стоимость", "Запросить стоимость", "Калькулятор"],
    }[locale];
    const prompts: Record<string, [string, string, string]> = {
        "barrier-gate-installation": ["გასასვლელის სიგანე და მანქანების რაოდენობა დღეში", "Entrance width and vehicles per day", "Ширина проезда и число машин в день"],
        "security-camera-installation": ["კამერების რაოდენობა და ჩანაწერის შენახვის ვადა", "Camera count and recording retention", "Количество камер и срок хранения записей"],
        "intercom-access-control-installation": ["კარებისა და მომხმარებლების რაოდენობა", "Number of doors and users", "Количество дверей и пользователей"],
        "network-installation-configuration": ["ფართობი და სართულების რაოდენობა", "Floor area and number of floors", "Площадь и количество этажей"],
        "low-voltage-cabling": ["წერტილების რაოდენობა და რემონტის ეტაპი", "Number of outlets and renovation stage", "Количество точек и этап ремонта"],
        "business-it-support": ["სამუშაო ადგილების რაოდენობა და პრობლემა", "Number of workstations and issue", "Количество рабочих мест и проблема"],
        "operating-system-installation": ["კომპიუტერის მოდელი და სასურველი სისტემა", "Device model and preferred system", "Модель компьютера и желаемая система"],
    };
    const prompt = prompts[slug]?.[{ ka: 0, en: 1, ru: 2 }[locale]];
    const message = [copy[1], title, town.trim(), selected.join(", "), requirements.trim()].filter(Boolean).join(" — ");
    const whatsapp = buildWhatsAppUrl(phone, message);

    return (
        <section className="mt-8 scroll-mt-28 rounded-2xl border border-primary/30 bg-primary/10 p-5 sm:p-7">
            {slug === "barrier-gate-installation" && (
                <div className="mb-5 max-w-3xl">
                    <h2 className="text-2xl font-bold text-white">
                        {{ ka: "შლაგბაუმის მონტაჟის ფასი", en: "Barrier gate installation cost", ru: "Стоимость установки шлагбаума" }[locale]}
                    </h2>
                    <p className="mt-2 leading-7 text-on-surface-variant">
                        {{ ka: "ფასს განსაზღვრავს ისრის სიგრძე, მოძრაობის სიხშირე, საძირკვლისა და კვების ხაზის მოწყობა. მიუთითეთ, გსურთ პულტით, ტელეფონით თუ სანომრე ნიშნით მართვა. თუ ზომები ჯერ არ იცით, შეგიძლიათ მხოლოდ ობიექტის ტიპი მონიშნოთ.",
                            en: "Cost depends on arm length, traffic, foundations and power supply. Tell us if you prefer remote, phone or licence plate access. If dimensions are unknown, select the site type.",
                            ru: "Цена зависит от длины стрелы, интенсивности движения, фундамента и электропитания. Укажите способ управления — пульт, телефон или распознавание номеров. Если размеры пока неизвестны, выберите тип объекта." }[locale]}
                    </p>
                </div>
            )}
            <fieldset>
                <legend className="text-xl font-semibold text-white">{options.length ? copy[0] : title}</legend>
                <div className="mt-4 flex flex-wrap gap-2">
                    {options.map((option) => (
                        <label key={option} className="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border border-outline-variant px-3 text-white has-[:checked]:bg-primary/20">
                            <input type="checkbox" checked={selected.includes(option)}
                                onChange={() => setSelected((prev) => prev.includes(option)
                                    ? prev.filter((item) => item !== option) : [...prev, option])} />
                            {option}
                        </label>
                    ))}
                </div>
                <label className="mt-4 block max-w-md text-sm text-white">
                    {{ ka: "ქალაქი ან სოფელი (არასავალდებულო)", en: "City or village (optional)", ru: "Город или село (необязательно)" }[locale]}
                    <input className="mt-2 block min-h-12 w-full rounded-xl border border-outline-variant bg-surface-container-low px-4 text-base text-white"
                        autoComplete="address-level2" value={town} maxLength={80}
                        onChange={(event) => setTown(event.target.value)} />
                </label>
                {prompt && <label className="mt-4 block max-w-xl text-sm text-white">
                    {prompt}
                    <input className="mt-2 block min-h-12 w-full rounded-xl border border-outline-variant bg-surface-container-low px-4 text-base text-white"
                        placeholder={{ ka: "არასავალდებულო", en: "Optional", ru: "Необязательно" }[locale]}
                        value={requirements} maxLength={180} onChange={(event) => setRequirements(event.target.value)} />
                </label>}
            </fieldset>
            <div className="mt-5 flex flex-wrap items-center gap-3">
                <ConsultationTrigger prefill={{ serviceSlug: slug, message }}
                    className="min-h-12 rounded-xl bg-primary-container px-5 py-3 font-semibold text-on-primary-container">
                    {copy[2]}
                </ConsultationTrigger>
                {whatsapp && <a data-analytics-service={slug} href={whatsapp} target="_blank" rel="noopener noreferrer" className="rounded-xl border border-secondary px-5 py-3 text-secondary">WhatsApp ↗</a>}
                <LocalizedLink className="px-3 py-3 text-white underline underline-offset-4"
                    href={`/calculators?service=${encodeURIComponent(slug)}#service-calculator`}>
                    {copy[3]}
                </LocalizedLink>
            </div>
        </section>
    );
}
