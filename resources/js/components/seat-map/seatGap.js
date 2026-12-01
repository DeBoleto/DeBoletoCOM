/**
 * Filas a revisar: solo las horizontales, por su columna (x). Las verticales y
 * las sillas de una mesa no aplican.
 */
function seatLines(rows) {
    return rows
        .filter((row) => !row.table && row.orientation !== "vertical")
        .map((row) => ({ fila: row.fila, axis: "x", seats: row.seats }));
}

/**
 * Asientos libres que quedaron solos junto a los elegidos de la misma fila
 * horizontal: entre dos asientos elegidos, entre uno elegido y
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
