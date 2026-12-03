export const FOUR_FOR_TWO = 42;

/**
 * Indica, boleto por boleto, cuáles salen gratis por la promoción, con las
 * mismas reglas que TicketPricing: en el "N+1 x N" el boleto N+1 va de
 * cortesía y en el 4x2 (código 42, solo en mapas) el 3.º y 4.º de cada
 * bloque completo de 4.
 */
export function promotionSequence({ total = 0, fourForTwo = true } = {}) {
    const blockLimit = Math.floor(total / 4) * 4;
    let counter = 0;

    return (promotion) => {
        if (!promotion) return false;

        if (fourForTwo && promotion === FOUR_FOR_TWO) {
            counter++;
            const position = counter % 4;
            return counter <= blockLimit && (position === 3 || position === 0);
        }

        const free = counter >= promotion;
        counter = free ? 0 : counter + 1;
        return free;
    };
}

export function freeTickets(total, promotion) {
    const next = promotionSequence({ total });
    return Array.from({ length: total }, () => next(promotion));
}

export function promotionMinimum(promotion) {
    return promotion === FOUR_FOR_TWO ? 4 : promotion + 1;
}

export function promotionLabel(promotion) {
    if (!promotion) return "";
    return promotion === FOUR_FOR_TWO ? "4x2" : `${promotion + 1}x${promotion}`;
}

/**
 * Precio de cada boleto con el paquete "N por $X", con las mismas reglas que
 * TicketPackage (PHP): solo los paquetes completos llevan precio de paquete y
 * el último boleto de cada paquete absorbe los centavos. Devuelve null en los
 * boletos que van a precio normal.
 */
export function packagePrices(count, pack) {
    if (!pack || pack.tickets < 2) return Array.from({ length: count }, () => null);

    const covered = Math.floor(count / pack.tickets) * pack.tickets;
    const unit = Math.floor((pack.total / pack.tickets) * 100) / 100;
    const last = Math.round((pack.total - unit * (pack.tickets - 1)) * 100) / 100;

    return Array.from({ length: count }, (_, index) => {
        if (index >= covered) return null;
        return index % pack.tickets === pack.tickets - 1 ? last : unit;
    });
}

/**
 * Aplica el paquete a una lista de boletos ya armada: solo cuentan los
 * boletos regulares (sin tipo especial ni promoción NxM).
 */
export function applyPackage(tickets, pack) {
    const regular = tickets.filter((ticket) => !ticket.special && !ticket.promotion);
    const prices = packagePrices(regular.length, pack);

    regular.forEach((ticket, index) => {
        if (prices[index] !== null) {
            ticket.price = prices[index];
            ticket.package = pack.label;
        }
    });

    return tickets;
}
