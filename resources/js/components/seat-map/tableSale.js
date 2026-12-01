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
