const currency = new Intl.NumberFormat("es-MX", {
    style: "currency",
    currency: "MXN",
    minimumFractionDigits: 2,
});

export function money(value) {
    return currency.format(Number(value) || 0);
}

export function promotionText(badge) {
    if (!badge) return "";
    return badge.scope === "zones" && badge.label !== "Promociones" ? `${badge.label} en zonas` : badge.label;
}

export function iconForMenu(faClass) {
    const value = String(faClass || "").toLowerCase();

    if (value.includes("ticket")) return "ticket";
    if (/chart|bar|line|pie/.test(value)) return "chart";
    if (/money|dollar|usd|cash|credit/.test(value)) return "cash";
    if (value.includes("user")) return "user";
    if (value.includes("calendar")) return "calendar";
    if (/file|report|list/.test(value)) return "file";

    return "grid";
}

const ITEM_ICONS = {
    tickets: "ticket",
    "boletos-venta": "ticket",
    "tickets-exchange": "swap",
    "tickets-courtesy": "gift",
    "tickets-courtesy-create": "gift",
    "tickets-count": "counter",
    "tickets-change": "refresh",
    reportes: "file",
    "reportes-por-dia": "calendar",
    "reportes-contador-entradas": "counter",
    "reportes-por-categoria": "chart",
    ventas: "cash",
    escenarios: "venue",
    administradores: "user",
    monitores: "user",
    empresarios: "users",
    puntoventa: "cash",
    usuarios: "users",
    eventos: "calendar",
    "tickets-unlock": "lock",
    actualizar: "refresh",
    "cortes-caja": "cash",
};

export function iconForItem(section, fallback) {
    return ITEM_ICONS[section] ?? iconForMenu(fallback);
}
