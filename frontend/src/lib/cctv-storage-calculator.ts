import type { CalculatorValues, CompatibleCalculatorComponent } from "./service-calculator";

export type CctvStorageResult = {
    bitrateMbpsPerCamera: number;
    recordingHoursEquivalent: number;
    rawTb: number;
    requiredTb: number;
    raid: "none" | "raid1" | "raid5";
    recommendedDiskTb: number | null;
    diskCount: number;
    minSataBays: number;
    disks8tbEquivalent: number;
    totalInstalledTb: number;
    usableInstalledTb: number;
};

export type CctvUpsTier =
    | "none"
    | "compact_line_interactive"
    | "standard_line_interactive"
    | "long_runtime_external_battery"
    | "online_rack_external_battery";

export type CctvUpsResult = {
    systemType: "ip" | "analog";
    runtimeHours: number;
    poeLoadWatts: number;
    poeBudgetWatts: number;
    acLoadWatts: number;
    upsMinOutputWatts: number;
    upsMinVa: number;
    recommendedUpsVa: number;
    recommendedUpsWatts: number;
    batteryNominalWh: number;
    batteryAh12v: number;
    batteryAh24v: number;
    batteryAh48v: number;
    recommendedBusVoltage: 12 | 24 | 48;
    batteryUnitAh: number;
    batteryUnits: number;
    bankNominalWh: number;
    estimatedBankRuntimeHours: number;
    internal1000vaRuntimeHours: number;
    internal2000vaRuntimeHours: number;
    tier: CctvUpsTier;
    requiresExternalBattery: boolean;
    batteryConfigLabel: string;
    classLabel: Record<"ka" | "en" | "ru", string>;
    explanation: Record<"ka" | "en" | "ru", string>;
};

export type CctvCompatibilityCheck = {
    key: string;
    status: "pass" | "warn" | "fail";
    label: Record<"ka" | "en" | "ru", string>;
    detail: Record<"ka" | "en" | "ru", string>;
};

const CODEC_FACTOR: Record<string, number> = {
    h264: 0.095,
    h265: 0.06,
    h265plus: 0.045,
};

const STANDARD_DISK_SIZES_TB = [1, 2, 4, 6, 8, 10, 12, 14, 16, 18, 20] as const;
const STANDARD_BATTERY_AH = [7, 9, 12, 18, 24, 33, 40, 45, 55, 65, 75, 100, 120, 150, 200] as const;
const STANDARD_UPS_VA = [600, 800, 1000, 1500, 2000, 3000, 5000, 6000, 10000] as const;

function bounded(value: unknown, min: number, max: number) {
    const numeric = Number(value);
    return Math.min(max, Math.max(min, Number.isFinite(numeric) ? numeric : min));
}

function round1(value: number) {
    return Math.round(value * 10) / 10;
}

function round2(value: number) {
    return Math.round(value * 100) / 100;
}

