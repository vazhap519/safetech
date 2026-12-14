"use client";

import { useMemo, useState } from "react";

import { useLocalization } from "@/components/providers/LocalizationProvider";
import {
    CONSULTATION_OPEN_EVENT,
    type ConsultationPrefill,
} from "@/components/consultation/constants";
import Icon from "@/components/ui/Icon";
import { trackEvent } from "@/lib/analytics";
import { barrierField, barrierValues } from "@/lib/barrier-calculator";
import { intercomValues, intercomField } from "@/lib/intercom-calculator";
import {
    calculateCctvStorage,
    calculateCctvUps,
    evaluateCctvPublicCompatibility,
} from "@/lib/cctv-storage-calculator";
import { evaluateServiceCompatibility } from "@/lib/service-compatibility";
import {
    calculateConfiguratorTotals,
    calculateEstimateBreakdown,
    clampComponentQuantity,
    getCompatibleComponents,
    getCompatibleRecorders,
    initialCalculatorValues,
    withDerivedCalculatorValues,
    type CalculatorEstimateBreakdown,
    type CalculatorField,
    type CalculatorOption,
    type CalculatorProfile,
    type CalculatorSelection,
    type CalculatorValues,
    type CompatibleCalculatorComponent,
} from "@/lib/service-calculator";

type ServiceCalculatorProps = {
    profiles: CalculatorProfile[];
    initialService?: string;
};

const EMPTY_VALUES: CalculatorValues = {};
const EMPTY_BREAKDOWN: CalculatorEstimateBreakdown = {
    oneTime: 0,
    monthly: 0,
    lines: [],
};

function money(value: number, currency: string, locale: string) {
    const normalized = Number.isFinite(value) ? Math.max(0, value) : 0;
    const [whole, decimals] = normalized.toFixed(2).split(".");
    const grouped = whole.replace(
        /\B(?=(\d{3})+(?!\d))/g,
        locale === "en" ? "," : " ",
    );
    const amount = decimals === "00"
        ? grouped
        : `${grouped}${locale === "en" ? "." : ","}${decimals}`;

    return `${amount} ${currency}`;
}

function SelectControl({
    label,
    onChange,
    options,
    priceLabel,
    value,
}: {
    label: string;
    onChange: (value: string) => void;
    options: CalculatorOption[];
    priceLabel?: (option: CalculatorOption) => string;
    value: string;
}) {
    if (!options.length) return null;

    return (
        <label className="grid gap-2 text-sm text-on-surface-variant">
            <span>{label}</span>
            <select
                className="min-h-12 rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 text-on-surface outline-none focus:border-primary"
                onChange={(event) => onChange(event.target.value)}
                value={value}
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}{priceLabel?.(option) ?? ""}
                    </option>
                ))}
            </select>
        </label>
    );
}

function DynamicField({
    disabled = false,
    field,
    onChange,
    value,
}: {
    disabled?: boolean;
    field: CalculatorField;
    onChange: (value: string | number | boolean) => void;
    value: string | number | boolean;
}) {
    const inputClass =
        "min-h-12 w-full rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 py-3 text-on-surface outline-none focus:border-primary";

    if (field.type === "checkbox") {
        return (
            <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 py-3">
                <input
                    checked={Boolean(value)}
                    className="size-5 accent-primary"
                    onChange={(event) => onChange(event.target.checked)}
                    type="checkbox"
                />
                <span className="text-sm font-medium text-on-surface">
                    {field.label}
                </span>
            </label>
        );
    }

    return (
        <label className="grid gap-2 text-sm text-on-surface-variant">
            <span>
                {field.label}
                {field.required ? " *" : ""}
            </span>

            {field.type === "select" ? (
                <select
                    className={inputClass}
                    onChange={(event) => onChange(event.target.value)}
                    required={field.required}
                    value={String(value ?? "")}
                >
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            ) : field.type === "textarea" ? (
                <textarea
                    className={`${inputClass} min-h-28 resize-y`}
                    onChange={(event) => onChange(event.target.value)}
                    placeholder={field.placeholder}
                    required={field.required}
                    value={String(value ?? "")}
                />
            ) : (
                <div className="relative">
                    <input
                        className={`${inputClass} ${field.unit ? "pr-16" : ""} disabled:cursor-not-allowed disabled:opacity-70`}
                        disabled={disabled}
                        max={field.max ?? undefined}
                        min={field.min ?? undefined}
                        onChange={(event) => {
                            if (field.type !== "number" || event.target.value === "") {
                                onChange(event.target.value);
                                return;
                            }

                            const numericValue = Number(event.target.value);
                            onChange(
                                Math.min(
                                    field.max ?? Number.POSITIVE_INFINITY,
                                    Math.max(field.min ?? 0, numericValue),
                                ),
                            );
                        }}
                        placeholder={field.placeholder}
                        required={field.required}
                        step={field.step ?? undefined}
                        type={field.type === "number" ? "number" : "text"}
                        value={String(value ?? "")}
                    />
                    {field.unit ? (
                        <span className="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-xs text-on-surface-variant">
                            {field.unit}
                        </span>
                    ) : null}
                </div>
            )}

            {field.help ? <span className="text-xs">{field.help}</span> : null}
        </label>
    );
}

function SummaryRow({
    label,
    value,
    bordered = false,
}: {
    label: string;
    value: string;
    bordered?: boolean;
}) {
    return (
        <>
            <dt
                className={`${bordered ? "border-t border-outline-variant/20 pt-3" : ""} text-on-surface-variant`}
            >
                {label}
            </dt>
            <dd
                className={`${bordered ? "border-t border-outline-variant/20 pt-3" : ""} text-right font-medium text-on-surface`}
            >
                {value}
            </dd>
        </>
    );
}

function componentCategoryLabel(category: string, locale: string) {
    const labels: Record<string, Record<string, string>> = {
        camera: { ka: "კამერა", en: "Camera", ru: "Камера" },
        recorder: { ka: "ჩამწერი", en: "Recorder", ru: "Регистратор" },
        storage: { ka: "საცავი", en: "Storage", ru: "Накопитель" },
        network: { ka: "ქსელი", en: "Network", ru: "Сеть" },
        cabling: { ka: "კაბელი", en: "Cabling", ru: "Кабель" },
        accessory: { ka: "აქსესუარი", en: "Accessory", ru: "Аксессуар" },
        labor: { ka: "სამუშაო", en: "Labor", ru: "Работа" },
        power: { ka: "კვება", en: "Power", ru: "Питание" },
        intercom: { ka: "ინტერკომი", en: "Intercom", ru: "Домофон" },
        lock: { ka: "საკეტი", en: "Lock", ru: "Замок" },
        server: { ka: "სერვერი", en: "Server", ru: "Сервер" },
        material: { ka: "მასალა", en: "Material", ru: "Материал" },
        software: { ka: "პროგრამა", en: "Software", ru: "ПО" },
    };

    return labels[category]?.[locale] ?? labels[category]?.ka ?? category;
}

