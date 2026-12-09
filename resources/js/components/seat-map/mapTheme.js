/**
 * Cómo se dibuja el mapa (VenueCanvas, ZoneCanvas, SeatCanvas): colores,
 * formas por estado del asiento, escenario y etiquetas de zona. Solo es
 * apariencia; las posiciones siguen saliendo del XML tal cual.
 */
export { SEAT_GAP, SEAT_STATUS, zoneSeatColors } from "./seatColors.js";

export const MAP_INK = {
    rowLabel: "#64748b",
    areaStroke: "#334155",
    highlight: "#4ecba0",
};

// Además del color, cada estado cambia de tamaño y marca para distinguirse
// sin depender solo del color.
export const SEAT_SHAPE = {
    disponible: { scale: 1, mark: null, outline: "#ffffff" },
    en_proceso: { scale: 0.9, mark: null, outline: "#94a3b8", dash: [3, 2] },
    vendido: { scale: 0.72, mark: "×", outline: null, markFill: "#64748b" },
    no_disponible: { scale: 0.5, mark: null, outline: null },
};

export function seatShape(status) {
    return SEAT_SHAPE[status] ?? SEAT_SHAPE.no_disponible;
}

// Banda que une los asientos de una fila (sustituye el cuadro detrás de cada asiento).
export const ROW_BAND = { width: 0.92, opacityMap: 0.16, opacityZone: 0.1, splitAt: 1.6 };

export const ZONE_PILL = {
    fill: "#ffffff",
    fillOpacity: 0.94,
    name: "#0f172a",
    price: "#047857",
    soldOut: "#64748b",
    agotada: "#dc2626",
    shadow: "#0f172a",
};

/** Atributos Konva del rectángulo del escenario (degradado oscuro con sombra suave). */
export function stageBarStyle(width, height) {
    return {
        cornerRadius: Math.min(14, height * 0.3),
        fillLinearGradientStartPoint: { x: 0, y: 0 },
        fillLinearGradientEndPoint: { x: width, y: 0 },
        fillLinearGradientColorStops: [0, "#0f172a", 0.5, "#334155", 1, "#0f172a"],
        shadowColor: "#0f172a",
        shadowBlur: Math.max(6, height * 0.35),
        shadowOpacity: 0.22,
        shadowOffsetY: Math.max(2, height * 0.08),
        perfectDrawEnabled: false,
        listening: false,
    };
}

/** Texto del escenario: espaciado entre letras sin salirse de la barra. */
export function stageTextStyle(label, width, height) {
    const chars = Math.max(String(label).length, 1);
    const fontSize = Math.max(8, Math.min(height * 0.42, (width * 0.8) / (chars * 0.85)));

    return { fontSize, letterSpacing: fontSize * 0.2, fontStyle: "bold", fill: "#ffffff", align: "center", listening: false };
}

const money = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN", maximumFractionDigits: 0 });
const moneyCents = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" });

export function formatPrice(value) {
    const amount = Number(value);
    if (!Number.isFinite(amount) || amount <= 0) return "";
    return (Number.isInteger(amount) ? money : moneyCents).format(amount);
}
