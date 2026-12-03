"use client";

import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type PointerEvent } from "react";
import { useLocalization } from "@/components/providers/LocalizationProvider";
import { trackEvent } from "@/lib/analytics";
import { trackLeadCreated } from "@/lib/analytics-events";
import { calculateCameraSystem, type RecorderProfile } from "@/lib/camera-system-calculator";

type Point = { x: number; y: number };
type Wall = { ax: number; ay: number; bx: number; by: number };
type Room = { name: string; polygon: Point[] };
type Kind = "bullet" | "dome" | "ptz" | "turret";
type Camera = Point & {
    id: string; direction: number; fov: number; range: number;
    kind: Kind; height: number; lens: number; sensor: number;
    megapixels: number; fps: number; codec: "h264" | "h265" | "h265plus";
    bitrateMbps: number; audioMbps: number;
    recordingMode: "continuous" | "schedule" | "motion";
    hoursPerDay: number; motionPercent: number;
};
type Layout = {
    version: 1; widthMeters: number; cameras: Camera[];
    walls: Wall[]; area: Point[]; rooms?: Room[];
    recordingDays: number; storageReservePercent: number; recorder: RecorderProfile;
};
type Mode = "select" | "camera" | "wall" | "area";
type AiDraft = {
    image_type: "floor_plan" | "site_plan" | "photo" | "unclear";
    confidence: "low" | "medium" | "high";
    summary: string; caution: string; scale_confirmed: boolean;
    walls: Wall[]; area: Point[]; rooms: Room[];
    cameras: Array<Point & { direction: number; kind: "bullet" | "dome" | "turret"; reason: string }>;
    notes: string[]; suggested_count: number;
};
const W = 900, H = 600;
const defaultRecorder: RecorderProfile = { channels: 8, incomingBandwidthMbps: 80, sataBays: 1, maxDiskTb: 8, raid: "none" };
const initial: Layout = { version: 1, widthMeters: 20, cameras: [], walls: [], area: [], rooms: [], recordingDays: 30, storageReservePercent: 20, recorder: defaultRecorder };
const kinds: Kind[] = ["bullet", "dome", "ptz", "turret"];
const copy = {
    ka: {
        title: "კამერების განლაგების პლანერი",
        subtitle: "ატვირთეთ ობიექტის გეგმა ან ფოტო, მონიშნეთ კედლები, კამერები და შესამოწმებელი არე. შეაფასეთ ხედვის ზონები და გამოგვიგზავნეთ პროექტი.",
        upload: "გეგმის / ფოტოს ატვირთვა", import: "JSON გეგმის გახსნა", wall: "კედლის დახაზვა",
        area: "საკონტროლო არე", camera: "კამერის დამატება", select: "გადატანა / არჩევა",
        close: "არეის დასრულება", undo: "უკან", clear: "თავიდან", save: "JSON ჩამოტვირთვა",
        image: "სქემის SVG ჩამოტვირთვა", width: "გეგმის სრული სიგანე (მ)", preview: "კამერის პარამეტრები",
        delete: "კამერის წაშლა", count: "კამერები", walls: "კედლები", covered: "არეის დაფარვა",
        blind: "სავარაუდო ბრმა ზონები", noArea: "დაფარვის %-ისთვის დახაზეთ საკონტროლო არე",
        name: "სახელი / კომპანია", phone: "ტელეფონი", email: "ელფოსტა (არასავალდებულო)",
        project: "ობიექტის დასახელება", privacy: "თანახმა ვარ, რომ SafeTech დამიკავშირდეს პროექტის შესახებ.",
        submit: "გეგმის გაგზავნა SafeTech-ში", sending: "იგზავნება...", sent: "გეგმა წარმატებით გაიგზავნა!",
        error: "ვერ გაიგზავნა. შეამოწმეთ ინტერნეტი და სცადეთ თავიდან.",
        disclaimer: "მნიშვნელოვანი: AI მხოლოდ მონახაზს გვთავაზობს, ხოლო ეს არის 2D მიახლოებითი დაგეგმვა. მხოლოდ ფოტოდან მასშტაბი, კედლის სიმაღლე, ოპტიკა ან რეალური ბრმა ზონები არ განისაზღვრება. მიუთითეთ რეალური სიგანე და ადგილზე გადაამოწმეთ შედეგი.",
        tip: "აირჩიეთ რეჟიმი და დააჭირეთ ნახაზზე. კედელს სჭირდება ორი წერტილი. არის დასასრულებლად დააჭირეთ „არის დასრულება“. კამერა გადაათრიეთ თითით ან მაუსით.",
        fov: "ხედვის კუთხე (°)", range: "ხილვადობის მანძილი (მ)", angle: "მიმართულება (°)",
        height: "მონტაჟის სიმაღლე (მ)", lens: "ობიექტივი (მმ)", sensor: "სენსორის სიგანე (მმ)",
        clearConfirm: "გსურთ ამ გეგმის მთლიანად წაშლა?", cameraType: "კამერის ტიპი",
        view: "მიახლოებითი ხედვა", aiTitle: "AI-ით განლაგების შეთავაზება",
        aiRun: "AI-მ შემომთავაზოს კამერები", aiWorking: "AI აანალიზებს ფოტოს...",
        aiConsent: "ვეთანხმები ატვირთული გეგმის/ფოტოს OpenAI-ში დამუშავებას მხოლოდ წინასწარი პროექტის შესადგენად.",
        scaleConfirmed: "გეგმის სიგანე რეალურად გაზომილია (თუ არა, შედეგი მხოლოდ კონცეპტუალურია)",
        aiApply: "შეთავაზების გეგმაზე გადატანა", aiDiscard: "შეთავაზების უარყოფა",
        aiReplace: "არსებული კამერები, კედლები და არე ჩანაცვლდება AI შეთავაზებით. გავაგრძელო?",
        aiCount: "შეთავაზებული კამერები", aiReliability: "AI-ს შეფასება",
        aiUnavailable: "AI დროებით მიუწვდომელია ან არ არის ჩართული. ხელით დაგეგმვა მუშაობს.",
        aiError: "AI-ს პასუხი ვერ დამუშავდა. ატვირთეთ უფრო მკაფიო გეგმა ან გააგრძელეთ ხელით.",
        aiOnly: "AI ქმნის მხოლოდ შესასწორებელ მონახაზს. ფოტო, ბნელი ადგილები, სიმაღლე და რეალური ხედვა ადგილზე გადაამოწმეთ.",
        photograph: "ფოტო ბრაუზერში ინახება ლოკალურად; AI-ში იგზავნება მხოლოდ მონიშვნისა და ღილაკზე დაჭერის შემდეგ.",
        stepPlan: "ატვირთეთ გეგმა", stepLayout: "დაამატეთ კამერები", stepSend: "გააგზავნეთ შეფასებისთვის",
        emptyTitle: "სამუშაო სივრცე მზადაა",
        emptyText: "ატვირთეთ გეგმა/ფოტო ან პირდაპირ დაამატეთ კამერები თეთრ ბადეზე.",
        activeTool: "აქტიური ხელსაწყო", fileError: "დაშვებულია PNG, JPEG ან WebP — მაქსიმუმ 5 MB.",
        jsonError: "JSON გეგმა დაზიანებულია ან არასწორი ფორმატი აქვს.",
        planLoaded: "გეგმა ატვირთულია — ახლა მონიშნეთ კედლები, არე და კამერები.",
        recording: "ჩაწერა და NVR", storage: "საჭირო HDD", bandwidth: "შემავალი ნაკადი", nvrOk: "NVR თავსებადია", nvrBad: "NVR პარამეტრები არასაკმარისია",
        days: "დღეები", reserve: "რეზერვი", nvrChannels: "NVR არხები", incoming: "შემავალი Mbps", sata: "SATA ბუდეები", maxHdd: "მაქს. HDD TB",
        recordMode: "ჩაწერის რეჟიმი", hoursDay: "საათი/დღე", motion: "მოძრაობა", autoBitrate: "Mbps (0 = ავტომატური)",
    },
    en: {
        title: "CCTV camera layout planner",
        subtitle: "Upload a plan or photo, mark walls, cameras and the area to inspect. Estimate coverage and send your design.",
        upload: "Upload plan / photo", import: "Open JSON design", wall: "Draw wall", area: "Inspection area",
        camera: "Add camera", select: "Select / drag", close: "Finish area", undo: "Undo", clear: "Reset",
        save: "Download JSON", image: "Download SVG", width: "Full plan width (m)", preview: "Camera settings",
        delete: "Delete camera", count: "Cameras", walls: "Walls", covered: "Area coverage",
        blind: "Estimated blind spots", noArea: "Outline the inspection area for a coverage %",
        name: "Name / company", phone: "Phone", email: "Email (optional)", project: "Project name",
        privacy: "I agree that SafeTech may contact me about this project.",
        submit: "Send design to SafeTech", sending: "Sending...", sent: "Design submitted successfully!",
        error: "Submission failed. Check your connection and retry.",
        disclaimer: "Important: AI only suggests an editable draft. This is approximate 2D planning. A photograph alone cannot determine scale, wall height, optics or true blind spots. Enter measured width and verify on site.",
        tip: "Select a tool and tap the plan. A wall uses two points. Finish your inspection polygon with “Finish area”. Drag cameras with mouse or touch.",
        fov: "Field of view (°)", range: "View range (m)", angle: "Direction (°)", height: "Mount height (m)",
        lens: "Lens (mm)", sensor: "Sensor width (mm)", clearConfirm: "Delete the entire plan?",
        cameraType: "Camera type", view: "Approximate field of view", aiTitle: "AI camera placement draft",
        aiRun: "Suggest cameras with AI", aiWorking: "AI is analyzing the image...",
        aiConsent: "I agree to send my uploaded plan/photo to OpenAI for the sole purpose of a draft design.",
        scaleConfirmed: "I measured the actual plan width (otherwise results are conceptual)",
        aiApply: "Apply suggested layout", aiDiscard: "Discard draft",
        aiReplace: "This replaces existing cameras, walls and inspection area. Continue?",
        aiCount: "Suggested cameras", aiReliability: "AI confidence",
        aiUnavailable: "AI is disabled or unavailable. Manual planning still works.",
        aiError: "AI draft could not be processed. Try a clearer plan or continue manually.",
        aiOnly: "AI produces an editable draft only. Verify visibility, lighting, heights and coverage on site.",
        photograph: "Photo stays local until you explicitly consent and request AI analysis or submit a quote.",
        stepPlan: "Upload a plan", stepLayout: "Place cameras", stepSend: "Send for assessment",
        emptyTitle: "Your workspace is ready",
        emptyText: "Upload a plan/photo or start placing cameras directly on the blank grid.",
        activeTool: "Active tool", fileError: "Use PNG, JPEG or WebP up to 5 MB.",
        jsonError: "The JSON design is invalid or damaged.",
        planLoaded: "Plan loaded — mark walls, the inspection area and cameras.",
        recording: "Recording and NVR", storage: "Required HDD", bandwidth: "Incoming stream", nvrOk: "NVR is compatible", nvrBad: "NVR limits are insufficient",
        days: "Days", reserve: "Reserve", nvrChannels: "NVR channels", incoming: "Incoming Mbps", sata: "SATA bays", maxHdd: "Max HDD TB",
        recordMode: "Recording mode", hoursDay: "Hours/day", motion: "Motion", autoBitrate: "Mbps (0 = auto)",
    },
    ru: {
        title: "Планировщик размещения камер",
        subtitle: "Загрузите план или фото, отметьте стены, камеры и зону контроля. Оцените покрытие и отправьте проект.",
        upload: "Загрузить план / фото", import: "Открыть JSON", wall: "Нарисовать стену",
        area: "Зона контроля", camera: "Добавить камеру", select: "Выбрать / переместить",
        close: "Завершить зону", undo: "Отменить", clear: "Очистить", save: "Скачать JSON",
        image: "Скачать SVG", width: "Полная ширина плана (м)", preview: "Настройки камеры",
        delete: "Удалить камеру", count: "Камеры", walls: "Стены", covered: "Покрытие зоны",
        blind: "Оценка слепых зон", noArea: "Обведите зону контроля для процента покрытия",
        name: "Имя / компания", phone: "Телефон", email: "Почта (необязательно)",
        project: "Название объекта", privacy: "Согласен на связь с SafeTech по проекту.",
        submit: "Отправить проект SafeTech", sending: "Отправка...", sent: "Проект отправлен!",
        error: "Ошибка отправки. Проверьте соединение.",
        disclaimer: "Важно: AI предлагает лишь редактируемый черновик. Это приблизительное 2D-планирование. По фото нельзя определить масштаб, высоту стен, оптику или реальные слепые зоны. Укажите измеренную ширину и проверьте на объекте.",
        tip: "Выберите инструмент и нажмите на план. Стена строится по двум точкам. Завершите контур кнопкой «Завершить зону». Перетаскивайте камеры пальцем или мышью.",
        fov: "Угол обзора (°)", range: "Дальность (м)", angle: "Направление (°)",
        height: "Высота монтажа (м)", lens: "Объектив (мм)", sensor: "Ширина сенсора (мм)",
        clearConfirm: "Удалить весь проект?", cameraType: "Тип камеры",
        view: "Приблизительный угол обзора", aiTitle: "AI-проект размещения камер",
        aiRun: "Предложить камеры с AI", aiWorking: "AI анализирует изображение...",
        aiConsent: "Согласен передать план/фото в OpenAI только для подготовки чернового проекта.",
        scaleConfirmed: "Фактическая ширина плана измерена (иначе результат концептуальный)",
        aiApply: "Применить предложенную схему", aiDiscard: "Отклонить проект",
        aiReplace: "Существующие камеры, стены и зона будут заменены. Продолжить?",
        aiCount: "Предложено камер", aiReliability: "Оценка AI",
        aiUnavailable: "AI недоступен или отключён. Ручное планирование продолжает работать.",
        aiError: "Не удалось обработать ответ AI. Загрузите более чёткий план или продолжите вручную.",
        aiOnly: "AI создаёт только редактируемый черновик. Проверяйте освещение, высоты и покрытие на объекте.",
        photograph: "Фото хранится локально, пока вы не дадите согласие на AI-анализ или отправку заявки.",
        stepPlan: "Загрузите план", stepLayout: "Разместите камеры", stepSend: "Отправьте на оценку",
        emptyTitle: "Рабочая область готова",
        emptyText: "Загрузите план/фото или начните размещать камеры прямо на пустой сетке.",
        activeTool: "Активный инструмент", fileError: "Допустимы PNG, JPEG или WebP до 5 МБ.",
        jsonError: "JSON-проект повреждён или имеет неверный формат.",
        planLoaded: "План загружен — отметьте стены, зону контроля и камеры.",
        recording: "Запись и NVR", storage: "Требуемый HDD", bandwidth: "Входящий поток", nvrOk: "NVR совместим", nvrBad: "Параметры NVR недостаточны",
        days: "Дни", reserve: "Резерв", nvrChannels: "Каналы NVR", incoming: "Входящие Mbps", sata: "Отсеки SATA", maxHdd: "Макс. HDD TB",
        recordMode: "Режим записи", hoursDay: "Часов/день", motion: "Движение", autoBitrate: "Mbps (0 = авто)",
    },
} as const;