function technicalSpecsSummary(
    specs: Record<string, string | number | boolean | string[] | null> | undefined,
    locale: string,
) {
    if (!specs) return [];

    const lang: "ka" | "en" | "ru" =
        locale === "en" || locale === "ru" ? locale : "ka";

    const labels = {
        channels: { ka: "არხი", en: "channels", ru: "каналов" },
        poe_ports: { ka: "PoE პორტი", en: "PoE ports", ru: "PoE-портов" },
        sata_bays: { ka: "SATA bay", en: "SATA bays", ru: "SATA-отсеков" },
    } as const;
    const items: string[] = [];

    if (specs.signal_type === "ip") items.push("IP / PoE");
    if (specs.signal_type === "analog") {
        items.push(lang === "en" ? "Analog HD" : lang === "ru" ? "Аналог HD" : "ანალოგური HD");
    }
    if (specs.recorder_type === "nvr") items.push("NVR");
    if (specs.recorder_type === "dvr") items.push("DVR / XVR");

    for (const key of ["channels", "poe_ports", "sata_bays"] as const) {
        const value = specs[key];
        if (typeof value === "number" && value > 0) {
            items.push(`${value} ${labels[key][lang]}`);
        }
    }

    if (typeof specs.poe_budget_watts === "number" && specs.poe_budget_watts > 0) {
        items.push(`PoE ${specs.poe_budget_watts} W`);
    }
    if (typeof specs.incoming_bandwidth_mbps === "number" && specs.incoming_bandwidth_mbps > 0) {
        items.push(`${specs.incoming_bandwidth_mbps} Mbps`);
    }
    if (typeof specs.max_resolution_mp === "number" && specs.max_resolution_mp > 0) {
        items.push(`${specs.max_resolution_mp} MP`);
    }
    if (typeof specs.max_hdd_tb === "number" && specs.max_hdd_tb > 0) {
        items.push(`${specs.max_hdd_tb} TB/HDD`);
    }
    if (typeof specs.ups_va === "number" && specs.ups_va > 0) {
        const wattsPart = typeof specs.ups_watts === "number" && specs.ups_watts > 0 ? ` / ${specs.ups_watts} W` : "";
        items.push(`${specs.ups_va} VA${wattsPart}`);
    }
    if (typeof specs.battery_wh === "number" && specs.battery_wh > 0) {
        items.push(`${specs.battery_wh} Wh`);
    }
    if (specs.supports_external_battery === true) {
        items.push(
            lang === "en"
                ? "External battery"
                : lang === "ru"
                  ? "Под внешнюю АКБ"
                  : "გარე აკუმულატორით",
        );
    }
    if (Array.isArray(specs.raid_levels) && specs.raid_levels.length > 0) {
        items.push(specs.raid_levels.map((value) => value.toUpperCase()).join(" / "));
    }
    if (Array.isArray(specs.codecs) && specs.codecs.length > 0) {
        items.push(specs.codecs.map((value) => value.toUpperCase()).join(" / "));
    }
    if (specs.onvif === true) items.push("ONVIF");

    return items;
}