export function calculateCctvStorage(values: CalculatorValues): CctvStorageResult | null {
    const cameraCount = bounded(values.camera_count, 0, 256);
    if (cameraCount <= 0) return null;

    const megapixels = bounded(String(values.resolution ?? "4mp").replace(/[^\d.]/g, ""), 1, 64);
    const fps = bounded(values.recording_fps ?? 15, 1, 60);
    const codec = String(values.recording_codec ?? "h265").toLowerCase();
    const manualBitrate = bounded(values.video_bitrate_mbps ?? 0, 0, 128);
    const bitrateMbpsPerCamera = manualBitrate > 0
        ? manualBitrate
        : Math.max(0.4, megapixels * fps * (CODEC_FACTOR[codec] ?? CODEC_FACTOR.h265));
    const days = bounded(values.recording_days ?? 14, 1, 365);
    const mode = String(values.recording_mode ?? "continuous");
    const hours = mode === "continuous"
        ? 24
        : bounded(values.recording_hours_per_day ?? 12, 0, 24);
    const duty = mode === "motion"
        ? bounded(values.motion_recording_percent ?? 35, 0, 100) / 100
        : 1;
    const recordingHoursEquivalent = hours * duty;
    const reserve = bounded(values.storage_reserve_percent ?? 20, 0, 100) / 100;
    const rawTb = bitrateMbpsPerCamera * 1_000_000 / 8 * 3_600
        * recordingHoursEquivalent * days * cameraCount / 1_000_000_000_000;
    const requiredTb = Math.round(rawTb * (1 + reserve) * 1_000) / 1_000;

    const rawRaid = String(values.storage_raid ?? "none").toLowerCase();
    const raid: "none" | "raid1" | "raid5" =
        rawRaid === "raid1" || rawRaid === "raid5" ? rawRaid : "none";
    const maxHddTb = 8;
    const allowedSizes = STANDARD_DISK_SIZES_TB.filter((size) => size <= maxHddTb);

    let recommendedDiskTb: number | null = null;
    let diskCount = 0;
    let usableInstalledTb = 0;
    let disks8tbEquivalent = 0;

    if (requiredTb > 0) {
        if (raid === "raid1") {
            const pairSize = allowedSizes.find((size) => size >= requiredTb);
            if (pairSize !== undefined) {
                recommendedDiskTb = pairSize;
                diskCount = 2;
            } else {
                const pairs = Math.ceil(requiredTb / maxHddTb);
                recommendedDiskTb = maxHddTb;
                diskCount = pairs * 2;
            }
            usableInstalledTb = (diskCount / 2) * recommendedDiskTb;
            disks8tbEquivalent = 2 * Math.ceil(requiredTb / 8);
        } else if (raid === "raid5") {
            const threeSize = allowedSizes.find((size) => 2 * size >= requiredTb);
            if (threeSize !== undefined) {
                recommendedDiskTb = threeSize;
                diskCount = 3;
            } else {
                const dataDisks = Math.max(2, Math.ceil(requiredTb / maxHddTb));
                recommendedDiskTb = maxHddTb;
                diskCount = dataDisks + 1;
            }
            usableInstalledTb = (diskCount - 1) * recommendedDiskTb;
            disks8tbEquivalent = Math.max(3, Math.ceil(requiredTb / 8) + 1);
        } else {
            const single = allowedSizes.find((size) => size >= requiredTb);
            if (single !== undefined) {
                recommendedDiskTb = single;
                diskCount = 1;
            } else {
                recommendedDiskTb = maxHddTb;
                diskCount = Math.ceil(requiredTb / maxHddTb);
            }
            usableInstalledTb = diskCount * recommendedDiskTb;
            disks8tbEquivalent = Math.ceil(requiredTb / 8);
        }
    }

    return {
        bitrateMbpsPerCamera: round2(bitrateMbpsPerCamera),
        recordingHoursEquivalent: round2(recordingHoursEquivalent),
        rawTb: Math.round(rawTb * 1_000) / 1_000,
        requiredTb,
        raid,
        recommendedDiskTb,
        diskCount,
        minSataBays: Math.max(1, diskCount),
        disks8tbEquivalent,
        totalInstalledTb: round1((recommendedDiskTb ?? 0) * diskCount),
        usableInstalledTb: round1(usableInstalledTb),
    };
}

