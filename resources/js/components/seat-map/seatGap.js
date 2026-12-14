/**
 * Filas a revisar: solo las horizontales, por su columna (x). Las verticales y
 * las sillas de una mesa no aplican.
 */
function seatLines(rows) {
    return rows
        .filter((row) => !row.table && row.orientation !== "vertical")
        .map((row) => ({ fila: row.fila, seats: [...row.seats].sort((a, b) => a.x - b.x || (a.px ?? 0) - (b.px ?? 0)) }));
}

const AISLE_FACTOR = 1.6;

function hasExactPosition(seat) {
    return Number.isFinite(seat?.px) && Number.isFinite(seat?.py);
}

/**
 * Si dos asientos seguidos de la fila están pegados. Las filas curvas o en V
 * traen su posición exacta (px/py) y sus celdas pueden saltarse una columna:
 * ahí solo es pasillo una separación mucho mayor que la normal de la fila.
 */
function neighbourTest(seats) {
    if (seats.length > 1 && seats.every(hasExactPosition)) {
        const steps = seats.slice(1).map((seat, i) => Math.hypot(seat.px - seats[i].px, seat.py - seats[i].py));
        const usual = [...steps].sort((a, b) => a - b)[Math.floor((steps.length - 1) / 2)];

        return (a, b) => Math.hypot(b.px - a.px, b.py - a.py) <= usual * AISLE_FACTOR;
    }

    return (a, b) => b.x - a.x === 1;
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
        const touching = neighbourTest(line.seats);
        const state = (seat) => {
            if (!seat || seat.selectable === false) return "edge";
            if (chosen.has(seat.id)) return "chosen";
            return isTaken(seat.id) ? "taken" : "open";
        };

        for (const [i, seat] of line.seats.entries()) {
            if (state(seat) !== "open") continue;

            const left = line.seats[i - 1];
            const right = line.seats[i + 1];
            const sides = [state(left && touching(left, seat) ? left : null), state(right && touching(seat, right) ? right : null)];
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
