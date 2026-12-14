import type {
    CalculatorProfile,
    CalculatorSelection,
    CalculatorValues,
    CompatibleCalculatorComponent,
} from "./service-calculator";

export type ServiceLocale = "ka" | "en" | "ru";

export type ServiceCompatibilityCheck = {
    key: string;
    status: "pass" | "warn" | "fail";
    label: Record<ServiceLocale, string>;
    detail: Record<ServiceLocale, string>;
};

export type ServiceEngineeringMetric = {
    label: Record<ServiceLocale, string>;
    value: string;
};

export type ServiceCompatibilityReport = {
    metrics: ServiceEngineeringMetric[];
    checks: ServiceCompatibilityCheck[];
};

function isSelected(
    components: CompatibleCalculatorComponent[],
    selections: Record<string, CalculatorSelection>,
    key: string,
) {
    const found = components.find((item) => item.component.key === key);
    if (!found) return false;
    if (found.component.required) return true;
    return selections[key]?.selected ?? found.component.recommended;
}

export function evaluateServiceCompatibility(
    profile: CalculatorProfile,
    values: CalculatorValues,
    projectSize: string,
    components: CompatibleCalculatorComponent[],
    selections: Record<string, CalculatorSelection> = {},
): ServiceCompatibilityReport | null {
    const slug = profile.slug;
    const keys = new Set(components.map((item) => item.component.key));

    if (slug === "low-voltage-cabling") {
        const cableType = String(values.cable_type ?? "cat6").toLowerCase() || "cat6";
        const isFiber = cableType === "fiber";
        const points = Math.max(1, Math.floor(Number(values.network_points) || 8));
        const avgRun = Number(values.estimated_average_run_m ?? 18);
        const cableMeters = Number(values.cable_meters ?? 150);
        const rackU = Number(values.recommended_rack_u ?? 9);
        const panels = Math.ceil(points / 24);
        const expectedCableKey = cableType === "cat5e"
            ? "low-voltage-cat5e"
            : cableType === "cat6a"
              ? "low-voltage-cat6a"
              : isFiber
                ? "low-voltage-fiber"
                : "low-voltage-cat6";
        const mediaMatched = keys.has(expectedCableKey) && (isFiber
            ? keys.has("fiber-odf-box") && !keys.has("rj45-connectors")
            : keys.has("low-voltage-point") && keys.has("patch-panel") && !keys.has("fiber-odf-box"));
        const addonSelected = isFiber
            ? isSelected(components, selections, "fiber-sfp-modules") && isSelected(components, selections, "fiber-patch-cords")
            : isSelected(components, selections, "rj45-connectors") && isSelected(components, selections, "cat6-patch-cords");
        const distanceStatus: "pass" | "warn" | "fail" = isFiber
            ? "pass"
            : avgRun <= 85
              ? "pass"
              : avgRun <= 100
                ? "warn"
                : "fail";

        const checks: ServiceCompatibilityCheck[] = [
            {
                key: "media_termination_match",
                status: mediaMatched ? "pass" : "fail",
                label: {
                    ka: "მედია და ტერმინაცია",
                    en: "Media & termination match",
                    ru: "Совместимость кабеля",
                },
                detail: {
                    ka: isFiber ? "ოპტიკა + ODF ბოქსი (RJ45 გამორიცხულია)" : `${cableType.toUpperCase()} + Keystone + Patch Panel`,
                    en: isFiber ? "Fiber + ODF box (copper RJ45 excluded)" : `${cableType.toUpperCase()} + Keystone + Patch Panel`,
                    ru: isFiber ? "Оптика + ODF бокс (медный RJ45 исключён)" : `${cableType.toUpperCase()} + Keystone + Patch Panel`,
                },
            },
            {
                key: "tia_distance_limit",
                status: distanceStatus,
                label: {
                    ka: "TIA-568 მაქს. სიგრძე",
                    en: "TIA-568 run distance",
                    ru: "Длина линии TIA-568",
                },
                detail: {
                    ka: isFiber ? `ოპტიკური მაგისტრალი (${cableMeters} მ)` : `საშ. ხაზი ${avgRun} მ / ლიმიტი 90–100 მ`,
                    en: isFiber ? `Fiber link (${cableMeters} m total)` : `Avg run ${avgRun} m / 90–100 m limit`,
                    ru: isFiber ? `Оптическая трасса (${cableMeters} м)` : `Средняя линия ${avgRun} м / лимит 90–100 м`,
                },
            },
            {
                key: "rack_patch_capacity",
                status: keys.has("network-rack") ? "pass" : "warn",
                label: {
                    ka: "კარადა და Patch Panel",
                    en: "Rack & Patch Panel",
                    ru: "Шкаф и Patch Panel",
                },
                detail: {
                    ka: `${panels} × 24p პანელი · რეკომ. კარადა ${rackU}U`,
                    en: `${panels} × 24p panels · Recommended rack ${rackU}U`,
                    ru: `${panels} × 24p панелей · Шкаф ${rackU}U`,
                },
            },
            {
                key: "recommended_connectors",
                status: addonSelected ? "pass" : "warn",
                label: {
                    ka: isFiber ? "SFP და პაჩკორდები" : "RJ45 და პაჩკორდები",
                    en: isFiber ? "SFP & fiber patch cords" : "RJ45 plugs & patch cords",
                    ru: isFiber ? "SFP и оптические патч-корды" : "RJ45 и патч-корды",
                },
                detail: {
                    ka: isFiber ? "SFP ტრანსივერები + LC/SC პაჩკორდები" : `${points * 2 + 10} × RJ45 + ${points * 2} × პაჩკორდი`,
                    en: isFiber ? "2× SFP transceivers + 2× fiber patch cords" : `${points * 2 + 10} × RJ45 + ${points * 2} × patch cords`,
                    ru: isFiber ? "2× SFP-модуля + 2× оптических патч-корда" : `${points * 2 + 10} × RJ45 + ${points * 2} × патч-кордов`,
                },
            },
        ];

        return {
            metrics: [
                { label: { ka: "მედია", en: "Cable media", ru: "Кабель" }, value: isFiber ? "Fiber Optic" : cableType.toUpperCase() },
                { label: { ka: "ტერმინაციები", en: "Terminations", ru: "Разъёмы" }, value: isFiber ? "ODF + SFP" : `${points * 2 + 10} RJ45` },
                { label: { ka: "რეკომ. კარადა", en: "Rec. Rack", ru: "Реком. шкаф" }, value: `${rackU}U (${panels}×24p)` },
            ],
            checks,
        };
    }

    if (slug === "network-installation-configuration") {
        const area = Math.max(10, Number(values.area_sqm) || 100);
        const points = Math.max(1, Math.floor(Number(values.network_points) || 8));
        const aps = Math.max(0, Math.floor(Number(values.access_points) || 0));
        const cableType = String(values.cable_type ?? "cat6").toLowerCase() || "cat6";
        const isFiber = cableType === "fiber";
        const totalPorts = Number(values.total_network_endpoints ?? points + aps + 1);
        const switchComp = components.find((item) => item.component.key === "network-switch");
        const switchQty = switchComp?.quantity ?? Math.ceil(totalPorts / 24);
        const switchPorts = switchQty * 24;
        const areaPerAp = aps > 0 ? Math.round((area / aps) * 10) / 10 : area;
        const poeWatts = Math.round(aps * 15.4 * 1.2 * 10) / 10;
        const connectorsOk = isFiber
            ? isSelected(components, selections, "network-fiber-sfp") && isSelected(components, selections, "network-fiber-patch-cords")
            : isSelected(components, selections, "network-rj45-connectors") && isSelected(components, selections, "network-patch-cords");
        const coreReady = isSelected(components, selections, "network-router") && isSelected(components, selections, "network-core-ups");

        return {
            metrics: [
                { label: { ka: "საჭირო პორტები", en: "Port budget", ru: "Порты сети" }, value: `${totalPorts} / ${switchPorts}` },
                { label: { ka: "Wi-Fi სიმჭიდროვე", en: "Wi-Fi density", ru: "Плотность Wi-Fi" }, value: aps > 0 ? `${areaPerAp} m²/AP` : "0 AP" },
                { label: { ka: "PoE ბიუჯეტი", en: "PoE budget", ru: "Бюджет PoE" }, value: `${poeWatts} W` },
            ],
            checks: [
                {
                    key: "switch_port_budget",
                    status: switchPorts >= totalPorts ? "pass" : "fail",
                    label: { ka: "სვიჩის პორტების მარაგი", en: "Switch port capacity", ru: "Порты коммутатора" },
                    detail: {
                        ka: `${points} LAN + ${aps} AP + Uplink = ${totalPorts} (${switchQty}×24p სვიჩი)`,
                        en: `${points} LAN + ${aps} AP + Uplink = ${totalPorts} (${switchQty}×24p switch)`,
                        ru: `${points} LAN + ${aps} AP + Uplink = ${totalPorts} (${switchQty}×24p свич)`,
                    },
                },
                {
                    key: "wifi_coverage_density",
                    status: aps === 0 ? "warn" : areaPerAp <= 120 ? "pass" : "warn",
                    label: { ka: "Wi-Fi დაფარვა", en: "Wi-Fi coverage", ru: "Покрытие Wi-Fi" },
                    detail: {
                        ka: aps === 0
                            ? "მხოლოდ სადენიანი LAN (Wi-Fi AP არ არის)"
                            : areaPerAp <= 120
                              ? `${aps} AP / ${area} მ² (${areaPerAp} მ² თითო AP-ზე)`
                              : `${areaPerAp} მ²/AP (>120 მ²) — გირჩევთ დამატებით AP-ს`,
                        en: aps === 0
                            ? "Wired LAN only (no Wi-Fi AP selected)"
                            : areaPerAp <= 120
                              ? `${aps} AP / ${area} m² (${areaPerAp} m² per AP)`
                              : `${areaPerAp} m²/AP (>120 m²) — consider extra APs`,
                        ru: aps === 0
                            ? "Только проводной LAN (без точек Wi-Fi)"
                            : areaPerAp <= 120
                              ? `${aps} AP / ${area} м² (${areaPerAp} м² на AP)`
                              : `${areaPerAp} м²/AP (>120 м²) — советуем добавить AP`,
                    },
                },
                {
                    key: "media_connectors",
                    status: connectorsOk ? "pass" : "warn",
                    label: {
                        ka: isFiber ? "SFP და პაჩკორდები" : "RJ45 და პაჩკორდები",
                        en: isFiber ? "SFP & patch cords" : "RJ45 & patch cords",
                        ru: isFiber ? "SFP и патч-корды" : "RJ45 и патч-корды",
                    },
                    detail: {
                        ka: isFiber ? "ოპტიკური SFP + LC/SC პაჩკორდები" : `${points * 2 + 10} × RJ45 + ${points * 2} × პაჩკორდი`,
                        en: isFiber ? "Optical SFP + LC/SC patch cords" : `${points * 2 + 10} × RJ45 + ${points * 2} × patch cords`,
                        ru: isFiber ? "SFP-модули + LC/SC патч-корды" : `${points * 2 + 10} × RJ45 + ${points * 2} × патч-кордов`,
                    },
                },
                {
                    key: "core_router_ups",
                    status: coreReady ? "pass" : "warn",
                    label: { ka: "როუტერი და UPS", en: "Router & UPS backup", ru: "Роутер и ИБП" },
                    detail: {
                        ka: coreReady ? "ბიზნეს როუტერი + UPS ჩართულია" : "სასურველია როუტერის და UPS-ის დამატება",
                        en: coreReady ? "Business router + UPS enabled" : "Router and compact UPS recommended",
                        ru: coreReady ? "Роутер и ИБП включены" : "Рекомендуется добавить роутер и ИБП",
                    },
                },
            ],
        };
    }

    if (profile.barrierCatalog || slug === "barrier-gate-installation") {
        const catalog = profile.barrierCatalog;
        const length = Number(values.boom_length ?? 4.5);
        const boomType = String(values.boom_type ?? "straight");
        const mode = String(values.access_mode ?? "lpr");
        const lanes = Math.max(1, Math.floor(Number(values.lanes) || 1));
        const barrierId = String(values.barrier_id ?? "");
        const barrier = catalog?.barriers[barrierId];
        const boomWorks = barrier
            ? (barrier.boom_types ?? []).includes(boomType)
              && (barrier.boom_lengths ?? []).some((item) => Math.abs(Number(item) - length) < 0.01)
            : keys.has(barrierId);

        let triggerOk = true;
        if (mode === "lpr" && catalog) {
            const cam = catalog.lprCameras[String(values.lpr_camera_id ?? "")];
            triggerOk = Boolean(cam && (cam.trigger ?? []).includes(String(values.vehicle_trigger ?? "video")));
        } else if (mode === "uhf" && catalog) {
            const reader = catalog.uhfReaders[String(values.uhf_reader_id ?? "")];
            triggerOk = Boolean(reader && (reader.interfaces ?? []).includes(String(values.controller_interface ?? "wiegand")));
        }

        const needsRest = length >= 4.5;
        const hasRest = isSelected(components, selections, "barrier-boom-rest");
        const hasSafety = keys.has("loop-detector") && keys.has("safety-photocell");
        const beaconAndRj45Ok = isSelected(components, selections, "barrier-warning-light")
            && (mode !== "lpr" || isSelected(components, selections, "barrier-rj45-connectors"));

        return {
            metrics: [
                { label: { ka: "ზოლები / შტანგა", en: "Lanes / Boom", ru: "Полосы / Стрела" }, value: `${lanes} × ${length} m` },
                { label: { ka: "მოდელი", en: "Barrier model", ru: "Модель" }, value: barrier ? `${barrier.brand} ${barrier.model}` : barrierId },
                { label: { ka: "მართვა", en: "Access mode", ru: "Доступ" }, value: mode.toUpperCase() },
            ],
            checks: [
                {
                    key: "boom_model_compatibility",
                    status: boomWorks ? "pass" : "fail",
                    label: { ka: "შტანგისა და მოდელის თავსებადობა", en: "Boom & barrier match", ru: "Стрела и модель" },
                    detail: {
                        ka: `${length} მ შტანგა თავსებადია არჩეულ შლაგბაუმთან`,
                        en: `${length} m boom supported by selected barrier`,
                        ru: `Стрела ${length} м совместима с моделью`,
                    },
                },
                {
                    key: "access_trigger_interface",
                    status: triggerOk ? "pass" : "fail",
                    label: { ka: "ტრიგერი და ინტერფეისი", en: "Trigger / interface", ru: "Триггер / интерфейс" },
                    detail: {
                        ka: mode === "lpr"
                            ? `LPR + ${String(values.vehicle_trigger ?? "video").toUpperCase()}`
                            : mode === "uhf"
                              ? `UHF + ${String(values.controller_interface ?? "wiegand").toUpperCase()}`
                              : "Relay / Remote / GSM კონტროლი",
                        en: mode === "lpr"
                            ? `LPR + ${String(values.vehicle_trigger ?? "video").toUpperCase()}`
                            : mode === "uhf"
                              ? `UHF + ${String(values.controller_interface ?? "wiegand").toUpperCase()}`
                              : "Relay / Remote / GSM control",
                        ru: mode === "lpr"
                            ? `LPR + ${String(values.vehicle_trigger ?? "video").toUpperCase()}`
                            : mode === "uhf"
                              ? `UHF + ${String(values.controller_interface ?? "wiegand").toUpperCase()}`
                              : "Реле / Пульт / GSM",
                    },
                },
                {
                    key: "anti_crush_safety",
                    status: hasSafety ? "pass" : "fail",
                    label: { ka: "დახურვის უსაფრთხოება", en: "Anti-crush safety", ru: "Защита от удара" },
                    detail: {
                        ka: "Loop Detector + IR ფოტოელემენტი ჩართულია",
                        en: "Loop detector + IR photocell active",
                        ru: "Loop-детектор + ИК-фотоэлемент включены",
                    },
                },
                {
                    key: "boom_support_stand",
                    status: !needsRest ? "pass" : hasRest ? "pass" : "warn",
                    label: { ka: "შტანგის საყრდენი სადგამი", en: "Boom rest stand", ru: "Опорная стойка" },
                    detail: {
                        ka: !needsRest
                            ? "3–4 მ შტანგაზე საყრდენი სავალდებულო არ არის"
                            : hasRest
                              ? "საყრდენი სადგამი დამატებულია რედუქტორის დასაცავად"
                              : "≥4.5 მ შტანგაზე გირჩევთ საყრდენ სადგამს",
                        en: !needsRest
                            ? "Not mandatory for 3–4 m booms"
                            : hasRest
                              ? "Boom support fork included to protect gearbox"
                              : "Recommended for booms ≥ 4.5 m",
                        ru: !needsRest
                            ? "Для стрелы 3–4 м не обязательна"
                            : hasRest
                              ? "Опорная стойка включена для защиты редуктора"
                              : "Рекомендуется для стрел ≥ 4.5 м",
                    },
                },
                {
                    key: "beacon_and_rj45",
                    status: beaconAndRj45Ok ? "pass" : "warn",
                    label: {
                        ka: mode === "lpr" ? "LED ციმციმა და გარე RJ45" : "LED სასიგნალო ციმციმა",
                        en: mode === "lpr" ? "LED beacon & outdoor RJ45" : "LED warning beacon",
                        ru: mode === "lpr" ? "Маячок и уличный RJ45" : "Сигнальный маячок",
                    },
                    detail: {
                        ka: mode === "lpr" ? "LED შუქნიშანი + წყალგამძლე RJ45 LPR-ისთვის" : "ღამის უსაფრთხოების სიგნალიზაცია",
                        en: mode === "lpr" ? "Warning light + IP67 RJ45 plugs for LPR" : "High-visibility LED safety beacon",
                        ru: mode === "lpr" ? "Сигнальный маячок + уличные RJ45 для LPR" : "Сигнальный LED-маячок безопасности",
                    },
                },
            ],
        };
    }

    if (profile.intercomCatalog || slug === "intercom-access-control-installation") {
        const catalog = profile.intercomCatalog;
        const door = catalog?.doorStations[String(values.door_station_id ?? "")];
        const indoor = catalog?.indoorStations[String(values.indoor_station_id ?? "")];
        const apartments = Number(values.apartments ?? 1);
        const doors = Number(values.doors ?? 1);
        const endpoints = Number(values.endpoint_count ?? apartments + doors);
        const poeReq = Number(values.poe_required_w ?? 0);
        const poeAvail = Number(values.poe_available_w ?? 0);
        const portsAvail = Number(values.poe_available_ports ?? 0);
        const ecosystemOk = Boolean(door && indoor && door.ecosystem === indoor.ecosystem);
        const capacityOk = Boolean(door && (door.max_apartments ?? 0) >= apartments && (door.max_doors ?? 0) >= doors);
        const poeOk = portsAvail >= endpoints && poeAvail >= poeReq;
        const weatherOk = isSelected(components, selections, "intercom-rain-shield")
            && isSelected(components, selections, "intercom-door-loop");

        return {
            metrics: [
                { label: { ka: "წერტილები", en: "Endpoints", ru: "Точки" }, value: `${endpoints} (${apartments} / ${doors})` },
                { label: { ka: "PoE ბიუჯეტი", en: "PoE budget", ru: "Бюджет PoE" }, value: `${poeReq}W / ${poeAvail}W` },
                { label: { ka: "საკეტის PSU", en: "Lock PSU", ru: "БП замка" }, value: `≥${values.lock_psu_a ?? 2}A @12V` },
            ],
            checks: [
                {
                    key: "intercom_ecosystem",
                    status: ecosystemOk ? "pass" : "fail",
                    label: { ka: "პანელი ↔ მონიტორი (ეკოსისტემა)", en: "Door ↔ Monitor ecosystem", ru: "Экосистема домофона" },
                    detail: {
                        ka: door ? `${door.brand} ${door.model} (${String(door.ecosystem ?? "").toUpperCase()})` : "თავსებადი სერია",
                        en: door ? `${door.brand} ${door.model} (${String(door.ecosystem ?? "").toUpperCase()})` : "Matching series",
                        ru: door ? `${door.brand} ${door.model} (${String(door.ecosystem ?? "").toUpperCase()})` : "Совместимая серия",
                    },
                },
                {
                    key: "subscriber_capacity",
                    status: capacityOk ? "pass" : "fail",
                    label: { ka: "აბონენტების ტევადობა", en: "Subscriber capacity", ru: "Ёмкость абонентов" },
                    detail: {
                        ka: `${apartments} ბინა · ${doors} კარი სრულად იფარება`,
                        en: `${apartments} apartments · ${doors} doors covered`,
                        ru: `${apartments} квартир · ${doors} дверей`,
                    },
                },
                {
                    key: "poe_ports_watts",
                    status: poeOk ? "pass" : "fail",
                    label: { ka: "PoE პორტები და სიმძლავრე", en: "PoE ports & wattage", ru: "Порты и мощность PoE" },
                    detail: {
                        ka: `${endpoints} წერტილი / ${portsAvail} პორტი (${poeAvail}W)`,
                        en: `${endpoints} devices / ${portsAvail} ports (${poeAvail}W)`,
                        ru: `${endpoints} устройств / ${portsAvail} портов (${poeAvail}W)`,
                    },
                },
                {
                    key: "outdoor_protection",
                    status: weatherOk ? "pass" : "warn",
                    label: { ka: "კოზირი და კარის გადამყვანი", en: "Rain shield & door loop", ru: "Козырёк и гибкий переход" },
                    detail: {
                        ka: weatherOk ? "გარე პანელისა და საკეტის კაბელის დაცვა ჩართულია" : "გირჩევთ წვიმის კოზირს და Door Loop-ს",
                        en: weatherOk ? "Outdoor rain shield and door cable loop active" : "Rain hood and armored door loop recommended",
                        ru: weatherOk ? "Защитный козырёк и дверной переход включены" : "Рекомендуем козырёк и дверной переход",
                    },
                },
            ],
        };
    }

    if (slug === "business-it-support") {
        const devices = Math.max(1, Math.floor(Number(values.devices) || 1));
        const onsite = Math.max(0, Math.floor(Number(values.onsite_hours) || 0));
        const remote = Math.max(0, Math.floor(Number(values.remote_hours) || 0));
        const scopeOk =
            (projectSize === "small" && devices <= 5)
            || (projectSize === "medium" && devices >= 6 && devices <= 20)
            || (projectSize === "large" && devices >= 21);
        const securityOk = isSelected(components, selections, "it-endpoint-security");
        const backupOk = isSelected(components, selections, "it-cloud-backup");

        return {
            metrics: [
                { label: { ka: "მოწყობილობები", en: "Devices", ru: "Устройства" }, value: String(devices) },
                { label: { ka: "საათები", en: "SLA hours", ru: "Часы" }, value: `${onsite + remote} h` },
                { label: { ka: "დაცვა", en: "Protection", ru: "Защита" }, value: securityOk && backupOk ? "EDR + Backup" : "Basic" },
            ],
            checks: [
                {
                    key: "scope_device_match",
                    status: scopeOk ? "pass" : "warn",
                    label: { ka: "მასშტაბის შესაბამისობა", en: "Scope vs device count", ru: "Соответствие масштаба" },
                    detail: {
                        ka: scopeOk ? `${devices} მოწყობილობა შეესაბამება არჩეულ ზომას` : `${devices} მოწყობილობა სცდება არჩეულ დიაპაზონს (${projectSize})`,
                        en: scopeOk ? `${devices} devices match selected scope` : `${devices} devices differ from scope (${projectSize})`,
                        ru: scopeOk ? `${devices} устройств соответствуют тарифу` : `${devices} устройств вне выбранного диапазона`,
                    },
                },
                {
                    key: "endpoint_security",
                    status: securityOk ? "pass" : "warn",
                    label: { ka: "Endpoint EDR დაცვა", en: "Endpoint Security", ru: "Защита Endpoint" },
                    detail: {
                        ka: securityOk ? `${devices} სადგურზე ჩართულია EDR ანტივირუსი` : "გირჩევთ კორპორატიული ანტივირუსის დამატებას",
                        en: securityOk ? `Endpoint protection selected for ${devices} devices` : "Business EDR protection recommended",
                        ru: securityOk ? `Корпоративная защита для ${devices} ПК` : "Рекомендуем добавить корпоративный антивирус",
                    },
                },
                {
                    key: "cloud_backup",
                    status: backupOk ? "pass" : "warn",
                    label: { ka: "სარეზერვო ასლი (Backup)", en: "Cloud / NAS Backup", ru: "Резервное копирование" },
                    detail: {
                        ka: backupOk ? "ავტომატური Cloud/NAS ბექაფი ჩართულია" : "კრიტიკული ფაილებისთვის დაამატეთ ბექაფი",
                        en: backupOk ? "Automated Cloud/NAS backup included" : "Automated backup recommended for business continuity",
                        ru: backupOk ? "Автоматический бэкап Cloud/NAS включён" : "Рекомендуем настроить регулярный бэкап",
                    },
                },
            ],
        };
    }

    if (slug === "operating-system-installation") {
        const devices = Math.max(1, Math.floor(Number(values.devices) || 1));
        const migrationOk = isSelected(components, selections, "data-migration");
        const avOk = isSelected(components, selections, "os-antivirus-license");
        const periphOk = isSelected(components, selections, "os-peripheral-setup");

        return {
            metrics: [
                { label: { ka: "კომპიუტერები", en: "Workstations", ru: "Компьютеры" }, value: String(devices) },
                { label: { ka: "მონაცემთა დაცვა", en: "Data safety", ru: "Сохранность данных" }, value: migrationOk ? "Backup ON" : "No backup" },
                { label: { ka: "უსაფრთხოება", en: "Security", ru: "Безопасность" }, value: avOk ? "AV ON" : "Base" },
            ],
            checks: [
                {
                    key: "license_parity",
                    status: keys.has("os-license") ? "pass" : "fail",
                    label: { ka: "ლიცენზიების შესაბამისობა", en: "OS license parity", ru: "Соответствие лицензий" },
                    detail: {
                        ka: `${devices} × OS ლიცენზია და ინსტალაცია`,
                        en: `${devices} × OS license & installation`,
                        ru: `${devices} × лицензия ОС и установка`,
                    },
                },
                {
                    key: "data_migration",
                    status: migrationOk ? "pass" : "warn",
                    label: { ka: "ფაილების სარეზერვო გადატანა", en: "Data backup & migration", ru: "Перенос и бэкап данных" },
                    detail: {
                        ka: migrationOk ? "დოკუმენტების გადატანა ჩართულია" : "ჩართეთ მონაცემების შენახვა გადაყენებამდე",
                        en: migrationOk ? "User data migration enabled" : "Recommended before clean OS installation",
                        ru: migrationOk ? "Перенос документов и данных включён" : "Рекомендуем сохранить файлы перед установкой",
                    },
                },
                {
                    key: "av_peripherals",
                    status: avOk && periphOk ? "pass" : "warn",
                    label: { ka: "ანტივირუსი და პერიფერია", en: "Antivirus & peripherals", ru: "Антивирус и периферия" },
                    detail: {
                        ka: avOk && periphOk ? "ანტივირუსი, დრაივერები და პრინტერები ჩართულია" : "გირჩევთ ანტივირუსსა და პრინტერების გამართვას",
                        en: avOk && periphOk ? "Antivirus, drivers & printers included" : "Include AV & driver/printer setup",
                        ru: avOk && periphOk ? "Антивирус, драйверы и принтеры включены" : "Добавьте антивирус и настройку периферии",
                    },
                },
            ],
        };
    }

    return null;
}
