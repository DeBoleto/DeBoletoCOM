// Marcadores de la ruta: nombre para el usuario, color del pin e ícono (trazos de Lucide, 24×24).

const svg = (paths) =>
    `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;

const FLAG = svg('<path d="M4 22V4"/><path d="M4 4h13l-2 4 2 4H4"/>');

export const POINT_TYPES = {
    salida: { label: "Salida", color: "#f5b82e", ink: "#1a1406", icon: FLAG, tag: "Salida" },
    meta: { label: "Meta", color: "#f5b82e", ink: "#1a1406", icon: FLAG, tag: "Meta" },
    salida_meta: { label: "Salida y meta", color: "#f5b82e", ink: "#1a1406", icon: FLAG, tag: "Salida | Meta" },
    hidratacion: {
        label: "Hidratación",
        color: "#f5b82e",
        ink: "#1a1406",
        icon: svg('<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/>'),
    },
    medico: { label: "Servicio médico", color: "#ef4444", ink: "#ffffff", icon: svg('<path d="M12 5v14"/><path d="M5 12h14"/>') },
    bano: {
        label: "Baños",
        color: "#38bdf8",
        ink: "#06202c",
        icon: svg('<circle cx="8" cy="5" r="2"/><circle cx="16" cy="5" r="2"/><path d="M8 9v12"/><path d="M5 13l3-4 3 4"/><path d="M16 9l-3 7h6l-3-7z"/><path d="M16 16v5"/>'),
    },
    interes: {
        label: "Punto de interés",
        color: "#a78bfa",
        ink: "#160c2c",
        icon: svg('<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>'),
    },
};

export function pointType(type) {
    return POINT_TYPES[type] ?? POINT_TYPES.interes;
}