export function calculateCctvUps(values: CalculatorValues): CctvUpsResult | null {
    const cameraCount = bounded(values.camera_count, 0, 256);
    if (cameraCount <= 0) return null;

    const systemType: "ip" | "analog" =
        String(values.camera_technology ?? "ip").toLowerCase() === "analog" ? "analog" : "ip";
    const mp = bounded(String(values.resolution ?? "4mp").replace(/[^\d.]/g, ""), 1, 64);
    const runtimeHours = bounded(values.backup_runtime_hours ?? 0, 0, 48);

    const cameraWattsEach = systemType === "analog"
        ? (mp >= 8 ? 6.5 : mp >= 4 ? 5.5 : 4.5)
        : (mp >= 8 ? 10 : mp >= 4 ? 8 : 6);
    const recorderWatts = systemType === "analog"
        ? (cameraCount > 16 ? 30 : cameraCount > 8 ? 20 : 15)
        : (cameraCount > 16 ? 35 : cameraCount > 8 ? 25 : 18);
    const switchWatts = systemType === "analog" ? 0 : (cameraCount > 8 ? 15 : 8);
    const poeEfficiency = 0.88;
    const dcEfficiency = systemType === "analog" ? 0.85 : 1.0;

    const poeLoadWatts = systemType === "ip" ? cameraCount * cameraWattsEach : 0;
    const nonPoeWatts = systemType === "analog" ? cameraCount * cameraWattsEach : 0;
    const acLoadWatts = recorderWatts + switchWatts + nonPoeWatts / dcEfficiency + poeLoadWatts / poeEfficiency;
    const upsMinOutputWatts = acLoadWatts * 1.25;
    const powerFactor = 0.7;
    const upsMinVa = Math.ceil(upsMinOutputWatts / powerFactor);
    const inverter = 0.85;
    const dod = 0.80;
    const batteryNominalWh = runtimeHours > 0 ? (acLoadWatts * runtimeHours) / inverter / dod : 0;

    const internal1000vaRuntimeHours = acLoadWatts > 0 && acLoadWatts <= 600
        ? round2((108 * inverter * dod) / acLoadWatts)
        : 0;
    const internal2000vaRuntimeHours = acLoadWatts > 0 && acLoadWatts <= 1200
        ? round2((216 * inverter * dod) / acLoadWatts)
        : 0;

    if (runtimeHours <= 0) {
        return {
            systemType,
            runtimeHours: 0,
            poeLoadWatts: round2(poeLoadWatts),
            poeBudgetWatts: round1(poeLoadWatts * 1.25),
            acLoadWatts: round1(acLoadWatts),
            upsMinOutputWatts: round1(upsMinOutputWatts),
            upsMinVa,
            recommendedUpsVa: 0,
            recommendedUpsWatts: 0,
            batteryNominalWh: 0,
            batteryAh12v: 0,
            batteryAh24v: 0,
            batteryAh48v: 0,
            recommendedBusVoltage: 12,
            batteryUnitAh: 0,
            batteryUnits: 0,
            bankNominalWh: 0,
            estimatedBankRuntimeHours: 0,
            internal1000vaRuntimeHours,
            internal2000vaRuntimeHours,
            tier: "none",
            requiresExternalBattery: false,
            batteryConfigLabel: "—",
            classLabel: {
                ka: "UPS არ არის ჩართული (0 სთ)",
                en: "UPS not included (0 h)",
                ru: "UPS не выбран (0 ч)",
            },
            explanation: {
                ka: `სისტემის ჯამური AC დატვირთვაა ${round1(acLoadWatts)} W. უწყვეტი კვების ასარჩევად მიუთითეთ UPS ავტონომიის საათები (მაგ. 2 ან 4 სთ).`,
                en: `System AC load is ${round1(acLoadWatts)} W. Enter UPS backup hours (e.g. 2 or 4 h) to size your UPS and battery bank.`,
                ru: `Нагрузка системы ${round1(acLoadWatts)} Вт. Укажите часы автономии (например, 2 или 4 ч) для расчёта UPS.`,
            },
        };
    }

    let busVoltage: 12 | 24 | 48 = 12;
    let seriesCount = 1;
    if (batteryNominalWh > 3000) {
        busVoltage = 48;
        seriesCount = 4;
    } else if (batteryNominalWh > 1200) {
        busVoltage = 24;
        seriesCount = 2;
    }

    const requiredAhAtBus = batteryNominalWh / busVoltage;
    let unitAh: number | undefined = STANDARD_BATTERY_AH.find((ah) => ah >= requiredAhAtBus);
    let parallelStrings = 1;
    if (unitAh === undefined) {
        unitAh = 100;
        parallelStrings = Math.max(1, Math.ceil(requiredAhAtBus / unitAh));
    }
    const batteryUnits = seriesCount * parallelStrings;
    const bankNominalWh = busVoltage * unitAh * parallelStrings;
    const estimatedBankRuntimeHours = round2((bankNominalWh * inverter * dod) / acLoadWatts);

    let tier: CctvUpsTier;
    let requiresExternalBattery = false;
    let minTierVa = 1000;
    let batteryConfigLabel: string;
    let classLabel: Record<"ka" | "en" | "ru", string>;

    if (upsMinOutputWatts <= 480 && batteryNominalWh <= 108) {
        tier = "compact_line_interactive";
        minTierVa = 1000;
        batteryConfigLabel = "1 × 12V 9Ah (შიდა)";
        classLabel = {
            ka: "Line-Interactive UPS 1000VA / 600W (შიდა 12V 9Ah)",
            en: "Line-Interactive UPS 1000VA / 600W (internal 12V 9Ah)",
            ru: "Line-Interactive UPS 1000VA / 600W (встроенная 12V 9Ah)",
        };
    } else if (upsMinOutputWatts <= 1050 && batteryNominalWh <= 216) {
        tier = "standard_line_interactive";
        minTierVa = 2000;
        batteryConfigLabel = "2 × 12V 9Ah (შიდა)";
        classLabel = {
            ka: "Line-Interactive UPS 2000VA / 1200W (შიდა 2×12V 9Ah)",
            en: "Line-Interactive UPS 2000VA / 1200W (internal 2×12V 9Ah)",
            ru: "Line-Interactive UPS 2000VA / 1200W (2×12V 9Ah)",
        };
    } else if (upsMinOutputWatts <= 900 && batteryNominalWh <= 2400) {
        tier = "long_runtime_external_battery";
        requiresExternalBattery = true;
        minTierVa = 1000;
        batteryConfigLabel = `${batteryUnits} × 12V ${unitAh}Ah AGM / LiFePO4`;
        classLabel = {
            ka: "გრძელვადიანი Online UPS / Pure Sine ინვერტორი (1000VA) + გარე აკუმულატორი",
            en: "Long-Runtime Online UPS / Pure Sine Inverter (1000VA) + External Battery",
            ru: "Онлайн UPS / инвертор с чистым синусом (1000VA) + внешняя АКБ",
        };
    } else {
        tier = "online_rack_external_battery";
        requiresExternalBattery = true;
        minTierVa = 2000;
        batteryConfigLabel = `${batteryUnits} × 12V ${unitAh}Ah (${busVoltage}V ბანკი)`;
        classLabel = {
            ka: "Online Double-Conversion UPS (2000–3000VA+) + გარე აკუმულატორების ბანკი",
            en: "Online Double-Conversion UPS (2000–3000VA+) + External Battery Bank",
            ru: "Онлайн Double-Conversion UPS (2000–3000VA+) + блок внешних АКБ",
        };
    }

    const recommendedUpsVa = STANDARD_UPS_VA.find((va) => va >= Math.max(upsMinVa, minTierVa)) ?? upsMinVa;
    const recommendedUpsWatts = Math.ceil(recommendedUpsVa * powerFactor);
    const internalMin = Math.round(internal1000vaRuntimeHours * 60);

    const explanation: Record<"ka" | "en" | "ru", string> = requiresExternalBattery
        ? {
            ka: `სტანდარტული 1000VA შიდა-ბატარეიანი UPS ამ დატვირთვაზე (${round1(acLoadWatts)} W) გაძლებს მხოლოდ ~${internalMin} წუთს. ${runtimeHours} სთ ავტონომიისთვის საჭიროა გარე აკუმულატორიანი სისტემა (${batteryConfigLabel}, რეალური დრო ~${estimatedBankRuntimeHours} სთ).`,
            en: `A regular internal-battery 1000VA UPS only lasts ~${internalMin} min at ${round1(acLoadWatts)} W. For ${runtimeHours} h runtime, use a long-runtime external-battery UPS/inverter with ${batteryUnits} × 12V ${unitAh}Ah (~${estimatedBankRuntimeHours} h).`,
            ru: `Обычный 1000VA UPS со встроенной АКБ проработает лишь ~${internalMin} мин при ${round1(acLoadWatts)} Вт. Для ${runtimeHours} ч требуется внешний инвертор/UPS + ${batteryUnits} × 12V ${unitAh}Ah (~${estimatedBankRuntimeHours} ч).`,
        }
        : {
            ka: `სტანდარტული ${recommendedUpsVa}VA / ${recommendedUpsWatts}W UPS სრულად ყოფნის ${runtimeHours} საათიან ავტონომიას.`,
            en: `A standard ${recommendedUpsVa}VA / ${recommendedUpsWatts}W internal-battery UPS satisfies ${runtimeHours} h runtime.`,
            ru: `Стандартный UPS ${recommendedUpsVa}VA / ${recommendedUpsWatts}W полностью обеспечивает ${runtimeHours} ч автономии.`,
        };

    return {
        systemType,
        runtimeHours,
        poeLoadWatts: round2(poeLoadWatts),
        poeBudgetWatts: round1(poeLoadWatts * 1.25),
        acLoadWatts: round1(acLoadWatts),
        upsMinOutputWatts: round1(upsMinOutputWatts),
        upsMinVa,
        recommendedUpsVa,
        recommendedUpsWatts,
        batteryNominalWh: round1(batteryNominalWh),
        batteryAh12v: round1(batteryNominalWh / 12),
        batteryAh24v: round1(batteryNominalWh / 24),
        batteryAh48v: round1(batteryNominalWh / 48),
        recommendedBusVoltage: busVoltage,
        batteryUnitAh: unitAh,
        batteryUnits,
        bankNominalWh: round1(bankNominalWh),
        estimatedBankRuntimeHours,
        internal1000vaRuntimeHours,
        internal2000vaRuntimeHours,
        tier,
        requiresExternalBattery,
        batteryConfigLabel,
        classLabel,
        explanation,
    };
}