function clamp(n: number, low: number, high: number) {
    return Math.max(low, Math.min(high, Number.isFinite(n) ? n : low));
}
function cross(a: Point, b: Point) { return a.x * b.y - a.y * b.x; }
function subtract(a: Point, b: Point): Point { return { x: a.x - b.x, y: a.y - b.y }; }
function rayHit(a: Point, ray: Point, wall: Wall): number | null {
    const b = { x: wall.ax, y: wall.ay }, s = { x: wall.bx - wall.ax, y: wall.by - wall.ay };
    const den = cross(ray, s);
    if (Math.abs(den) < 1e-8) return null;
    const diff = subtract(b, a), t = cross(diff, s) / den, u = cross(diff, ray) / den;
    return t > 0.001 && u >= 0 && u <= 1 ? t : null;
}
const borders: Wall[] = [
    { ax: 0, ay: 0, bx: W, by: 0 }, { ax: W, ay: 0, bx: W, by: H },
    { ax: W, ay: H, bx: 0, by: H }, { ax: 0, ay: H, bx: 0, by: 0 },
];
function endpoint(camera: Camera, angle: number, layout: Layout): Point {
    const ray = { x: Math.cos(angle), y: Math.sin(angle) };
    let dist = camera.range * W / layout.widthMeters;
    for (const wall of [...layout.walls, ...borders]) {
        const t = rayHit(camera, ray, wall);
        if (t !== null) dist = Math.min(dist, t);
    }
    return { x: clamp(camera.x + ray.x * dist, 0, W), y: clamp(camera.y + ray.y * dist, 0, H) };
}
function inPolygon(p: Point, polygon: Point[]): boolean {
    let inside = false;
    for (let i = 0, j = polygon.length - 1; i < polygon.length; j = i++) {
        const a = polygon[i], b = polygon[j];
        if ((a.y > p.y) !== (b.y > p.y) &&
            p.x < (b.x - a.x) * (p.y - a.y) / (b.y - a.y) + a.x) inside = !inside;
    }
    return inside;
}
function visible(p: Point, c: Camera, layout: Layout): boolean {
    const delta = subtract(p, c), length = Math.hypot(delta.x, delta.y);
    if (length > c.range * W / layout.widthMeters || length < 0.01) return length < 0.01;
    const direction = c.direction * Math.PI / 180;
    const difference = Math.atan2(Math.sin(Math.atan2(delta.y, delta.x) - direction),
        Math.cos(Math.atan2(delta.y, delta.x) - direction));
    if (Math.abs(difference) > c.fov * Math.PI / 360) return false;
    const ray = { x: delta.x / length, y: delta.y / length };
    return layout.walls.every((wall) => {
        const hit = rayHit(c, ray, wall);
        return hit === null || hit >= length - 0.01;
    });
}
type Analysis = { percent: number | null; blind: Point[]; count: number };
function analyse(layout: Layout): Analysis {
    if (layout.area.length < 3) return { percent: null, blind: [], count: 0 };
    const blind: Point[] = [];
    let total = 0, covered = 0;
    for (let y = 12; y < H; y += 24) for (let x = 12; x < W; x += 24) {
        const p = { x, y };
        if (!inPolygon(p, layout.area)) continue;
        total++;
        if (layout.cameras.some((c) => visible(p, c, layout))) covered++;
        else blind.push(p);
    }
    return { percent: total ? Math.round(covered * 100 / total) : null, blind, count: total };
}
function readFile(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(new Error("File read failed"));
        reader.readAsDataURL(file);
    });
}
function imageDataToBlob(dataUrl: string): Blob {
    // fetch(data:) is blocked by the site CSP connect-src; decode locally.
    const separator = dataUrl.indexOf(",");
    const match = /^data:(image\/(?:png|jpeg|webp));base64$/i.exec(dataUrl.slice(0, separator));
    if (separator < 0 || !match) throw new Error("Invalid image data");
    const binary = atob(dataUrl.slice(separator + 1));
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return new Blob([bytes], { type: match[1].toLowerCase() });
}
function download(name: string, blob: Blob) {
    const url = URL.createObjectURL(blob), a = document.createElement("a");
    a.href = url; a.download = name; document.body.append(a); a.click(); a.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
function cleanLayout(data: unknown): Layout {
    if (!data || typeof data !== "object") throw new Error("Invalid design");
    const p = data as Partial<Layout>;
    if (!Array.isArray(p.cameras) || !Array.isArray(p.walls) || !Array.isArray(p.area))
        throw new Error("Invalid design");
    const point = (value: unknown): Point => {
        const q = value as Point;
        return { x: clamp(Number(q?.x), 0, W), y: clamp(Number(q?.y), 0, H) };
    };
    return {
        version: 1, widthMeters: clamp(Number(p.widthMeters), 1, 500),
        cameras: p.cameras.slice(0, 128).map((camera, i) => ({
            ...point(camera), id: String(camera.id || i), direction: clamp(Number(camera.direction), 0, 360),
            fov: clamp(Number(camera.fov), 15, 180), range: clamp(Number(camera.range), 1, 100),
            kind: kinds.includes(camera.kind) ? camera.kind : "bullet",
            height: clamp(Number(camera.height), 1, 20), lens: clamp(Number(camera.lens), 1, 20),
            sensor: clamp(Number(camera.sensor), 2, 20),
            megapixels: clamp(Number(camera.megapixels || 4), 1, 64), fps: clamp(Number(camera.fps || 15), 1, 60),
            codec: ["h264", "h265", "h265plus"].includes(camera.codec) ? camera.codec : "h265",
            bitrateMbps: clamp(Number(camera.bitrateMbps || 0), 0, 128), audioMbps: clamp(Number(camera.audioMbps || 0), 0, 1),
            recordingMode: ["continuous", "schedule", "motion"].includes(camera.recordingMode) ? camera.recordingMode : "continuous",
            hoursPerDay: clamp(Number(camera.hoursPerDay || 24), 0, 24), motionPercent: clamp(Number(camera.motionPercent || 35), 0, 100),
        })),
        walls: p.walls.slice(0, 256).map((w) => ({
            ax: point({ x: w.ax, y: w.ay }).x, ay: point({ x: w.ax, y: w.ay }).y,
            bx: point({ x: w.bx, y: w.by }).x, by: point({ x: w.bx, y: w.by }).y,
        })),
        area: p.area.slice(0, 80).map(point),
        rooms: Array.isArray(p.rooms) ? p.rooms.slice(0, 20).filter((room) => Array.isArray(room.polygon))
            .map((room) => ({ name: String(room.name || "").slice(0, 70), polygon: room.polygon.slice(0, 20).map(point) })) : [],
        recordingDays: clamp(Number(p.recordingDays || 30), 1, 365),
        storageReservePercent: clamp(Number(p.storageReservePercent ?? 20), 0, 100),
        recorder: {
            channels: clamp(Number(p.recorder?.channels || 8), 1, 256),
            incomingBandwidthMbps: clamp(Number(p.recorder?.incomingBandwidthMbps || 80), 1, 2048),
            sataBays: clamp(Number(p.recorder?.sataBays || 1), 1, 32),
            maxDiskTb: clamp(Number(p.recorder?.maxDiskTb || 8), 1, 30),
            raid: ["none", "raid1", "raid5"].includes(p.recorder?.raid || "") ? p.recorder!.raid : "none",
        },
    };
}

export default function CameraPlanner() {
    const { locale } = useLocalization();
    const t = copy[locale as keyof typeof copy] || copy.ka;
    const canvas = useRef<HTMLCanvasElement>(null);
    const cameraEditStarted = useRef(false);
    const [layout, setLayout] = useState<Layout>(initial);
    const [background, setBackground] = useState<string>("");
    const [bgImage, setBgImage] = useState<HTMLImageElement | null>(null);
    const [mode, setMode] = useState<Mode>("camera");
    const [selected, setSelected] = useState<string | null>(null);
    const [wallStart, setWallStart] = useState<Point | null>(null);
    const [areaDraft, setAreaDraft] = useState<Point[]>([]);
    const [history, setHistory] = useState<Layout[]>([]);
    const [dragging, setDragging] = useState<string | null>(null);
    const [hydrated, setHydrated] = useState(false);
    const [status, setStatus] = useState("");
    const [sending, setSending] = useState(false);
    const [title, setTitle] = useState("");
    const [name, setName] = useState("");
    const [phone, setPhone] = useState("");
    const [email, setEmail] = useState("");
    const [privacy, setPrivacy] = useState(false);
    const [aiConsent, setAiConsent] = useState(false);
    const [scaleConfirmed, setScaleConfirmed] = useState(false);
    const [aiWorking, setAiWorking] = useState(false);
    const [aiDraft, setAiDraft] = useState<AiDraft | null>(null);
    const analysis = useMemo(() => analyse(layout), [layout]);
    const system = useMemo(() => calculateCameraSystem(layout.cameras, layout.recordingDays, layout.storageReservePercent, layout.recorder), [layout.cameras, layout.recordingDays, layout.storageReservePercent, layout.recorder]);
    const active = layout.cameras.find((c) => c.id === selected) || null;
    const isWorkspaceEmpty = !background && !layout.cameras.length
        && !layout.walls.length && !layout.area.length && !areaDraft.length;
    const button = "rounded-xl border border-slate-600 px-4 py-3 text-sm font-semibold transition hover:border-amber-400";
    const field = "w-full rounded-xl border border-slate-600 bg-slate-900 p-3 text-slate-100 outline-none focus:border-amber-400";
    const pushHistory = useCallback(() => setHistory((previous) => [...previous.slice(-29), layout]), [layout]);
    const beginCameraEdit = () => {
        if (cameraEditStarted.current) return;
        pushHistory();
        cameraEditStarted.current = true;
    };
    const endCameraEdit = () => { cameraEditStarted.current = false; };

    useEffect(() => {
        const timer = window.setTimeout(() => {
            try {
                const saved = localStorage.getItem("safetech-camera-planner-v1");
                if (saved) {
                    const parsed = JSON.parse(saved);
                    setLayout(cleanLayout(parsed.layout));
                    if (typeof parsed.background === "string") setBackground(parsed.background);
                }
            } catch { /* Corrupt/quota-limited browser storage must not block the planner. */ }
            setHydrated(true);
        }, 0);
        return () => window.clearTimeout(timer);
    }, []);
    useEffect(() => {
        if (!hydrated) return;
        try {
            localStorage.setItem("safetech-camera-planner-v1", JSON.stringify({
                layout, background: background.length < 1200000 ? background : "",
            }));
        } catch { /* Large photos belong in explicit JSON exports. */ }
    }, [layout, background, hydrated]);
    useEffect(() => {
        if (!background) {
            const timer = window.setTimeout(() => setBgImage(null), 0);
            return () => window.clearTimeout(timer);
        }
        const image = new window.Image();
        image.onload = () => setBgImage(image);
        image.onerror = () => setBgImage(null);
        image.src = background;
    }, [background]);

    const render = useCallback((ctx: CanvasRenderingContext2D, withBlind: boolean) => {
        ctx.clearRect(0, 0, W, H);
        ctx.fillStyle = "#f8fafc"; ctx.fillRect(0, 0, W, H);
        if (bgImage) {
            const ratio = Math.min(W / bgImage.width, H / bgImage.height);
            const iw = bgImage.width * ratio, ih = bgImage.height * ratio;
            ctx.drawImage(bgImage, (W - iw) / 2, (H - ih) / 2, iw, ih);
            ctx.fillStyle = "#ffffff22"; ctx.fillRect(0, 0, W, H);
        }
        ctx.strokeStyle = "#64748b24"; ctx.lineWidth = 1;
        for (let x = 0; x <= W; x += 25) {
            ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, H); ctx.stroke();
        }
        for (let y = 0; y <= H; y += 25) {
            ctx.beginPath(); ctx.moveTo(0, y); ctx.lineTo(W, y); ctx.stroke();
        }
        const polygon = (points: Point[]) => {
            if (!points.length) return;
            ctx.beginPath(); ctx.moveTo(points[0].x, points[0].y);
            for (const point of points.slice(1)) ctx.lineTo(point.x, point.y);
            ctx.closePath();
        };
        if (layout.area.length >= 3) {
            polygon(layout.area); ctx.fillStyle = "#22c55e13"; ctx.fill();
            ctx.strokeStyle = "#16a34a"; ctx.lineWidth = 3; ctx.stroke();
            if (withBlind) {
                ctx.fillStyle = "#ef444459";
                for (const point of analysis.blind) ctx.fillRect(point.x - 12, point.y - 12, 24, 24);
            }
        }
        for (const room of layout.rooms || []) {
            if (room.polygon.length < 3) continue;
            polygon(room.polygon);
            ctx.strokeStyle = "#0d9488"; ctx.lineWidth = 1.5; ctx.setLineDash([5, 4]);
            ctx.stroke(); ctx.setLineDash([]);
            const center = room.polygon.reduce((acc, p) => ({ x: acc.x + p.x, y: acc.y + p.y }), { x: 0, y: 0 });
            ctx.font = "bold 13px sans-serif"; ctx.textAlign = "center"; ctx.textBaseline = "middle";
            ctx.fillStyle = "#0f766e";
            ctx.fillText(room.name, center.x / room.polygon.length, center.y / room.polygon.length, 140);
        }
        for (const c of layout.cameras) {
            const steps = 36, begin = (c.direction - c.fov / 2) * Math.PI / 180;
            const points: Point[] = [c];
            for (let i = 0; i <= steps; i++)
                points.push(endpoint(c, begin + c.fov * Math.PI / 180 * i / steps, layout));
            polygon(points); ctx.fillStyle = "#f59e0b41"; ctx.fill();
            ctx.strokeStyle = "#d97706"; ctx.lineWidth = c.id === selected ? 3 : 1.5; ctx.stroke();
        }
        ctx.lineCap = "round";
        for (const wall of layout.walls) {
            ctx.beginPath(); ctx.moveTo(wall.ax, wall.ay); ctx.lineTo(wall.bx, wall.by);
            ctx.strokeStyle = "#1e293b"; ctx.lineWidth = 6; ctx.stroke();
        }
        if (wallStart) {
            ctx.beginPath(); ctx.arc(wallStart.x, wallStart.y, 6, 0, Math.PI * 2);
            ctx.fillStyle = "#0f172a"; ctx.fill();
        }
        if (areaDraft.length) {
            ctx.beginPath(); ctx.moveTo(areaDraft[0].x, areaDraft[0].y);
            for (const p of areaDraft.slice(1)) ctx.lineTo(p.x, p.y);
            ctx.strokeStyle = "#16a34a"; ctx.lineWidth = 3; ctx.setLineDash([7, 5]); ctx.stroke();
            ctx.setLineDash([]);
            for (const p of areaDraft) {
                ctx.beginPath(); ctx.arc(p.x, p.y, 5, 0, Math.PI * 2); ctx.fillStyle = "#16a34a"; ctx.fill();
            }
        }
        layout.cameras.forEach((c, i) => {
            ctx.beginPath(); ctx.arc(c.x, c.y, c.id === selected ? 15 : 12, 0, Math.PI * 2);
            ctx.fillStyle = c.id === selected ? "#1d4ed8" : "#0f172a"; ctx.fill();
            ctx.lineWidth = 2; ctx.strokeStyle = "#fff"; ctx.stroke();
            const a = c.direction * Math.PI / 180;
            ctx.beginPath(); ctx.moveTo(c.x, c.y);
            ctx.lineTo(c.x + Math.cos(a) * 22, c.y + Math.sin(a) * 22);
            ctx.strokeStyle = "#f59e0b"; ctx.lineWidth = 4; ctx.stroke();
            ctx.font = "bold 13px sans-serif"; ctx.fillStyle = "#fff";
            ctx.textAlign = "center"; ctx.textBaseline = "middle";
            ctx.fillText(String(i + 1), c.x, c.y);
        });
    }, [bgImage, layout, analysis, selected, wallStart, areaDraft]);
    useEffect(() => {
        const ctx = canvas.current?.getContext("2d");
        if (ctx) render(ctx, true);
    }, [render]);

    function coords(event: PointerEvent<HTMLCanvasElement>): Point {
        const box = event.currentTarget.getBoundingClientRect();
        return {
            x: clamp((event.clientX - box.left) * W / box.width, 0, W),
            y: clamp((event.clientY - box.top) * H / box.height, 0, H),
        };
    }
    function pointerDown(event: PointerEvent<HTMLCanvasElement>) {
        const p = coords(event);
        const near = [...layout.cameras].reverse().find((c) => Math.hypot(c.x - p.x, c.y - p.y) < 20);
        if (near && (mode === "select" || mode === "camera")) {
            pushHistory(); setSelected(near.id); setDragging(near.id);
            event.currentTarget.setPointerCapture(event.pointerId);
            return;
        }
        if (mode === "select") { setSelected(null); return; }
        if (mode === "camera" && layout.cameras.length < 128) {
            pushHistory();
            const newCamera: Camera = { ...p, id: crypto.randomUUID(), direction: 0, fov: 90,
                range: 18, kind: "bullet", height: 3, lens: 2.8, sensor: 5.6, megapixels: 4, fps: 15,
                codec: "h265", bitrateMbps: 0, audioMbps: 0, recordingMode: "continuous", hoursPerDay: 24, motionPercent: 35 };
            setLayout((value) => ({ ...value, cameras: [...value.cameras, newCamera] }));
            setSelected(newCamera.id);
        }
        if (mode === "wall") {
            if (!wallStart) setWallStart(p);
            else if (layout.walls.length < 256) {
                pushHistory();
                setLayout((value) => ({ ...value,
                    walls: [...value.walls, { ax: wallStart.x, ay: wallStart.y, bx: p.x, by: p.y }] }));
                setWallStart(null);
            }
        }
        if (mode === "area" && areaDraft.length < 80) setAreaDraft((value) => [...value, p]);
    }
    function pointerMove(event: PointerEvent<HTMLCanvasElement>) {
        if (!dragging) return;
        const p = coords(event);
        setLayout((value) => ({ ...value, cameras: value.cameras.map((c) =>
            c.id === dragging ? { ...c, ...p } : c) }));
    }
    function editCamera(key: keyof Camera, value: number | string) {
        if (!active) return;
        setLayout((old) => ({ ...old, cameras: old.cameras.map((c) =>
            c.id === active.id ? { ...c, [key]: value } : c) }));
    }
    async function handlePhoto(file?: File) {
        if (!file) return;
        if (!["image/png", "image/jpeg", "image/webp"].includes(file.type) || file.size > 5 * 1024 * 1024) {
            setStatus(t.fileError); return;
        }
        try { setBackground(await readFile(file)); setAiDraft(null); setAiConsent(false); setStatus(t.planLoaded); }
        catch { setStatus(t.error); }
    }
    async function handleJSON(file?: File) {
        if (!file || file.size > 8 * 1024 * 1024) return;
        try {
            const parsed = JSON.parse(await file.text());
            pushHistory(); setLayout(cleanLayout(parsed.layout || parsed));
            setBackground(typeof parsed.background === "string" && parsed.background.startsWith("data:image/")
                ? parsed.background : "");
            setWallStart(null); setAreaDraft([]); setSelected(null); setAiDraft(null); setStatus("");
        } catch { setStatus(t.jsonError); }
    }
    function exportJSON() {
        download("safetech-camera-plan.json", new Blob(
            [JSON.stringify({ layout, background }, null, 2)], { type: "application/json" }));
    }
    function exportSVG() {
        // SVG preview is intentionally self-contained; the original photo is in the JSON export.
        const tmp = document.createElement("canvas"); tmp.width = W; tmp.height = H;
        const ctx = tmp.getContext("2d"); if (!ctx) return;
        render(ctx, true);
        const picture = tmp.toDataURL("image/png");
        const markup = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="600" viewBox="0 0 900 600"><image width="900" height="600" href="' + picture + '"/></svg>';
        download("safetech-camera-plan.svg", new Blob([markup], { type: "image/svg+xml" }));
    }
    // The model uses normalized SOURCE-IMAGE points. Preserve the contain fit
    // used by render(): positions must account for letterboxing on Canvas.
    function imageToCanvas(p: Point): Point {
        if (!bgImage) return { x: clamp(p.x * W / 1000, 0, W), y: clamp(p.y * H / 1000, 0, H) };
        const ratio = Math.min(W / bgImage.width, H / bgImage.height);
        const iw = bgImage.width * ratio, ih = bgImage.height * ratio;
        return {
            x: clamp((W - iw) / 2 + p.x * iw / 1000, 0, W),
            y: clamp((H - ih) / 2 + p.y * ih / 1000, 0, H),
        };
    }
    async function runAi() {
        if (!background || !bgImage || !aiConsent || aiWorking) return;
        setAiWorking(true); setAiDraft(null); setStatus("");
        try {
            const blob = imageDataToBlob(background);
            if (blob.size > 5 * 1024 * 1024) throw new Error("Image too large");
            const form = new FormData();
            const ext = blob.type === "image/png" ? "png" : blob.type === "image/webp" ? "webp" : "jpg";
            form.set("image", blob, "floorplan." + ext);
            form.set("width_meters", String(layout.widthMeters));
            form.set("scale_confirmed", scaleConfirmed ? "1" : "0");
            form.set("ai_consent", "1");
            form.set("locale", locale === "en" || locale === "ru" ? locale : "ka");
            const res = await fetch("/api/camera-plans/vision", {
                method: "POST", body: form, signal: AbortSignal.timeout(90000),
            });
            if (!res.ok) {
                setStatus(res.status === 503 || res.status === 429 ? t.aiUnavailable : t.aiError);
                return;
            }
            const payload: { data?: AiDraft } = await res.json();
            if (!payload.data || !Array.isArray(payload.data.cameras)
                || !Array.isArray(payload.data.walls) || !Array.isArray(payload.data.area)
                || !Array.isArray(payload.data.rooms)) {
                setStatus(t.aiError); return;
            }
            setAiDraft(payload.data);
        } catch {
            setStatus(t.aiError);
        } finally {
            setAiWorking(false);
        }
    }
    function applyAiDraft() {
        if (!aiDraft || !bgImage) return;
        if ((layout.cameras.length || layout.walls.length || layout.area.length)
            && !window.confirm(t.aiReplace)) return;
        pushHistory();
        const walls = aiDraft.walls.map((wall) => {
            const a = imageToCanvas({ x: wall.ax, y: wall.ay });
            const b = imageToCanvas({ x: wall.bx, y: wall.by });
            return { ax: a.x, ay: a.y, bx: b.x, by: b.y };
        });
        const area = aiDraft.area.map(imageToCanvas);
        const rooms = aiDraft.rooms.map((room) => ({ name: room.name, polygon: room.polygon.map(imageToCanvas) }));
        const cameras: Camera[] = aiDraft.cameras.map((camera) => ({
            ...imageToCanvas(camera),
            id: crypto.randomUUID(), direction: clamp(camera.direction, 0, 360),
            fov: 90, range: 18, kind: camera.kind, height: 3, lens: 2.8, sensor: 5.6,
            megapixels: 4, fps: 15, codec: "h265", bitrateMbps: 0, audioMbps: 0,
            recordingMode: "continuous", hoursPerDay: 24, motionPercent: 35,
        }));
        setLayout((current) => ({ ...current, cameras, walls, area, rooms }));
        setAiDraft(null); setSelected(null); setAreaDraft([]); setWallStart(null);
        setMode("select"); setStatus(t.aiOnly);
    }
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSending(true); setStatus("");
        try {
            const data = new FormData();
            data.set("title", title); data.set("contact_name", name);
            data.set("contact_phone", phone); data.set("contact_email", email);
            data.set("privacy", privacy ? "1" : "0");
            data.set("layout", JSON.stringify(layout));
            if (background.startsWith("data:image/")) {
                const blob = imageDataToBlob(background);
                const extension = blob.type === "image/png" ? "png" : blob.type === "image/webp" ? "webp" : "jpg";
                data.set("image", blob, "floorplan." + extension);
            }
            const response = await fetch("/api/camera-plans", { method: "POST", body: data });
            if (!response.ok) throw new Error("Submission error " + response.status);
            // Count only a successfully accepted plan, never a button click or
            // failed request. Analytics helpers respect marketing consent and
            // send no contact details or uploaded plan to tracking providers.
            trackEvent("generate_lead", {
                form_source: "camera-planner",
                service_slug: "security-camera-installation",
                camera_count: layout.cameras.length,
            });
            trackLeadCreated("camera-planner", "security-camera-installation");
            setStatus(t.sent); setPrivacy(false);
        } catch { setStatus(t.error); }
        finally { setSending(false); }
    }

    return (
        <div className="mx-auto max-w-7xl px-4 pb-20 pt-28 text-slate-100 sm:px-8">
            <header className="rounded-3xl bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 p-7 shadow-2xl sm:p-12">
                <p className="mb-3 font-bold uppercase tracking-widest text-amber-400">SafeTech · CCTV Designer</p>
                <h1 className="text-3xl font-bold sm:text-5xl">{t.title}</h1>
                <p className="mt-4 max-w-3xl text-slate-300">{t.subtitle}</p>
                <ol className="mt-8 grid gap-3 sm:grid-cols-3" aria-label={t.title}>
                    {[t.stepPlan, t.stepLayout, t.stepSend].map((step, index) => (
                        <li className="flex items-center gap-3 rounded-2xl border border-slate-600/70 bg-slate-950/35 px-4 py-3 text-sm font-semibold" key={step}>
                            <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-amber-400 font-bold text-slate-950">
                                {index + 1}
                            </span>
                            {step}
                        </li>
                    ))}
                </ol>
            </header>
            <div className="mt-7 grid gap-7 xl:grid-cols-[minmax(0,1fr)_330px]">
                <section className="min-w-0 space-y-5 rounded-3xl border border-slate-700 bg-slate-900 p-4 sm:p-6">
                    <div className="flex flex-wrap items-center gap-2">
                        <label className={button + " cursor-pointer bg-amber-500 text-slate-950"}>
                            {t.upload}<input className="sr-only" type="file" accept="image/png,image/jpeg,image/webp"
                                onChange={(e) => { void handlePhoto(e.target.files?.[0]); e.target.value = ""; }} />
                        </label>
                        {background ? (
                            <span className="rounded-full border border-emerald-400/30 bg-emerald-400/10 px-3 py-2 text-xs font-semibold text-emerald-300">
                                {t.planLoaded}
                            </span>
                        ) : null}
                        <label className={button + " cursor-pointer"}>
                            {t.import}<input className="sr-only" type="file" accept=".json,application/json"
                                onChange={(e) => { void handleJSON(e.target.files?.[0]); e.target.value = ""; }} />
                        </label>
                    </div>
                    <section className="space-y-3 rounded-2xl border border-amber-500/40 bg-slate-800/80 p-5">
                        <h2 className="text-lg font-bold text-amber-300">{t.aiTitle}</h2>
                        <p className="text-sm text-slate-300">{t.aiOnly}</p>
                        <label className="flex gap-3 text-sm leading-relaxed">
                            <input type="checkbox" checked={scaleConfirmed}
                                onChange={(e) => setScaleConfirmed(e.target.checked)} />
                            <span>{t.scaleConfirmed}</span>
                        </label>
                        <label className="flex gap-3 text-sm leading-relaxed">
                            <input type="checkbox" checked={aiConsent}
                                onChange={(e) => setAiConsent(e.target.checked)} />
                            <span>{t.aiConsent}</span>
                        </label>
                        <button type="button" disabled={!bgImage || !aiConsent || aiWorking}
                            className="w-full rounded-xl bg-amber-500 p-3 font-bold text-slate-950 disabled:opacity-40"
                            onClick={() => { void runAi(); }}>
                            {aiWorking ? t.aiWorking : t.aiRun}
                        </button>
                        {aiDraft && (
                            <div className="space-y-3 rounded-xl border border-amber-500/40 p-4" aria-live="polite">
                                <p className="font-semibold">{t.aiCount}: {aiDraft.suggested_count}</p>
                                <p className="text-sm">{t.aiReliability}: {aiDraft.confidence} · {aiDraft.image_type}</p>
                                <p className="text-sm">{aiDraft.summary}</p>
                                <p className="text-sm text-teal-300">{aiDraft.rooms.map((r) => r.name).join(" · ")}</p>
                                <p className="text-sm text-amber-300">{aiDraft.caution}</p>
                                <ul className="list-inside list-disc text-sm text-slate-300">
                                    {aiDraft.notes.map((note, index) => <li key={index}>{note}</li>)}
                                </ul>
                                <ol className="list-inside list-decimal text-sm text-slate-300">
                                    {aiDraft.cameras.map((cam, index) => <li key={index}>{cam.reason}</li>)}
                                </ol>
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" className={button + " border-amber-400 text-amber-300"}
                                        onClick={applyAiDraft}>{t.aiApply}</button>
                                    <button type="button" className={button}
                                        onClick={() => setAiDraft(null)}>{t.aiDiscard}</button>
                                </div>
                            </div>
                        )}
                    </section>
                    <div className="flex flex-wrap gap-2">
                        {(["camera", "select", "wall", "area"] as Mode[]).map((item) => (
                            <button key={item} type="button" onClick={() => { setMode(item); setWallStart(null); }}
                                className={button + (mode === item ? " border-amber-400 bg-amber-500/20 text-amber-300" : "")}>
                                {t[item]}</button>
                        ))}
                    </div>
                    <p className="rounded-xl border border-slate-700 bg-slate-950/40 px-4 py-3 text-sm text-slate-300">
                        <span className="font-semibold text-amber-300">{t.activeTool}:</span>{" "}
                        {t[mode]}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={button} disabled={areaDraft.length < 3}
                            onClick={() => { if (areaDraft.length < 3) return; pushHistory();
                                setLayout((prev) => ({ ...prev, area: areaDraft })); setAreaDraft([]); setMode("select"); }}>
                            {t.close}</button>
                        <button type="button" className={button} disabled={!history.length}
                            onClick={() => { const prev = history[history.length - 1]; if (!prev) return;
                                setHistory((v) => v.slice(0, -1)); setLayout(prev); setWallStart(null); setAreaDraft([]); }}>
                            {t.undo}</button>
                        <button type="button" className={button} onClick={() => {
                            if (window.confirm(t.clearConfirm)) { pushHistory(); setAiDraft(null); setLayout(initial);
                                setBackground(""); setAreaDraft([]); setWallStart(null); setSelected(null); }
                        }}>{t.clear}</button>
                    </div>
                    <p className="text-sm leading-relaxed text-slate-300">{t.tip}</p>
                    <div className="relative overflow-hidden rounded-2xl border-2 border-amber-400/40 bg-slate-50 shadow-inner">
                        <canvas ref={canvas} width={W} height={H}
                            aria-label={t.title} role="img"
                            className="w-full touch-none bg-slate-50"
                            onPointerDown={pointerDown} onPointerMove={pointerMove}
                            onPointerUp={() => setDragging(null)} onPointerCancel={() => setDragging(null)}
                            style={{ aspectRatio: "3 / 2" }} />
                        {isWorkspaceEmpty ? (
                            <div className="pointer-events-none absolute inset-0 flex items-center justify-center bg-gradient-to-br from-white/88 via-slate-50/78 to-amber-50/75 p-6 text-center">
                                <div className="max-w-md rounded-3xl border border-slate-300/80 bg-white/90 px-6 py-7 text-slate-900 shadow-xl backdrop-blur-sm">
                                    <span className="mx-auto inline-flex size-12 items-center justify-center rounded-2xl bg-amber-400 text-2xl font-black">+</span>
                                    <h2 className="mt-4 text-xl font-bold">{t.emptyTitle}</h2>
                                    <p className="mt-2 text-sm leading-6 text-slate-600">{t.emptyText}</p>
                                </div>
                            </div>
                        ) : null}
                    </div>
                    <p className="text-xs text-slate-400">{t.photograph}</p>
                    <label className="block space-y-2 text-sm font-semibold">
                        <span>{t.width}: {layout.widthMeters} m</span>
                        <input className="w-full accent-amber-400" type="range" min="1" max="100" step=".5"
                            value={layout.widthMeters} onChange={(e) => setLayout((v) => ({
                                ...v, widthMeters: Number(e.target.value) }))} />
                        <input className={field} type="number" min="1" max="500" step=".5"
                            aria-label={t.width}
                            value={layout.widthMeters} onChange={(e) => setLayout((v) => ({
                                ...v, widthMeters: clamp(Number(e.target.value), 1, 500) }))} />
                    </label>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-2xl bg-slate-800 p-5"><p className="text-sm text-slate-400">{t.count}</p>
                            <strong className="text-3xl text-amber-400">{layout.cameras.length}</strong></div>
                        <div className="rounded-2xl bg-slate-800 p-5"><p className="text-sm text-slate-400">{t.walls}</p>
                            <strong className="text-3xl text-amber-400">{layout.walls.length}</strong></div>
                        <div className="rounded-2xl bg-slate-800 p-5"><p className="text-sm text-slate-400">{t.covered}</p>
                            <strong className="text-3xl text-amber-400">
                                {analysis.percent === null ? "—" : String(analysis.percent) + "%"}</strong></div>
                    </div>
                    <p className="text-sm text-slate-300">
                        {analysis.percent === null ? t.noArea : t.blind + ": " + String(100 - analysis.percent) + "%"}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={button} onClick={exportJSON}>{t.save}</button>
                        <button type="button" className={button} onClick={exportSVG}>{t.image}</button>
                    </div>
                </section>
                <aside className="space-y-5 xl:sticky xl:top-28">
                    <section className="rounded-3xl border border-slate-700 bg-slate-900 p-6">
                        <h2 className="mb-4 text-xl font-bold">{t.preview}</h2>
                        {!active ? <p className="text-slate-400">{t.camera}</p> : (
                            <div className="space-y-4">
                                <label className="block space-y-2 text-sm"><span>{t.cameraType}</span>
                                    <select className={field} value={active.kind}
                                        onFocus={beginCameraEdit}
                                        onBlur={endCameraEdit}
                                        onChange={(e) => editCamera("kind", e.target.value)}>
                                        {kinds.map((kind) => <option key={kind} value={kind}>{kind}</option>)}
                                    </select></label>
                                <div className="grid grid-cols-2 gap-3">
                                    <label className="block space-y-2 text-sm"><span>MP</span><input className={field} type="number" min="1" max="64" step="1" value={active.megapixels} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("megapixels", clamp(Number(e.target.value), 1, 64))} /></label>
                                    <label className="block space-y-2 text-sm"><span>FPS</span><input className={field} type="number" min="1" max="60" step="1" value={active.fps} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("fps", clamp(Number(e.target.value), 1, 60))} /></label>
                                    <label className="block space-y-2 text-sm"><span>Codec</span><select className={field} value={active.codec} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("codec", e.target.value)}><option value="h264">H.264</option><option value="h265">H.265</option><option value="h265plus">H.265+</option></select></label>
                                    <label className="block space-y-2 text-sm"><span>{t.autoBitrate}</span><input className={field} type="number" min="0" max="128" step=".1" value={active.bitrateMbps} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("bitrateMbps", clamp(Number(e.target.value), 0, 128))} /></label>
                                    <label className="block space-y-2 text-sm"><span>{t.recordMode}</span><select className={field} value={active.recordingMode} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("recordingMode", e.target.value)}><option value="continuous">24/7</option><option value="schedule">Schedule</option><option value="motion">Motion</option></select></label>
                                    {active.recordingMode !== "continuous" ? <label className="block space-y-2 text-sm"><span>{t.hoursDay}</span><input className={field} type="number" min="0" max="24" step=".5" value={active.hoursPerDay} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("hoursPerDay", clamp(Number(e.target.value), 0, 24))} /></label> : null}
                                    {active.recordingMode === "motion" ? <label className="block space-y-2 text-sm"><span>{t.motion} %</span><input className={field} type="number" min="0" max="100" step="1" value={active.motionPercent} onFocus={beginCameraEdit} onBlur={endCameraEdit} onChange={(e) => editCamera("motionPercent", clamp(Number(e.target.value), 0, 100))} /></label> : null}
                                </div>
                                {([
                                    ["direction", t.angle, 0, 360, 1],
                                    ["fov", t.fov, 15, 180, 1],
                                    ["range", t.range, 1, 100, 1],
                                    ["height", t.height, 1, 20, .1],
                                ] as [keyof Camera, string, number, number, number][]).map(([key, label, min, max, step]) => (
                                    <label className="block space-y-2 text-sm" key={key}>
                                        <span>{label}: {active[key]}</span>
                                        <input className="w-full accent-amber-400" type="range" min={min} max={max}
                                            step={step} value={Number(active[key])}
                                            onBlur={endCameraEdit}
                                            onPointerDown={beginCameraEdit} onPointerUp={endCameraEdit}
                                            onKeyDown={(event) => {
                                                if (event.key.startsWith("Arrow") || ["PageUp", "PageDown", "Home", "End"].includes(event.key)) {
                                                    beginCameraEdit();
                                                }
                                            }}
                                            onKeyUp={endCameraEdit}
                                            onChange={(e) => editCamera(key, Number(e.target.value))} /></label>
                                ))}
                                {([
                                    ["lens", t.lens, 1, 20],
                                    ["sensor", t.sensor, 2, 20],
                                ] as [keyof Camera, string, number, number][]).map(([key, label, min, max]) => (
                                    <label className="block space-y-2 text-sm" key={key}><span>{label}</span>
                                        <input className={field} type="number" min={min} max={max} step=".1"
                                            onFocus={beginCameraEdit} onBlur={endCameraEdit}
                                            value={Number(active[key])} onChange={(e) => {
                                                const n = clamp(Number(e.target.value), min, max);
                                                const lens = key === "lens" ? n : active.lens;
                                                const sensor = key === "sensor" ? n : active.sensor;
                                                const fov = clamp(2 * Math.atan(sensor / (2 * lens)) * 180 / Math.PI, 15, 180);
                                                setLayout((v) => ({ ...v, cameras: v.cameras.map((c) =>
                                                    c.id === active.id ? { ...c, [key]: n, fov } : c) }));
                                            }} /></label>
                                ))}
                                <button type="button" className={button + " w-full text-red-300"}
                                    onClick={() => { pushHistory(); setLayout((v) => ({ ...v,
                                        cameras: v.cameras.filter((c) => c.id !== active.id) })); setSelected(null); }}>
                                    {t.delete}</button>
                            </div>
                        )}
                    </section>
                    <section className="rounded-3xl border border-slate-700 bg-slate-900 p-6">
                        <h2 className="mb-4 text-xl font-bold">{t.recording}</h2>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="space-y-2 text-sm"><span>{t.days}</span><input className={field} type="number" min="1" max="365" value={layout.recordingDays} onChange={(e) => setLayout((v) => ({ ...v, recordingDays: clamp(Number(e.target.value), 1, 365) }))} /></label>
                            <label className="space-y-2 text-sm"><span>{t.reserve} %</span><input className={field} type="number" min="0" max="100" value={layout.storageReservePercent} onChange={(e) => setLayout((v) => ({ ...v, storageReservePercent: clamp(Number(e.target.value), 0, 100) }))} /></label>
                            <label className="space-y-2 text-sm"><span>{t.nvrChannels}</span><input className={field} type="number" min="1" max="256" value={layout.recorder.channels} onChange={(e) => setLayout((v) => ({ ...v, recorder: { ...v.recorder, channels: clamp(Number(e.target.value), 1, 256) } }))} /></label>
                            <label className="space-y-2 text-sm"><span>{t.incoming}</span><input className={field} type="number" min="1" max="2048" value={layout.recorder.incomingBandwidthMbps} onChange={(e) => setLayout((v) => ({ ...v, recorder: { ...v.recorder, incomingBandwidthMbps: clamp(Number(e.target.value), 1, 2048) } }))} /></label>
                            <label className="space-y-2 text-sm"><span>{t.sata}</span><input className={field} type="number" min="1" max="32" value={layout.recorder.sataBays} onChange={(e) => setLayout((v) => ({ ...v, recorder: { ...v.recorder, sataBays: clamp(Number(e.target.value), 1, 32) } }))} /></label>
                            <label className="space-y-2 text-sm"><span>{t.maxHdd}</span><input className={field} type="number" min="1" max="30" value={layout.recorder.maxDiskTb} onChange={(e) => setLayout((v) => ({ ...v, recorder: { ...v.recorder, maxDiskTb: clamp(Number(e.target.value), 1, 30) } }))} /></label>
                            <label className="col-span-2 space-y-2 text-sm"><span>RAID</span><select className={field} value={layout.recorder.raid} onChange={(e) => setLayout((v) => ({ ...v, recorder: { ...v.recorder, raid: e.target.value as RecorderProfile["raid"] } }))}><option value="none">None</option><option value="raid1">RAID 1</option><option value="raid5">RAID 5</option></select></label>
                        </div>
                        <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <div className="rounded-xl bg-slate-800 p-3" data-testid="planner-storage"><dt className="text-slate-400">{t.storage}</dt><dd className="font-bold text-amber-300">{system.storageRequiredTb} TB</dd></div>
                            <div className="rounded-xl bg-slate-800 p-3"><dt className="text-slate-400">{t.bandwidth}</dt><dd className="font-bold text-amber-300">{system.bandwidthMbps} Mbps</dd></div>
                            <div className="rounded-xl bg-slate-800 p-3"><dt className="text-slate-400">HDD</dt><dd className="font-bold">{system.requiredDiskCount} × {layout.recorder.maxDiskTb} TB</dd></div>
                            <div data-testid="planner-nvr-status" className={`rounded-xl p-3 ${system.valid ? "bg-emerald-500/15 text-emerald-300" : "bg-red-500/15 text-red-300"}`}><dt>NVR</dt><dd className="font-bold">{system.valid ? t.nvrOk : `${t.nvrBad}: ${system.issues.join(", ")}`}</dd></div>
                        </dl>
                    </section>
                    <section className="rounded-3xl border border-slate-700 bg-slate-900 p-6">
                        <h2 className="mb-4 text-xl font-bold">{t.submit}</h2>
                        <form className="space-y-4" onSubmit={(e) => { void submit(e); }}>
                            <input className={field} required maxLength={140} minLength={2}
                                aria-label={t.project}
                                placeholder={t.project} value={title} onChange={(e) => setTitle(e.target.value)} />
                            <input className={field} required maxLength={100} minLength={2}
                                aria-label={t.name}
                                placeholder={t.name} value={name} onChange={(e) => setName(e.target.value)} />
                            <input className={field} required type="tel" maxLength={24} minLength={7}
                                aria-label={t.phone}
                                placeholder={t.phone} value={phone} onChange={(e) => setPhone(e.target.value)} />
                            <input className={field} type="email" maxLength={160}
                                aria-label={t.email}
                                placeholder={t.email} value={email} onChange={(e) => setEmail(e.target.value)} />
                            <label className="flex gap-3 text-sm leading-relaxed">
                                <input type="checkbox" required checked={privacy}
                                    onChange={(e) => setPrivacy(e.target.checked)} />
                                <span>{t.privacy}</span>
                            </label>
                            <button type="submit" disabled={sending || !privacy}
                                className="w-full rounded-xl bg-amber-500 px-5 py-4 font-bold text-slate-950 disabled:opacity-50">
                                {sending ? t.sending : t.submit}
                            </button>
                            <p role="status" aria-live="polite" className="text-sm text-amber-300">{status}</p>
                        </form>
                    </section>
                </aside>
            </div>
            <p className="mt-7 rounded-2xl border border-amber-500/30 bg-slate-900 p-6 text-sm leading-relaxed text-slate-300">
                {t.disclaimer}</p>
        </div>
    );
}
