/**
 * Filas a revisar: cada fila horizontal por su columna (x) y cada fila
 * vertical, armada con sus <row> de un asiento (misma fila y columna), por su
 * renglón (y).
 */
function seatLines(rows) {
    const lines = [];
    const vertical = new Map();

    for (const row of rows) {
        // Las sillas de una mesa no son una fila: no aplica lo de no dejar huecos.
        if (row.table) continue;

        if (row.orientation !== "vertical") {
            lines.push({ fila: row.fila, axis: "x", seats: row.seats });
            continue;
        }

        for (const seat of row.seats) {
            const key = `${row.fila}|${seat.x}`;
            if (!vertical.has(key)) vertical.set(key, { fila: row.fila, axis: "y", seats: [] });
            vertical.get(key).seats.push({ ...seat, y: row.y });
        }
    }

    return [...lines, ...vertical.values()];
}

/**
 * Asientos libres que quedaron solos junto a los elegidos de la misma fila
 * (horizontal o vertical): entre dos asientos elegidos, entre uno elegido y
 * uno apartado o vendido, o a la orilla de la fila al lado de uno elegido,
 * aunque se elija un solo asiento. `isTaken(seatId)` indica si el asiento ya
 * está ocupado por otra persona.
 */
export function seatGaps(section, chosenIds, isTaken) {
    if (section.capacity !== null || chosenIds.length === 0) return [];

    const chosen = new Set(chosenIds);
    const gaps = [];

    for (const line of seatLines(section.rows)) {
        const byPosition = new Map(line.seats.map((seat) => [seat[line.axis], seat]));
        const state = (seat) => {
            if (!seat || seat.selectable === false) return "edge";
            if (chosen.has(seat.id)) return "chosen";
            return isTaken(seat.id) ? "taken" : "open";
        };

        for (const seat of line.seats) {
            if (state(seat) !== "open") continue;

            const position = seat[line.axis];
            const sides = [state(byPosition.get(position - 1)), state(byPosition.get(position + 1))];
            if (!sides.includes("chosen") || sides.includes("open")) continue;

            const kind = sides.every((side) => side === "chosen") ? "between" : sides.includes("taken") ? "taken" : "edge";

            gaps.push({ key: section.key, zone: section.name, fila: line.fila, seat: seat.id, kind });
        }
    }

    return gaps;
}

export function seatGapMessage(gap, mine = "tus lugares") {
    const where = `el asiento ${gap.seat} de la fila ${gap.fila}${gap.zone ? ` en ${gap.zone}` : ""}`;

    if (gap.kind === "taken") return `Selecciona asientos pegados: quedó libre ${where}, entre ${mine} y un asiento ocupado.`;
    if (gap.kind === "edge") return `Selecciona asientos pegados: quedó libre ${where}, a la orilla de la fila junto a ${mine}.`;
    return `Selecciona asientos pegados: quedó libre ${where}, entre dos de ${mine}.`;
}
