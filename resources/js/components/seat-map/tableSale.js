/**
 * Mesas que se venden completas (section.tables con sale "table", ver
 * StageTables.php): al tocar cualquiera de sus sillas se elige la mesa ("M1")
 * y se marcan todas sus sillas. Las mesas que se venden por silla se eligen
 * silla por silla, como cualquier asiento.
 */

/** Mesas completas de la sección: id => ids de sus sillas. */
export function wholeTables(section) {
    const tables = new Map();

    for (const table of section?.tables ?? []) {
        if (table.sale === "table" && table.seats?.length) tables.set(String(table.id), table.seats.map(String));
    }

    return tables;
}

/** Lo que se elige al tocar un asiento: la mesa completa o el asiento mismo. */
export function asSaleUnit(seat) {
    return seat?.table ? { ...seat, id: seat.table, chair: seat.id } : seat;
}

/** Asientos que ocupa lo elegido: las sillas de una mesa completa o el asiento. */
export function unitSeats(section, unit) {
    return wholeTables(section).get(String(unit)) ?? [unit];
}

/** Claves "sección:asiento" de todo lo elegido, con las sillas de las mesas completas. */
export function selectionKeys(section, key, units) {
    const tables = wholeTables(section);

    return units.flatMap((unit) => [unit, ...(tables.get(String(unit)) ?? [])]).map((seat) => `${key}:${seat}`);
}

/** Texto del boleto en la lista de lo elegido. */
export function unitLabel(section, unit, fallback) {
    const chairs = wholeTables(section).get(String(unit));

    return chairs ? { label: `Mesa ${unit}`, sub: `Mesa completa · ${chairs.length} sillas` } : fallback;
}

/** Del más fuerte al más débil: así queda la mesa si una de sus sillas está ocupada (igual que StageTables.php). */
const STATUS_RANK = { vendido: 4, no_disponible: 3, en_proceso: 2, proceso: 2, disponible: 0 };

/** Estado de una mesa completa a partir del de sus sillas: solo está disponible si todas lo están. */
export function tableStatus(statuses) {
    return statuses.reduce((worst, status) => ((STATUS_RANK[status] ?? 3) > (STATUS_RANK[worst] ?? 0) ? status : worst), "disponible");
}

/**
 * Separa los asientos de un lienzo: los sueltos (incluidas las sillas de mesas
 * que se venden por silla) y las mesas completas con sus sillas, en el orden
 * en que aparecen.
 */
export function splitTables(seats) {
    const loose = [];
    const tables = new Map();

    for (const seat of seats) {
        if (!seat.table) {
            loose.push(seat);
            continue;
        }

        const id = `${seat.key ?? ""}:${seat.table}`;
        if (!tables.has(id)) tables.set(id, { id: seat.table, key: seat.key, chairs: [] });
        tables.get(id).chairs.push(seat);
    }

    return { loose, tables: [...tables.values()] };
}

/**
 * Lo que representa a una mesa completa al tocarla o pasar sobre ella: su
 * primera silla con el estado de toda la mesa (asSaleUnit la convierte en la
 * mesa al elegirla).
 */
export function tableUnit(table, statusOf = (seat) => seat.status) {
    return { ...table.chairs[0], table: table.id, chairs: table.chairs.length, status: tableStatus(table.chairs.map(statusOf)) };
}

/**
 * Cuerpo de la mesa entre sus sillas, a partir de los centros de las sillas
 * ya colocados en el lienzo: redonda al centro o rectangular girada sobre su
 * eje más largo. `reach` es la distancia del centro a la orilla de la silla
 * más lejana (para que tocar cualquier silla elija la mesa).
 */
export function tableBody(points, chairRadius, shape = "round") {
    const count = points.length || 1;
    const x = points.reduce((sum, point) => sum + point.x, 0) / count;
    const y = points.reduce((sum, point) => sum + point.y, 0) / count;
    const far = Math.max(0, ...points.map((point) => Math.hypot(point.x - x, point.y - y)));
    const reach = far + chairRadius;
    const minimum = chairRadius * 1.1;
    const inset = chairRadius * 1.35;

    if (shape !== "rect") {
        const near = points.length ? Math.min(...points.map((point) => Math.hypot(point.x - x, point.y - y))) : 0;
        return { shape: "round", x, y, radius: Math.max(minimum, near - inset), reach };
    }

    let sxx = 0;
    let syy = 0;
    let sxy = 0;
    for (const point of points) {
        const dx = point.x - x;
        const dy = point.y - y;
        sxx += dx * dx;
        syy += dy * dy;
        sxy += dx * dy;
    }

    // El eje de la mesa es uno de los dos ejes principales de sus sillas: el que
    // deja más sillas formadas en los lados largos (a la misma distancia del eje).
    const principal = 0.5 * Math.atan2(2 * sxy, sxx - syy);
    const frame = (angle) => {
        const cos = Math.cos(angle);
        const sin = Math.sin(angle);
        const local = points.map((point) => {
            const dx = point.x - x;
            const dy = point.y - y;
            return { u: Math.abs(dx * cos + dy * sin), v: Math.abs(-dx * sin + dy * cos) };
        });
        const along = Math.max(0, ...local.map((point) => point.u));
        const across = Math.max(0, ...local.map((point) => point.v));
        const sides = across > chairRadius * 0.5 ? local.filter((point) => point.v > across * 0.85).length : 0;
        return { angle, local, along, across, sides };
    };
    const first = frame(principal);
    const second = frame(principal + Math.PI / 2);
    const best =
        first.sides !== second.sides ? (first.sides > second.sides ? first : second) : first.along >= first.across ? first : second;
    const { angle, local, along, across } = best;
    // Con sillas en las cabeceras la mesa termina antes que ellas; si solo hay
    // sillas a los lados, llega hasta la última silla.
    const heads = local.some((point) => point.v < across * 0.5 && point.u > along * 0.5);

    return {
        shape: "rect",
        x,
        y,
        width: 2 * Math.max(minimum, heads ? along - inset : along + chairRadius * 0.2),
        height: 2 * Math.max(minimum, across - inset),
        rotation: (angle * 180) / Math.PI,
        reach,
    };
}
