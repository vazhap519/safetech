import type { CalculatorField, CalculatorValues } from "./service-calculator";

export type BarrierDevice = {
    brand: string;
    model: string;
    boom_types?: string[];
    boom_lengths?: number[];
    motor?: string;
    control?: string[];
};

export type LprCameraDevice = {
    brand: string;
    model: string;
    regions?: string[];
    trigger?: string[];
    relay?: boolean;
    network?: boolean;
};

export type UhfReaderDevice = {
    brand: string;
    model: string;
    distance?: string;
    interfaces?: string[];
};

export type BarrierCatalog = {
    barriers: Record<string, BarrierDevice>;
    lprCameras: Record<string, LprCameraDevice>;
    uhfReaders: Record<string, UhfReaderDevice>;
};

function barrierWorks(
    device: BarrierDevice | undefined,
    length: number,
    boomType: string,
) {
    if (!device || !(device.boom_types ?? []).includes(boomType)) return false;

    return (device.boom_lengths ?? []).some(
        (supported) => Math.abs(Number(supported) - length) < 0.01,
    );
}

function bestBarrier(
    catalog: BarrierCatalog,
    length: number,
    boomType: string,
) {
    for (const [id, device] of Object.entries(catalog.barriers)) {
        if (barrierWorks(device, length, boomType)) return id;
    }

    return Object.keys(catalog.barriers)[0] ?? "";
}

/** Mirrors PHP BarrierConfigurator::normalize using catalog metadata from the API. */
export function barrierValues(
    catalog: BarrierCatalog,
    input: CalculatorValues,
): CalculatorValues {
    const next: CalculatorValues = { ...input };
    const lanes = Math.max(1, Math.min(8, Math.trunc(Number(next.lanes) || 1)));
    const length = Number(next.boom_length ?? 4.5) || 4.5;
    const boomType = String(next.boom_type || "straight");
    const accessMode = String(next.access_mode || "lpr");

    next.lanes = lanes;
    next.project_count = 1;
    next.boom_type = boomType;
    next.access_mode = accessMode;

    let barrierId = String(next.barrier_id || "");
    let barrier = catalog.barriers[barrierId];
    if (!barrierWorks(barrier, length, boomType)) {
        barrierId = bestBarrier(catalog, length, boomType);
        next.barrier_id = barrierId;
        barrier = catalog.barriers[barrierId];

        const supported = barrier?.boom_lengths ?? [];
        if (
            supported.length > 0
            && !supported.some((item) => Math.abs(Number(item) - length) < 0.01)
        ) {
            next.boom_length = Number(supported[0]);
        }
    }

    if (accessMode === "lpr") {
        let lprId = String(next.lpr_camera_id || "");
        let camera = catalog.lprCameras[lprId];
        if (!camera || !camera.relay || !camera.network) {
            lprId = "hikvision-tcg406-e";
            next.lpr_camera_id = catalog.lprCameras[lprId]
                ? lprId
                : (Object.keys(catalog.lprCameras)[0] ?? "");
            camera = catalog.lprCameras[String(next.lpr_camera_id)];
        }
        const triggers = camera?.trigger ?? ["video"];
        const currentTrigger = String(next.vehicle_trigger || "video");
        next.vehicle_trigger = triggers.includes(currentTrigger)
            ? currentTrigger
            : (triggers[0] ?? "video");
        next.lpr_rj45_count = lanes * 4;
    } else {
        next.lpr_rj45_count = 0;
    }

    if (accessMode === "uhf") {
        let uhfId = String(next.uhf_reader_id || "");
        if (!catalog.uhfReaders[uhfId]) {
            uhfId = catalog.uhfReaders["zkteco-uhf5-pro"]
                ? "zkteco-uhf5-pro"
                : (Object.keys(catalog.uhfReaders)[0] ?? "");
            next.uhf_reader_id = uhfId;
        }
        const interfaces = catalog.uhfReaders[uhfId]?.interfaces ?? ["wiegand"];
        const currentIface = String(next.controller_interface || "wiegand");
        next.controller_interface = interfaces.includes(currentIface)
            ? currentIface
            : (interfaces[0] ?? "wiegand");
    }

    if (accessMode === "remote") {
        next.vehicle_trigger = "none";
    }

    return next;
}

export function barrierField(
    catalog: BarrierCatalog,
    field: CalculatorField,
    values: CalculatorValues,
): CalculatorField {
    if (field.key === "barrier_id") {
        const length = Number(values.boom_length ?? 4.5) || 4.5;
        const boomType = String(values.boom_type || "straight");
        const allowed = new Set(
            Object.entries(catalog.barriers)
                .filter(([, device]) => barrierWorks(device, length, boomType))
                .map(([id]) => id),
        );
        if (allowed.size === 0) return field;
        return {
            ...field,
            options: field.options.filter((option) => allowed.has(option.value)),
        };
    }

    if (field.key === "vehicle_trigger") {
        const camera = catalog.lprCameras[String(values.lpr_camera_id || "")];
        const allowed = new Set(camera?.trigger ?? []);
        if (allowed.size === 0) return field;
        return {
            ...field,
            options: field.options.filter((option) => allowed.has(option.value)),
        };
    }

    if (field.key === "controller_interface") {
        const reader = catalog.uhfReaders[String(values.uhf_reader_id || "")];
        const allowed = new Set(reader?.interfaces ?? []);
        if (allowed.size === 0) return field;
        return {
            ...field,
            options: field.options.filter((option) => allowed.has(option.value)),
        };
    }

    return field;
}