export function evaluateCctvPublicCompatibility(
    values: CalculatorValues,
    storage: CctvStorageResult,
    ups: CctvUpsResult,
    compatibleComponents: CompatibleCalculatorComponent[],
    selections: Record<string, { selected: boolean }> = {},
): CctvCompatibilityCheck[] {
    const cameraCount = bounded(values.camera_count, 0, 256);
    const mp = bounded(String(values.resolution ?? "4mp").replace(/[^\d.]/g, ""), 1, 64);
    const codec = String(values.recording_codec ?? "h265").toUpperCase();
    const systemType = ups.systemType;

    const camera = compatibleComponents.find((c) => c.component.category === "camera");
    const recorder = compatibleComponents.find((c) => c.component.category === "recorder");
    const network = compatibleComponents.find((c) => c.component.category === "network");
    const powerItems = compatibleComponents.filter((c) => c.component.category === "power");
    const connectorKey = systemType === "ip" ? "cctv-rj45-connectors" : "cctv-bnc-dc-connectors";
    const connectorItem = compatibleComponents.find((c) => c.component.key === connectorKey);
    const connectorSelected = Boolean(
        connectorItem
        && (selections[connectorKey]?.selected ?? connectorItem.component.recommended),
    );

    const recSpecs = recorder?.component.technicalSpecs ?? {};
    const recSignal = String(recSpecs.signal_type ?? (recorder?.component.key.startsWith("dvr") ? "analog" : "ip"));
    const recChannels = Number(recSpecs.channels ?? 0) * Math.max(1, recorder?.quantity ?? 1);
    const recMaxMp = Number(recSpecs.max_resolution_mp ?? 8);
    const recBw = Number(recSpecs.incoming_bandwidth_mbps ?? 0) * Math.max(1, recorder?.quantity ?? 1);
    const totalBandwidth = round2(storage.bitrateMbpsPerCamera * cameraCount);

    const techOk = Boolean(camera && recorder && recSignal === systemType);
    const channelOk = Boolean(recorder && (recChannels === 0 || recChannels >= cameraCount));
    const mpOk = Boolean(recorder && mp <= recMaxMp);
    const bwOk = Boolean(recorder && (recBw === 0 || totalBandwidth <= recBw));
    const storageOk = Boolean(recorder && compatibleComponents.some((c) => c.component.category === "storage"));
    const powerOk = systemType === "ip"
        ? Boolean(network && Number(network.component.technicalSpecs?.poe_ports ?? cameraCount) * network.quantity >= cameraCount)
        : powerItems.some((c) => c.component.key === "analog-psu-12v");

    const checks: CctvCompatibilityCheck[] = [
        {
            key: "technology_protocol",
            status: techOk ? "pass" : "fail",
            label: {
                ka: systemType === "ip" ? "IP ↔ NVR თავსებადობა" : "Analog ↔ DVR თავსებადობა",
                en: systemType === "ip" ? "IP ↔ NVR pairing" : "Analog ↔ DVR pairing",
                ru: systemType === "ip" ? "Совместимость IP ↔ NVR" : "Совместимость Analog ↔ DVR",
            },
            detail: {
                ka: recorder ? recorder.component.title : "ჩამწერი ვერ მოიძებნა",
                en: recorder ? recorder.component.title : "No compatible recorder",
                ru: recorder ? recorder.component.title : "Регистратор не найден",
            },
        },
        {
            key: "channel_capacity",
            status: channelOk ? "pass" : "fail",
            label: { ka: "არხების რაოდენობა", en: "Channel capacity", ru: "Каналы" },
            detail: {
                ka: `${cameraCount} კამერა / ${recChannels || "—"} არხი`,
                en: `${cameraCount} cameras / ${recChannels || "—"} ch`,
                ru: `${cameraCount} камер / ${recChannels || "—"} кан.`,
            },
        },
        {
            key: "resolution_bandwidth",
            status: mpOk && bwOk ? "pass" : "fail",
            label: { ka: "MP და ნაკადი", en: "MP & Bandwidth", ru: "MP и поток" },
            detail: {
                ka: `${mp}MP ${codec} · ${totalBandwidth} Mbps`,
                en: `${mp}MP ${codec} · ${totalBandwidth} Mbps`,
                ru: `${mp}MP ${codec} · ${totalBandwidth} Mbps`,
            },
        },
        {
            key: "storage_raid",
            status: storageOk ? "pass" : "fail",
            label: {
                ka: storage.raid === "none" ? "HDD არქივი" : `HDD & ${storage.raid.toUpperCase()}`,
                en: storage.raid === "none" ? "HDD Archive" : `HDD & ${storage.raid.toUpperCase()}`,
                ru: storage.raid === "none" ? "Архив HDD" : `HDD и ${storage.raid.toUpperCase()}`,
            },
            detail: {
                ka: `${storage.diskCount} × ${storage.recommendedDiskTb ?? 8} TB (მინ. ${storage.minSataBays} SATA bay)`,
                en: `${storage.diskCount} × ${storage.recommendedDiskTb ?? 8} TB (min ${storage.minSataBays} SATA bay)`,
                ru: `${storage.diskCount} × ${storage.recommendedDiskTb ?? 8} ТБ (мин. ${storage.minSataBays} SATA)`,
            },
        },
        {
            key: "power_delivery",
            status: powerOk ? "pass" : "warn",
            label: {
                ka: systemType === "ip" ? "PoE კვება" : "12V DC კვება",
                en: systemType === "ip" ? "PoE Power" : "12V DC Power",
                ru: systemType === "ip" ? "Питание PoE" : "Питание 12V DC",
            },
            detail: {
                ka: systemType === "ip"
                    ? `${ups.poeLoadWatts} W (ბიუჯეტი ${ups.poeBudgetWatts} W)`
                    : `${Math.ceil(cameraCount / 8)} × 12V კვების ბლოკი`,
                en: systemType === "ip"
                    ? `${ups.poeLoadWatts} W (budget ${ups.poeBudgetWatts} W)`
                    : `${Math.ceil(cameraCount / 8)} × 12V PSU`,
                ru: systemType === "ip"
                    ? `${ups.poeLoadWatts} Вт (бюджет ${ups.poeBudgetWatts} Вт)`
                    : `${Math.ceil(cameraCount / 8)} × БП 12V`,
            },
        },
        {
            key: "ups_autonomy",
            status: ups.runtimeHours > 0
                ? (powerItems.some((c) => c.component.key.startsWith("ups-")) ? "pass" : "warn")
                : "warn",
            label: { ka: "UPS ავტონომია", en: "UPS Runtime", ru: "Автономия UPS" },
            detail: {
                ka: ups.runtimeHours > 0
                    ? `${ups.runtimeHours} სთ · ${ups.acLoadWatts} W / ${ups.recommendedUpsVa} VA (${ups.batteryConfigLabel})`
                    : `${ups.acLoadWatts} W (0 სთ)`,
                en: ups.runtimeHours > 0
                    ? `${ups.runtimeHours} h · ${ups.acLoadWatts} W / ${ups.recommendedUpsVa} VA (${ups.batteryConfigLabel})`
                    : `${ups.acLoadWatts} W (0 h)`,
                ru: ups.runtimeHours > 0
                    ? `${ups.runtimeHours} ч · ${ups.acLoadWatts} Вт / ${ups.recommendedUpsVa} VA`
                    : `${ups.acLoadWatts} Вт (0 ч)`,
            },
        },
        {
            key: "cabling_connectors",
            status: connectorSelected ? "pass" : "warn",
            label: { ka: "კაბელი და კონექტორები", en: "Cable & connectors", ru: "Кабель и разъёмы" },
            detail: {
                ka: systemType === "ip"
                    ? `Cat6 + ${cameraCount * 2 + 4} × RJ45 კონექტორი`
                    : `RG59+კვება + ${cameraCount} × BNC/DC კომპლექტი`,
                en: systemType === "ip"
                    ? `Cat6 + ${cameraCount * 2 + 4} × RJ45 plugs`
                    : `RG59+power + ${cameraCount} × BNC/DC kits`,
                ru: systemType === "ip"
                    ? `Cat6 + ${cameraCount * 2 + 4} × коннекторов RJ45`
                    : `RG59+питание + ${cameraCount} × BNC/DC`,
            },
        },
    ];

    return checks;
}