export default function ServiceCalculator({
    profiles,
    initialService,
}: ServiceCalculatorProps) {
    const { locale, t } = useLocalization();
    const defaultProfile =
        profiles.find((item) => item.slug === initialService) ?? profiles[0];
    const [serviceSlug, setServiceSlug] = useState(defaultProfile?.slug ?? "");
    const profile =
        profiles.find((item) => item.slug === serviceSlug) ?? profiles[0];
    const [valuesByService, setValuesByService] = useState<
        Record<string, CalculatorValues>
    >(() =>
        Object.fromEntries(
            profiles.map((item) => [item.slug, initialCalculatorValues(item)]),
        ),
    );
    const [projectSizes, setProjectSizes] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            profiles.map((item) => [
                item.slug,
                item.projectSize.options[0]?.value ?? "",
            ]),
        ),
    );
    const [propertyTypes, setPropertyTypes] = useState<Record<string, string>>(
        () =>
            Object.fromEntries(
                profiles.map((item) => [
                    item.slug,
                    item.propertyType.options[0]?.value ?? "",
                ]),
            ),
    );
    const [packages, setPackages] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            profiles.map((item) => [
                item.slug,
                item.packages.find((entry) => entry.recommended)?.key ??
                    item.packages[0]?.key ??
                    "",
            ]),
        ),
    );
    const [selectionsByService, setSelectionsByService] = useState<
        Record<string, Record<string, CalculatorSelection>>
    >({});

    const [confirmedScopes, setConfirmedScopes] = useState<Record<string, boolean>>({});
    const configurationReady = !profile?.intercomCatalog || Boolean(confirmedScopes[profile.slug]);
    const baseValues = useMemo(
        () => {
            const raw = profile ? valuesByService[profile.slug] ?? EMPTY_VALUES : EMPTY_VALUES;
            if (profile?.intercomCatalog) return intercomValues(profile.intercomCatalog, raw);
            if (profile?.barrierCatalog) return barrierValues(profile.barrierCatalog, raw);
            return raw;
        },
        [profile, valuesByService],
    );
    const configuredValues = useMemo(
        () => profile ? withDerivedCalculatorValues(profile, baseValues) : baseValues,
        [profile, baseValues],
    );
    const isCctvProfile = Boolean(
        profile?.fields.some((field) => field.key === "camera_count")
        && profile.fields.some((field) => field.key === "recording_days"),
    );
    const hasAutomaticCableEstimate = Boolean(
        profile?.fields.some((field) => field.key === "area_sqm")
        && profile.fields.some((field) => field.key === "network_points"),
    );
    const storageResult = useMemo(
        () => isCctvProfile ? calculateCctvStorage(configuredValues) : null,
        [isCctvProfile, configuredValues],
    );
    const upsResult = useMemo(
        () => isCctvProfile ? calculateCctvUps(configuredValues) : null,
        [isCctvProfile, configuredValues],
    );
    const values = useMemo(
        () => storageResult
            ? {
                ...configuredValues,
                required_storage_tb: storageResult.requiredTb,
                required_disk_count: storageResult.disks8tbEquivalent,
            }
            : configuredValues,
        [configuredValues, storageResult],
    );
    const projectSize = profile ? projectSizes[profile.slug] ?? "" : "";
    const propertyType = profile ? propertyTypes[profile.slug] ?? "" : "";
    const packageKey = profile ? packages[profile.slug] ?? "" : "";
    const estimate = useMemo(
        () =>
            profile
                ? calculateEstimateBreakdown(
                      profile,
                      values,
                      projectSize,
                      propertyType,
                      packageKey,
                  )
                : EMPTY_BREAKDOWN,
        [profile, values, projectSize, propertyType, packageKey],
    );
    const compatibleComponents = useMemo(
        () =>
            profile
                && configurationReady ? getCompatibleComponents(
                      profile,
                      values,
                      projectSize,
                      propertyType,
                      packageKey,
                  )
                : [],
        [profile, values, projectSize, propertyType, packageKey, configurationReady],
    );
    const compatibleRecorders = useMemo(
        () =>
            profile && isCctvProfile && configurationReady
                ? getCompatibleRecorders(profile, values, projectSize, propertyType, packageKey)
                : [],
        [profile, isCctvProfile, configurationReady, values, projectSize, propertyType, packageKey],
    );
    const selections = useMemo(
        () => (profile ? selectionsByService[profile.slug] ?? {} : {}),
        [profile, selectionsByService],
    );
    const cctvCompatibility = useMemo(
        () =>
            isCctvProfile && storageResult && upsResult
                ? evaluateCctvPublicCompatibility(
                      values,
                      storageResult,
                      upsResult,
                      compatibleComponents,
                      selections,
                  )
                : [],
        [isCctvProfile, values, storageResult, upsResult, compatibleComponents, selections],
    );
    const serviceCompatibility = useMemo(
        () =>
            profile && !isCctvProfile && configurationReady
                ? evaluateServiceCompatibility(
                      profile,
                      values,
                      projectSize,
                      compatibleComponents,
                      selections,
                  )
                : null,
        [profile, isCctvProfile, configurationReady, values, projectSize, compatibleComponents, selections],
    );
    const totals = useMemo(
        () =>
            profile
                ? calculateConfiguratorTotals(
                      profile,
                      estimate,
                      compatibleComponents,
                      selections,
                  )
                : {
                      serviceSubtotal: 0,
                      componentSubtotal: 0,
                      laborSubtotal: 0,
                      subtotalBeforeDiscount: 0,
                      discountPercentage: 0,
                      discountAmount: 0,
                      total: 0,
                      monthlyTotal: 0,
                  },
        [profile, estimate, compatibleComponents, selections],
    );

    const copy = {
        eyebrow: t("calculator.embed.eyebrow", {
            ka: "საორიენტაციო ღირებულება",
            en: "Indicative pricing",
            ru: "Ориентировочная стоимость",
        }),
        title: t("calculator.embed.title", {
            ka: "სერვისების კალკულატორი და კონფიგურატორი",
            en: "Service calculator and configurator",
            ru: "Калькулятор и конфигуратор услуг",
        }),
        description: t("calculator.embed.description", {
            ka: "აირჩიეთ სერვისი და პარამეტრები. სისტემა ავტომატურად შემოგთავაზებთ თავსებად მოწყობილობებს, მასალებსა და სამუშაოებს.",
            en: "Choose a service and its parameters. Compatible equipment, materials and labor are recommended automatically.",
            ru: "Выберите услугу и параметры. Совместимое оборудование, материалы и работы будут предложены автоматически.",
        }),
        service: t("calculator.form.service", {
            ka: "მომსახურების ტიპი",
            en: "Service type",
            ru: "Тип услуги",
        }),
        package: t("calculator.form.package", {
            ka: "მომსახურების პაკეტი",
            en: "Service package",
            ru: "Пакет услуг",
        }),
        recommended: t("calculator.form.recommended", {
            ka: "რეკომენდებული",
            en: "Recommended",
            ru: "Рекомендуем",
        }),
        required: t("calculator.component.required", {
            ka: "აუცილებელი",
            en: "Required",
            ru: "Обязательно",
        }),
        optional: t("calculator.component.optional", {
            ka: "არჩევითი",
            en: "Optional",
            ru: "Опционально",
        }),
        componentsTitle: t("calculator.components.title", {
            ka: "თავსებადი კომპონენტები და სამუშაოები",
            en: "Compatible components and labor",
            ru: "Совместимые компоненты и работы",
        }),
        componentsDescription: t("calculator.components.description", {
            ka: "რეკომენდაციები იცვლება რაოდენობის, ტექნოლოგიისა და არჩეული მახასიათებლების მიხედვით.",
            en: "Recommendations change according to quantity, technology and selected specifications.",
            ru: "Рекомендации меняются в зависимости от количества, технологии и характеристик.",
        }),
        coreComponentsTitle: t("calculator.components.coreTitle", {
            ka: "ძირითადი თავსებადი კომპონენტები",
            en: "Core compatible equipment & materials",
            ru: "Основные совместимые компоненты",
        }),
        recommendedAddonsTitle: t("calculator.components.addonsTitle", {
            ka: "რეკომენდებული დამატებითი პროდუქტები",
            en: "Recommended complementary accessories",
            ru: "Рекомендуемые сопутствующие товары",
        }),
        recommendedAddonsNote: t("calculator.components.addonsNote", {
            ka: "კაბელისა და მოწყობილობის შესაბამისი კონექტორები, აქსესუარები და დამატებითი დაცვა — შეგიძლიათ ჩართოთ ან გამორთოთ.",
            en: "Matched connectors, accessories and protection matched to your chosen cabling and hardware.",
            ru: "Совместимые разъёмы, аксессуары и защита для выбранных кабелей и оборудования.",
        }),
        compatTitle: t("calculator.compat.title", {
            ka: "თავსებადობის ავტომატური შემოწმება",
            en: "Automated compatibility checks",
            ru: "Автоматическая проверка совместимости",
        }),
        quantity: t("calculator.components.quantity", {
            ka: "რაოდენობა",
            en: "Quantity",
            ru: "Количество",
        }),
        servicePrice: t("calculator.summary.service", {
            ka: "მომსახურების საფასური",
            en: "Service price",
            ru: "Стоимость услуги",
        }),
        componentPrice: t("calculator.summary.components", {
            ka: "კომპონენტების საფასური",
            en: "Component cost",
            ru: "Стоимость компонентов",
        }),
        laborPrice: t("calculator.summary.labor", {
            ka: "ფიქსირებული სამუშაოს საფასური",
            en: "Fixed labor fee",
            ru: "Фиксированная стоимость работ",
        }),
        subtotal: t("calculator.summary.subtotal", {
            ka: "ჯამი ფასდაკლებამდე",
            en: "Subtotal before discount",
            ru: "Сумма до скидки",
        }),
        discount: t("calculator.summary.discount", {
            ka: "ფასდაკლება",
            en: "Discount",
            ru: "Скидка",
        }),
        total: t("calculator.summary.total", {
            ka: "საორიენტაციო სრული ღირებულება",
            en: "Indicative total",
            ru: "Ориентировочная итоговая стоимость",
        }),
        monthly: t("calculator.summary.monthly", {
            ka: "ყოველთვიური მომსახურება",
            en: "Monthly service",
            ru: "Ежемесячное обслуживание",
        }),
        configuration: t("calculator.summary.configuration", {
            ka: "არჩეული კონფიგურაცია",
            en: "Selected configuration",
            ru: "Выбранная конфигурация",
        }),
        exactQuote: t("calculator.actions.contact", {
            ka: "ზუსტი შეთავაზების მოთხოვნა",
            en: "Request an exact quote",
            ru: "Запросить точное предложение",
        }),
        noComponents: t("calculator.components.empty", {
            ka: "ამ არჩევანისთვის თავსებადი კომპონენტი ჯერ არ არის დამატებული.",
            en: "No compatible components are configured for this selection yet.",
            ru: "Для этого выбора пока не настроены совместимые компоненты.",
        }),
        steps: [
            t("calculator.steps.service", {
                ka: "სერვისი",
                en: "Service",
                ru: "Услуга",
            }),
            t("calculator.steps.parameters", {
                ka: "პარამეტრები",
                en: "Parameters",
                ru: "Параметры",
            }),
            t("calculator.steps.configuration", {
                ka: "კონფიგურაცია და ფასი",
                en: "Configuration and price",
                ru: "Конфигурация и цена",
            }),
        ],
        reset: t("calculator.actions.reset", {
            ka: "არჩევანის გასუფთავება",
            en: "Reset selection",
            ru: "Сбросить выбор",
        }),
        pricingNote: t("calculator.price.note", {
            ka: "თანხა ავტომატურად იცვლება არჩეული პარამეტრებისა და რაოდენობების მიხედვით.",
            en: "The amount updates automatically with the selected parameters and quantities.",
            ru: "Сумма автоматически меняется в зависимости от параметров и количества.",
        }),
        oneTime: t("calculator.price.oneTime", {
            ka: "ერთჯერადი",
            en: "one-time",
            ru: "разово",
        }),
        perMonth: t("calculator.price.perMonth", {
            ka: "თვეში",
            en: "per month",
            ru: "в месяц",
        }),
    };

    if (!profile) return null;

    const priceOnRequest = t("calculator.price.onRequest", { ka: "ფასი დასაზუსტებელია", en: "Price on request", ru: "Цена по запросу" });
    const chooseDevices = t("calculator.intercom.choose", { ka: "შესაბამისი მოწყობილობების შერჩევა", en: "Choose matching devices", ru: "Подобрать устройства" });
    const updateField = (
        key: string,
        nextValue: string | number | boolean,
    ) => {
        setValuesByService((current) => {
            const next = { ...values, ...current[profile.slug], [key]: nextValue };
            return {
                ...current,
                [profile.slug]: profile.intercomCatalog
                    ? intercomValues(profile.intercomCatalog, next)
                    : profile.barrierCatalog
                      ? barrierValues(profile.barrierCatalog, next)
                      : next,
            };
        });
        if (profile.intercomCatalog && ["apartments", "doors"].includes(key)) {
            setConfirmedScopes((current) => ({ ...current, [profile.slug]: false }));
        }
    };

    const selectionFor = (item: CompatibleCalculatorComponent) => {
        const override = selections[item.component.key];

        return {
            selected: item.component.required
                ? true
                : override?.selected ?? item.component.recommended,
            quantity: clampComponentQuantity(
                item.component,
                item.component.quantityLocked ? item.quantity : override?.quantity ?? item.quantity,
            ),
        };
    };

    const updateSelection = (
        item: CompatibleCalculatorComponent,
        update: Partial<CalculatorSelection>,
    ) => {
        setSelectionsByService((current) => {
            const serviceSelections = current[profile.slug] ?? {};
            const previous = serviceSelections[item.component.key];
            const selected = item.component.required
                ? true
                : (update.selected ??
                  previous?.selected ??
                  item.component.recommended);

            return {
                ...current,
                [profile.slug]: {
                    ...serviceSelections,
                    [item.component.key]: {
                        selected,
                        quantity: clampComponentQuantity(
                            item.component,
                            update.quantity ?? previous?.quantity ?? item.quantity,
                        ),
                    },
                },
            };
        });
    };

    const selectedComponents = compatibleComponents.filter(
        (item) => selectionFor(item).selected,
    );
    const requiredComponents = compatibleComponents.filter(
        (item) => item.component.required,
    );
    const recommendedAddonComponents = compatibleComponents.filter(
        (item) => !item.component.required,
    );
    const renderComponentCard = (item: CompatibleCalculatorComponent) => {
        const { component } = item;
        const selection = selectionFor(item);
        const technicalSpecs = technicalSpecsSummary(
            component.technicalSpecs,
            locale,
        );

        return (
            <article
                className={`rounded-2xl border p-4 ${
                    selection.selected
                        ? "border-primary/40 bg-primary/5"
                        : "border-outline-variant/20 bg-surface-container-low/50"
                }`}
                key={component.key}
                data-component-key={component.key}
            >
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <label className="flex min-w-0 cursor-pointer items-start gap-3">
                        <input
                            checked={selection.selected}
                            className="mt-1 size-5 accent-primary"
                            disabled={component.required}
                            onChange={(event) =>
                                updateSelection(item, {
                                    selected: event.target.checked,
                                })
                            }
                            type="checkbox"
                        />
                        <span className="min-w-0">
                            <span className="flex flex-wrap items-center gap-2">
                                <span className="font-semibold text-on-surface">
                                    {component.title}
                                </span>
                                <span className="rounded-full bg-surface-container-high px-2 py-1 text-[11px] text-on-surface-variant">
                                    {componentCategoryLabel(
                                        component.category,
                                        locale,
                                    )}
                                </span>
                                {component.required ? (
                                    <span className="rounded-full bg-error/10 px-2 py-1 text-[11px] text-error">
                                        {copy.required}
                                    </span>
                                ) : component.recommended ? (
                                    <span className="rounded-full bg-secondary/10 px-2 py-1 text-[11px] text-secondary">
                                        {copy.recommended}
                                    </span>
                                ) : (
                                    <span className="rounded-full bg-surface-container-high px-2 py-1 text-[11px] text-on-surface-variant">
                                        {copy.optional}
                                    </span>
                                )}
                            </span>
                            {component.description ? (
                                <span className="mt-1 block text-sm leading-5 text-on-surface-variant">
                                    {component.description}
                                </span>
                            ) : null}
                            {component.catalogName || component.brand || component.model ? (
                                <span className="mt-1 block text-xs font-medium text-on-surface-variant">
                                    {[component.catalogName, component.brand, component.model]
                                        .filter(Boolean)
                                        .join(" · ")}
                                </span>
                            ) : null}
                            {technicalSpecs.length > 0 ? (
                                <span className="mt-2 flex flex-wrap gap-1.5">
                                    {technicalSpecs.map((spec) => (
                                        <span
                                            className="rounded-full bg-primary/10 px-2 py-1 text-[11px] font-medium text-primary"
                                            key={spec}
                                        >
                                            {spec}
                                        </span>
                                    ))}
                                </span>
                            ) : null}
                            <span className="mt-2 block text-sm font-medium text-primary">
                                {component.priceOnRequest ? priceOnRequest : money(
                                    component.unitPrice,
                                    profile.currency,
                                    locale,
                                )}
                            </span>
                        </span>
                    </label>

                    <label className="grid w-full shrink-0 gap-1 text-xs text-on-surface-variant sm:w-28">
                        <span>{copy.quantity}</span>
                        <input
                            className="min-h-11 rounded-xl border border-outline-variant/30 bg-surface px-3 text-on-surface outline-none focus:border-primary disabled:opacity-50"
                            disabled={!selection.selected || component.quantityLocked}
                            min={Math.max(
                                component.required ? 1 : 0,
                                component.minimumQuantity,
                            )}
                            max={
                                component.maximumQuantity ?? undefined
                            }
                            onChange={(event) =>
                                updateSelection(item, {
                                    quantity: clampComponentQuantity(
                                        component,
                                        Number(event.target.value) || 0,
                                    ),
                                })
                            }
                            step="1"
                            type="number"
                            value={selection.quantity}
                        />
                    </label>
                </div>
            </article>
        );
    };
    const hasUnpriced = selectedComponents.some((item) => item.component.priceOnRequest);
    const totalLabel = hasUnpriced ? t("calculator.price.knownSubtotal", { ka: "დაფასებული ნაწილის ჯამი", en: "Priced items subtotal", ru: "Сумма позиций с ценой" }) : copy.total;
    const resetCurrentService = () => {
        setConfirmedScopes((current) => ({ ...current, [profile.slug]: false }));
        setValuesByService((current) => ({
            ...current,
            [profile.slug]: initialCalculatorValues(profile),
        }));
        setProjectSizes((current) => ({
            ...current,
            [profile.slug]: profile.projectSize.options[0]?.value ?? "",
        }));
        setPropertyTypes((current) => ({
            ...current,
            [profile.slug]: profile.propertyType.options[0]?.value ?? "",
        }));
        setPackages((current) => ({
            ...current,
            [profile.slug]:
                profile.packages.find((item) => item.recommended)?.key ??
                profile.packages[0]?.key ??
                "",
        }));
        setSelectionsByService((current) => ({
            ...current,
            [profile.slug]: {},
        }));
    };
    const optionPriceLabel = (option: CalculatorOption) => {
        const labels = [];

        if (option.oneTimePrice > 0) {
            labels.push(money(option.oneTimePrice, profile.currency, locale));
        }
        if (option.monthlyPrice > 0) {
            labels.push(
                `${money(option.monthlyPrice, profile.currency, locale)} / ${copy.perMonth}`,
            );
        }

        return labels.length ? ` · +${labels.join(" + ")}` : "";
    };
    const requestExactQuote = () => {
        const componentSummary = selectedComponents
            .map((item) => {
                const selection = selectionFor(item);
                return `${item.component.title} × ${selection.quantity}`;
            })
            .join("; ");
        const estimateSummary = estimate.lines
            .map((line) => `${line.label}: ${line.detail || money(line.oneTime, profile.currency, locale)}`)
            .join("; ");
        const total = hasUnpriced ? `${priceOnRequest} (${totalLabel}: ${money(totals.total, profile.currency, locale)})` : money(totals.total, profile.currency, locale);
        const message = t("calculator.quote.prefill", {
            ka: `მსურს ზუსტი შეთავაზება არჩეულ კონფიგურაციაზე. საორიენტაციო ჯამი: ${total}.`,
            en: `I would like an exact quote for this configuration. Indicative total: ${total}.`,
            ru: `Мне нужно точное предложение по выбранной конфигурации. Ориентировочная сумма: ${total}.`,
        });
        const detail: ConsultationPrefill = {
            serviceSlug: profile.slug,
            message,
            details: [
                {
                    key: "calculator_estimate",
                    label: copy.total,
                    type: "calculator",
                    value: total,
                },
                ...(estimateSummary
                    ? [{ key: "calculator_parameters", label: copy.configuration, type: "calculator", value: estimateSummary }]
                    : []),
                ...(componentSummary
                    ? [{ key: "calculator_components", label: copy.componentsTitle, type: "calculator", value: componentSummary }]
                    : []),
                ...(storageResult
                    ? [{
                        key: "calculator_storage",
                        label: t("calculator.cctv.required", { ka: "საჭირო HDD მარაგით", en: "Required HDD with reserve", ru: "Требуемый HDD с резервом" }),
                        type: "calculator",
                        value: `${storageResult.requiredTb} TB (${storageResult.diskCount} × ${storageResult.recommendedDiskTb ?? 8} TB, ${storageResult.bitrateMbpsPerCamera} Mbps/cam)`,
                    }]
                    : []),
                ...(upsResult && upsResult.runtimeHours > 0
                    ? [{
                        key: "calculator_ups",
                        label: t("calculator.cctv.upsCriteria", { ka: "UPS კრიტერიუმები", en: "UPS criteria", ru: "Критерии UPS" }),
                        type: "calculator",
                        value: `${upsResult.runtimeHours}h · ${upsResult.acLoadWatts}W / min ${upsResult.upsMinVa}VA · ${upsResult.batteryConfigLabel}`,
                    }]
                    : []),
            ],
        };

        trackEvent("customize_product", {
            service_slug: profile.slug,
            value: totals.total,
            currency: profile.currency,
        });
        window.dispatchEvent(
            new CustomEvent<ConsultationPrefill>(CONSULTATION_OPEN_EVENT, { detail }),
        );
    };

    return (
        <section className="pt-unit-xl">
            <div className="overflow-x-clip rounded-3xl border border-outline-variant/20 bg-surface-container/70 shadow-[0_24px_80px_rgba(15,23,42,0.08)]">
                <header className="border-b border-outline-variant/20 bg-primary/5 px-5 py-7 sm:px-8 sm:py-9">
                    <div className="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-primary">
                        <Icon name="calculate" />
                        {copy.eyebrow}
                    </div>
                    <h2 className="mt-4 max-w-4xl text-2xl font-semibold leading-tight text-on-surface sm:text-3xl">
                        {copy.title}
                    </h2>
                    <p className="mt-3 max-w-4xl text-sm leading-6 text-on-surface-variant sm:text-base">
                        {copy.description}
                    </p>
                    <ol className="mt-6 grid gap-3 sm:grid-cols-3" aria-label={copy.title}>
                        {copy.steps.map((step, index) => (
                            <li
                                className="flex items-center gap-3 rounded-xl border border-primary/15 bg-surface/70 px-4 py-3 text-sm font-medium text-on-surface"
                                key={step}
                            >
                                <span className="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-on-primary">
                                    {index + 1}
                                </span>
                                {step}
                            </li>
                        ))}
                    </ol>
                </header>

                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-8 p-4 sm:p-8 xl:grid-cols-[minmax(0,1fr)_minmax(17rem,0.6fr)] xl:items-start">
                    <div className="space-y-8">
                        <section className="space-y-7 rounded-2xl border border-outline-variant/20 bg-surface p-5 sm:p-6">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                <label className="grid flex-1 gap-2 text-sm text-on-surface-variant">
                                    <span>{copy.service}</span>
                                <select
                                    className="min-h-14 rounded-xl border border-outline-variant/30 bg-surface-container-low px-4 text-base font-semibold text-on-surface outline-none focus:border-primary"
                                    onChange={(event) => setServiceSlug(event.target.value)}
                                    value={profile.slug}
                                >
                                    {profiles.map((item) => (
                                        <option key={item.slug} value={item.slug}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                                </label>
                                <button
                                    className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-outline-variant/30 px-4 text-sm font-semibold text-on-surface-variant transition hover:border-primary hover:text-primary"
                                    onClick={resetCurrentService}
                                    type="button"
                                >
                                    <Icon name="restart_alt" />
                                    {copy.reset}
                                </button>
                            </div>

                            {profile.description ? (
                                <p className="rounded-xl border border-outline-variant/20 bg-surface-container-low px-4 py-3 text-sm leading-6 text-on-surface-variant">
                                    {profile.description}
                                </p>
                            ) : null}

                            <div className="grid gap-5 sm:grid-cols-2">
                                <SelectControl
                                    label={profile.projectSize.label}
                                    onChange={(value) =>
                                        setProjectSizes((current) => ({
                                            ...current,
                                            [profile.slug]: value,
                                        }))
                                    }
                                    options={profile.projectSize.options}
                                    priceLabel={optionPriceLabel}
                                    value={projectSize}
                                />
                                <SelectControl
                                    label={profile.propertyType.label}
                                    onChange={(value) =>
                                        setPropertyTypes((current) => ({
                                            ...current,
                                            [profile.slug]: value,
                                        }))
                                    }
                                    options={profile.propertyType.options}
                                    priceLabel={optionPriceLabel}
                                    value={propertyType}
                                />
                            </div>

                            {storageResult ? (
                                <div className="space-y-4">
                                    <div className="rounded-2xl border border-primary/20 bg-primary/5 p-4" aria-live="polite" data-testid="cctv-storage-result">
                                        <p className="font-semibold text-on-surface">
                                            {t("calculator.cctv.storage", { ka: "HDD არქივის ზუსტი გამოთვლა", en: "HDD archive calculation", ru: "Расчёт HDD-архива" })}
                                        </p>
                                        <div className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                                            <p>{t("calculator.cctv.bitrate", { ka: "ბიტრეიტი / კამერა", en: "Bitrate / camera", ru: "Битрейт / камера" })}: <strong>{storageResult.bitrateMbpsPerCamera} Mbps</strong></p>
                                            <p>{t("calculator.cctv.effectiveHours", { ka: "ეფექტური ჩაწერა", en: "Effective recording", ru: "Эффективная запись" })}: <strong>{storageResult.recordingHoursEquivalent} h/day</strong></p>
                                            <p>{t("calculator.cctv.raw", { ka: "ვიდეოს სუფთა მოცულობა", en: "Raw video volume", ru: "Чистый объём видео" })}: <strong>{storageResult.rawTb} TB</strong></p>
                                            <p>{t("calculator.cctv.required", { ka: "საჭირო HDD მარაგით", en: "Required HDD with reserve", ru: "Требуемый HDD с резервом" })}: <strong>{storageResult.requiredTb} TB</strong></p>
                                            <p>{t("calculator.cctv.hddPlan", { ka: "რეკომენდებული დისკები", en: "Recommended HDDs", ru: "Рекомендуемые HDD" })}: <strong>{storageResult.diskCount} × {storageResult.recommendedDiskTb ?? 8} TB {storageResult.raid !== "none" ? `(${storageResult.raid.toUpperCase()})` : ""}</strong></p>
                                            <p>{t("calculator.cctv.sataBays", { ka: "მინ. SATA ბეი ჩამწერში", en: "Min recorder SATA bays", ru: "Мин. отсеков SATA" })}: <strong>{storageResult.minSataBays} bay</strong></p>
                                        </div>
                                        <p className="mt-3 text-xs leading-5 text-on-surface-variant">
                                            {t("calculator.cctv.note", { ka: "თუ კამერის რეალური Mbps იცით, მიუთითეთ — ეს ყველაზე ზუსტ შედეგს იძლევა. 0-ის შემთხვევაში ბიტრეიტი ითვლება MP, FPS და კოდეკით.", en: "Enter the camera's actual Mbps for maximum accuracy. When set to 0, bitrate is estimated from MP, FPS and codec.", ru: "Для максимальной точности укажите фактический Mbps камеры. При значении 0 битрейт оценивается по MP, FPS и кодеку." })}
                                        </p>
                                    </div>

                                    {upsResult ? (
                                        <div className="rounded-2xl border border-secondary/25 bg-secondary/5 p-4" aria-live="polite" data-testid="cctv-ups-result">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="font-semibold text-on-surface">
                                                    {t("calculator.cctv.upsTitle", { ka: "UPS და ავტონომიური კვების კრიტერიუმები", en: "UPS & backup power sizing", ru: "Расчёт UPS и резервного питания" })}
                                                </p>
                                                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${upsResult.requiresExternalBattery ? "bg-amber-500/15 text-amber-700 dark:text-amber-300" : "bg-primary/10 text-primary"}`}>
                                                    {upsResult.classLabel[locale === "en" || locale === "ru" ? locale : "ka"]}
                                                </span>
                                            </div>
                                            <div className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                                                <p>{t("calculator.cctv.acLoad", { ka: "AC დატვირთვა", en: "AC load", ru: "Нагрузка AC" })}: <strong>{upsResult.acLoadWatts} W</strong></p>
                                                <p>{t("calculator.cctv.minUps", { ka: "UPS მინიმუმი", en: "Min UPS rating", ru: "Мин. мощность UPS" })}: <strong>{upsResult.upsMinOutputWatts} W / {upsResult.upsMinVa} VA</strong></p>
                                                {upsResult.runtimeHours > 0 ? (
                                                    <>
                                                        <p>{t("calculator.cctv.batteryEnergy", { ka: "ბატარეის ენერგია (Wh)", en: "Required battery energy", ru: "Энергия АКБ (Wh)" })}: <strong>{upsResult.batteryNominalWh} Wh ({upsResult.batteryAh12v} Ah @ 12V)</strong></p>
                                                        <p>{t("calculator.cctv.batteryConfig", { ka: "რეკომენდებული ბატარეა", en: "Recommended battery", ru: "Рекомендуемая АКБ" })}: <strong>{upsResult.batteryConfigLabel}</strong></p>
                                                    </>
                                                ) : null}
                                            </div>
                                            <p className="mt-3 text-xs leading-5 text-on-surface-variant">
                                                {upsResult.explanation[locale === "en" || locale === "ru" ? locale : "ka"]}
                                            </p>
                                        </div>
                                    ) : null}

                                    {cctvCompatibility.length > 0 ? (
                                        <div className="rounded-2xl border border-outline-variant/25 bg-surface-container-low/60 p-4" aria-live="polite" data-testid="cctv-compatibility-checks">
                                            <p className="font-semibold text-on-surface">
                                                {t("calculator.cctv.compatTitle", { ka: "თავსებადობის ავტომატური შემოწმება", en: "Automated compatibility checks", ru: "Автоматическая проверка совместимости" })}
                                            </p>
                                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                                {cctvCompatibility.map((check) => {
                                                    const lang = locale === "en" || locale === "ru" ? locale : "ka";
                                                    const badgeClass =
                                                        check.status === "pass"
                                                            ? "bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                                                            : check.status === "warn"
                                                              ? "bg-amber-500/15 text-amber-700 dark:text-amber-300"
                                                              : "bg-error/15 text-error";
                                                    return (
                                                        <div
                                                            className="flex items-start justify-between gap-2 rounded-xl border border-outline-variant/20 bg-surface px-3 py-2 text-xs"
                                                            key={check.key}
                                                        >
                                                            <div className="min-w-0">
                                                                <p className="font-semibold text-on-surface">{check.label[lang]}</p>
                                                                <p className="mt-0.5 text-on-surface-variant">{check.detail[lang]}</p>
                                                            </div>
                                                            <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${badgeClass}`}>
                                                                {check.status}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                            {compatibleRecorders.length > 0 ? (
                                                <div className="mt-3 border-t border-outline-variant/20 pt-3">
                                                    <p className="text-xs font-medium text-on-surface-variant">
                                                        {t("calculator.cctv.matchingRecorders", { ka: "თავსებადი ჩამწერები არჩეულ კამერებზე", en: "Compatible recorders for selected cameras", ru: "Совместимые регистраторы для выбранных камер" })}:
                                                    </p>
                                                    <div className="mt-1.5 flex flex-wrap gap-1.5">
                                                        {compatibleRecorders.map(({ component, quantity }) => (
                                                            <span
                                                                className="rounded-full border border-primary/25 bg-primary/10 px-2.5 py-0.5 text-[11px] font-medium text-primary"
                                                                key={component.key}
                                                            >
                                                                {quantity > 1 ? `${quantity}× ` : ""}
                                                                {component.title}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </div>
                                            ) : null}
                                        </div>
                                    ) : null}
                                </div>
                            ) : null}

                            {hasAutomaticCableEstimate ? (
                                <div className="rounded-2xl border border-primary/20 bg-primary/5 p-4" aria-live="polite" data-testid="cable-estimate-result">
                                    <p className="font-semibold text-on-surface">
                                        {t("calculator.cabling.estimate", { ka: "კაბელის მიახლოებითი დათვლა", en: "Estimated cable calculation", ru: "Ориентировочный расчёт кабеля" })}
                                    </p>
                                    <div className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                                        <p>{t("calculator.cabling.averageRun", { ka: "საშუალო მარშრუტი / წერტილი", en: "Average route / point", ru: "Средняя трасса / точка" })}: <strong>{String(values.estimated_average_run_m ?? 0)} m</strong></p>
                                        <p>{t("calculator.cabling.total", { ka: "კაბელი 12% რეზერვით", en: "Cable with 12% reserve", ru: "Кабель с запасом 12%" })}: <strong>{String(values.estimated_cable_meters ?? 0)} m</strong></p>
                                    </div>
                                    <p className="mt-3 text-xs leading-5 text-on-surface-variant">
                                        {t("calculator.cabling.note", { ka: "შეფასება ეფუძნება ფართობსა და წერტილების რაოდენობას. რეალური მეტრაჟი ზუსტდება გეგმაზე ან ადგილზე გაზომვით.", en: "The estimate uses property area and point count. Final length requires a plan or on-site measurement.", ru: "Расчёт основан на площади и количестве точек. Точный метраж определяется по плану или замером на объекте." })}
                                    </p>
                                </div>
                            ) : null}

                            <div className="grid gap-5 sm:grid-cols-2">
                                {profile.fields.filter((field) => configurationReady || ["apartments", "doors"].includes(field.key)).map((field) => (
                                    <div
                                        className={
                                            field.type === "textarea"
                                                ? "sm:col-span-2"
                                                : ""
                                        }
                                        key={field.key}
                                    >
                                        <DynamicField
                                            disabled={field.key === "cable_meters" && values.cable_estimation_mode === "auto"}
                                            field={
                                                profile.intercomCatalog
                                                    ? intercomField(profile.intercomCatalog, field, values)
                                                    : profile.barrierCatalog
                                                      ? barrierField(profile.barrierCatalog, field, values)
                                                      : field
                                            }
                                            onChange={(value) =>
                                                updateField(field.key, value)
                                            }
                                            value={values[field.key] ?? ""}
                                        />
                                    </div>
                                ))}
                            </div>

                            {profile.intercomCatalog && !configurationReady ? (
                                <button className="min-h-12 rounded-xl bg-primary px-5 font-semibold text-on-primary" type="button" onClick={() => setConfirmedScopes((current) => ({ ...current, [profile.slug]: true }))}>{chooseDevices}</button>
                            ) : null}
                            {profile.intercomCatalog && configurationReady ? (
                                <p className="rounded-xl bg-primary/5 p-4 text-sm" data-testid="intercom-capacity">
                                    {t("calculator.intercom.capacity", {
                                        ka: `${values.monitor_count} მონიტორი · ${values.doors} პანელი · ${values.switch_count} PoE სვიჩი. PoE ბიუჯეტი: ${values.poe_required_w}W / ${values.poe_available_w}W. აგრეგაცია: ${values.core_ports} პორტი. თითო საკეტის PSU ≥${values.lock_psu_a}A @12V.`,
                                        en: `${values.monitor_count} monitors · ${values.doors} panels · ${values.switch_count} PoE switches. PoE budget: ${values.poe_required_w}W / ${values.poe_available_w}W. Core: ${values.core_ports} ports. Lock PSU ≥${values.lock_psu_a}A @12V each.`,
                                        ru: `${values.monitor_count} мониторов · ${values.doors} панелей · ${values.switch_count} PoE-коммутаторов. Бюджет PoE: ${values.poe_required_w}Вт / ${values.poe_available_w}Вт. Агрегация: ${values.core_ports} портов. БП замка ≥${values.lock_psu_a}А @12В каждый.`,
                                    })}
                                </p>
                            ) : null}
                            {serviceCompatibility && serviceCompatibility.checks.length > 0 ? (
                                <div
                                    className="rounded-2xl border border-outline-variant/25 bg-surface-container-low/60 p-4"
                                    aria-live="polite"
                                    data-testid="service-compatibility-checks"
                                    data-compatibility-service={profile.slug}
                                >
                                    <p className="font-semibold text-on-surface">
                                        {copy.compatTitle}
                                    </p>
                                    {serviceCompatibility.metrics.length > 0 ? (
                                        <div className="mt-3 grid gap-2 sm:grid-cols-3">
                                            {serviceCompatibility.metrics.map((metric, index) => {
                                                const lang = locale === "en" || locale === "ru" ? locale : "ka";
                                                return (
                                                    <div
                                                        className="rounded-xl border border-outline-variant/20 bg-surface px-3 py-2 text-xs"
                                                        key={index}
                                                    >
                                                        <p className="text-on-surface-variant">{metric.label[lang]}</p>
                                                        <p className="mt-0.5 font-semibold text-on-surface">{metric.value}</p>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    ) : null}
                                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                        {serviceCompatibility.checks.map((check) => {
                                            const lang = locale === "en" || locale === "ru" ? locale : "ka";
                                            const badgeClass =
                                                check.status === "pass"
                                                    ? "bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                                                    : check.status === "warn"
                                                      ? "bg-amber-500/15 text-amber-700 dark:text-amber-300"
                                                      : "bg-error/15 text-error";
                                            return (
                                                <div
                                                    className="flex items-start justify-between gap-2 rounded-xl border border-outline-variant/20 bg-surface px-3 py-2 text-xs"
                                                    key={check.key}
                                                >
                                                    <div className="min-w-0">
                                                        <p className="font-semibold text-on-surface">{check.label[lang]}</p>
                                                        <p className="mt-0.5 text-on-surface-variant">{check.detail[lang]}</p>
                                                    </div>
                                                    <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${badgeClass}`}>
                                                        {check.status}
                                                    </span>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            ) : null}
                            {profile.packages.length ? (
                                <fieldset>
                                    <legend className="mb-3 text-lg font-semibold text-on-surface">
                                        {copy.package}
                                    </legend>
                                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                        {profile.packages.map((item) => (
                                            <label
                                                className="flex cursor-pointer items-start gap-3 rounded-xl border border-outline-variant/30 bg-surface-container-low/60 p-4 has-[:checked]:border-primary has-[:checked]:bg-primary/10"
                                                key={item.key}
                                            >
                                                <input
                                                    checked={packageKey === item.key}
                                                    className="mt-1 size-5 accent-primary"
                                                    name="service-calculator-package"
                                                    onChange={() =>
                                                        setPackages((current) => ({
                                                            ...current,
                                                            [profile.slug]: item.key,
                                                        }))
                                                    }
                                                    type="radio"
                                                />
                                                <span className="min-w-0">
                                                    <span className="flex flex-wrap items-center gap-2 font-medium text-on-surface">
                                                        {item.title}
                                                        {item.recommended ? (
                                                            <span className="rounded bg-secondary/15 px-2 py-1 text-xs text-secondary">
                                                                {copy.recommended}
                                                            </span>
                                                        ) : null}
                                                    </span>
                                                    {item.description ? (
                                                        <span className="mt-1 block text-sm leading-5 text-on-surface-variant">
                                                            {item.description}
                                                        </span>
                                                    ) : null}
                                                    {item.oneTimePrice > 0 || item.monthlyPrice > 0 ? (
                                                        <span className="mt-2 flex flex-wrap gap-2 text-xs font-semibold text-primary">
                                                            {item.oneTimePrice > 0 ? (
                                                                <span className="rounded-full bg-primary/10 px-2.5 py-1">
                                                                    +{money(item.oneTimePrice, profile.currency, locale)} · {copy.oneTime}
                                                                </span>
                                                            ) : null}
                                                            {item.monthlyPrice > 0 ? (
                                                                <span className="rounded-full bg-secondary/10 px-2.5 py-1 text-secondary">
                                                                    +{money(item.monthlyPrice, profile.currency, locale)} · {copy.perMonth}
                                                                </span>
                                                            ) : null}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            ) : null}
                        </section>

                        {configurationReady ? <section className="rounded-2xl border border-outline-variant/20 bg-surface p-5 sm:p-6">
                            <div className="flex items-start gap-3">
                                <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-secondary/10 text-secondary">
                                    <Icon name="inventory_2" />
                                </span>
                                <div>
                                    <h3 className="text-xl font-semibold text-on-surface">
                                        {copy.componentsTitle}
                                    </h3>
                                    <p className="mt-1 text-sm leading-6 text-on-surface-variant">
                                        {copy.componentsDescription}
                                    </p>
                                </div>
                            </div>

                            {compatibleComponents.length ? (
                                <div className="mt-6 space-y-6">
                                    {requiredComponents.length ? (
                                        <div className="space-y-3" data-testid="required-components-list">
                                            <p className="text-xs font-semibold uppercase tracking-[0.14em] text-on-surface-variant">
                                                {copy.coreComponentsTitle} ({requiredComponents.length})
                                            </p>
                                            <div className="grid gap-3">
                                                {requiredComponents.map(renderComponentCard)}
                                            </div>
                                        </div>
                                    ) : null}

                                    {recommendedAddonComponents.length ? (
                                        <div
                                            className="space-y-3 border-t border-outline-variant/20 pt-5"
                                            data-testid="recommended-addons-list"
                                        >
                                            <div>
                                                <p className="text-sm font-semibold text-on-surface">
                                                    {copy.recommendedAddonsTitle} ({recommendedAddonComponents.length})
                                                </p>
                                                <p className="mt-0.5 text-xs leading-5 text-on-surface-variant">
                                                    {copy.recommendedAddonsNote}
                                                </p>
                                            </div>
                                            <div className="grid gap-3">
                                                {recommendedAddonComponents.map(renderComponentCard)}
                                            </div>
                                        </div>
                                    ) : null}
                                </div>
                            ) : (
                                <p className="mt-6 rounded-xl border border-dashed border-outline-variant/40 px-4 py-6 text-sm text-on-surface-variant">
                                    {copy.noComponents}
                                </p>
                            )}
                        </section> : null}
                    </div>

                    {configurationReady ? <aside className="rounded-2xl border border-outline-variant/20 bg-surface p-5 lg:sticky lg:top-28">
                        <div className="flex items-center justify-between gap-4">
                            <span className="text-sm text-on-surface-variant">
                                {totalLabel}
                            </span>
                            <Icon className="text-secondary" name="query_stats" />
                        </div>
                        <p className="mt-2 break-words text-4xl font-semibold text-on-surface">
                            {hasUnpriced && totals.total === 0 ? priceOnRequest : money(totals.total, profile.currency, locale)}
                        </p>
                        {hasUnpriced ? <p className="mt-2 text-sm text-on-surface-variant">{priceOnRequest}</p> : null}
                        <p className="mt-2 text-xs leading-5 text-on-surface-variant">
                            {copy.pricingNote}
                        </p>

                        <dl className="mt-6 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-3 border-t border-outline-variant/20 pt-5 text-sm">
                            <SummaryRow
                                label={copy.servicePrice}
                                value={money(
                                    totals.serviceSubtotal,
                                    profile.currency,
                                    locale,
                                )}
                            />
                            <SummaryRow
                                label={copy.componentPrice}
                                value={hasUnpriced ? priceOnRequest : money(
                                    totals.componentSubtotal,
                                    profile.currency,
                                    locale,
                                )}
                            />
                            {totals.laborSubtotal > 0 ? (
                                <SummaryRow
                                    label={copy.laborPrice}
                                    value={money(
                                        totals.laborSubtotal,
                                        profile.currency,
                                        locale,
                                    )}
                                />
                            ) : null}
                            <SummaryRow
                                bordered
                                label={hasUnpriced ? totalLabel : copy.subtotal}
                                value={money(
                                    totals.subtotalBeforeDiscount,
                                    profile.currency,
                                    locale,
                                )}
                            />
                            {totals.discountAmount > 0 ? (
                                <div className="flex items-center justify-between gap-4 rounded-xl bg-success/10 px-3 py-2 text-success">
                                    <dt>
                                        {copy.discount} {totals.discountPercentage}%
                                    </dt>
                                    <dd className="font-semibold">
                                        − {money(
                                            totals.discountAmount,
                                            profile.currency,
                                            locale,
                                        )}
                                    </dd>
                                </div>
                            ) : null}
                        </dl>

                        {totals.monthlyTotal > 0 ? (
                            <div className="mt-5 border-t border-outline-variant/20 pt-5">
                                <p className="text-sm text-on-surface-variant">
                                    {copy.monthly}
                                </p>
                                <p className="mt-1 text-2xl font-semibold text-secondary">
                                    {money(
                                        totals.monthlyTotal,
                                        profile.currency,
                                        locale,
                                    )}
                                </p>
                            </div>
                        ) : null}

                        {selectedComponents.length ? (
                            <div className="mt-6 border-t border-outline-variant/20 pt-5">
                                <p className="text-sm font-semibold text-on-surface">
                                    {copy.configuration}
                                </p>
                                <div className="mt-4 space-y-3">
                                    {selectedComponents.map((item) => {
                                        const selection = selectionFor(item);

                                        return (
                                            <div
                                                className="rounded-xl border border-outline-variant/20 bg-surface-container-low p-3"
                                                key={item.component.key}
                                            >
                                                <div className="flex items-start justify-between gap-3">
                                                    <div>
                                                        <p className="text-sm font-medium text-on-surface">
                                                            {item.component.title}
                                                        </p>
                                                        <p className="mt-1 text-xs text-on-surface-variant">
                                                            {selection.quantity} × {item.component.priceOnRequest ? priceOnRequest : money(
                                                                item.component
                                                                    .unitPrice,
                                                                profile.currency,
                                                                locale,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <p className="text-right text-xs font-semibold text-primary">
                                                        {item.component.priceOnRequest ? priceOnRequest : money(
                                                            item.component
                                                                .unitPrice *
                                                                selection.quantity,
                                                            profile.currency,
                                                            locale,
                                                        )}
                                                    </p>
                                                </div>
                                            </div>
                                        )
                                    })}
                                </div>
                            </div>
                        ) : null}

                        {profile.disclaimer ? (
                            <p className="mt-5 text-xs leading-5 text-on-surface-variant">
                                {profile.disclaimer}
                            </p>
                        ) : null}

                        <button
                            className="mt-6 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-on-primary hover:bg-primary/90"
                            onClick={requestExactQuote}
                            type="button"
                        >
                            <Icon name="mail" />
                            {copy.exactQuote}
                        </button>
                    </aside> : null}
                </div>
            </div>
        </section>
    );
}
