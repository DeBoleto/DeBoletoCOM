// Geometría de la ruta de una carrera: coordenadas [lng, lat] y distancias en metros.

const EARTH_RADIUS = 6371008.8;
const RAD = Math.PI / 180;

export function distanceBetween(a, b) {
    const dLat = (b[1] - a[1]) * RAD;
    const dLng = (b[0] - a[0]) * RAD;
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(a[1] * RAD) * Math.cos(b[1] * RAD) * Math.sin(dLng / 2) ** 2;
    return 2 * EARTH_RADIUS * Math.asin(Math.min(1, Math.sqrt(h)));
}

/** Distancia acumulada hasta cada punto del trazo; la última es el largo de una vuelta. */
export function cumulative(path) {
    const out = [0];
    for (let i = 1; i < path.length; i++) out.push(out[i - 1] + distanceBetween(path[i - 1], path[i]));
    return out;
}

function segmentAt(cum, meters) {
    let low = 0;
    let high = cum.length - 1;
    while (low < high - 1) {
        const mid = (low + high) >> 1;
        if (cum[mid] <= meters) low = mid;
        else high = mid;
    }
    return low;
}

/** Punto del trazo a `meters` de la salida. */
export function pointAt(path, cum, meters) {
    const total = cum[cum.length - 1];
    if (meters <= 0) return path[0];
    if (meters >= total) return path[path.length - 1];
    const i = segmentAt(cum, meters);
    const span = cum[i + 1] - cum[i] || 1;
    const t = (meters - cum[i]) / span;
    return [path[i][0] + (path[i + 1][0] - path[i][0]) * t, path[i][1] + (path[i + 1][1] - path[i][1]) * t];
}

/** Trazo desde la salida hasta `meters`. */
export function sliceTo(path, cum, meters) {
    const total = cum[cum.length - 1];
    if (meters >= total) return path;
    if (meters <= 0) return [path[0], path[0]];
    const i = segmentAt(cum, meters);
    return [...path.slice(0, i + 1), pointAt(path, cum, meters)];
}

/** A cuántos metros de la salida queda la parte del trazo más cercana a `point`. */
export function distanceAlong(path, cum, point) {
    const kx = Math.cos(point[1] * RAD);
    let best = Infinity;
    let along = 0;
    for (let i = 0; i < path.length - 1; i++) {
        const ax = path[i][0] * kx;
        const ay = path[i][1];
        const dx = path[i + 1][0] * kx - ax;
        const dy = path[i + 1][1] - ay;
        const len = dx * dx + dy * dy;
        const t = len ? Math.max(0, Math.min(1, ((point[0] * kx - ax) * dx + (point[1] - ay) * dy) / len)) : 0;
        const ex = ax + dx * t - point[0] * kx;
        const ey = ay + dy * t - point[1];
        const d = ex * ex + ey * ey;
        if (d < best) {
            best = d;
            along = cum[i] + (cum[i + 1] - cum[i]) * t;
        }
    }
    return along;
}

export function bounds(path) {
    let west = Infinity;
    let south = Infinity;
    let east = -Infinity;
    let north = -Infinity;
    for (const [lng, lat] of path) {
        west = Math.min(west, lng);
        east = Math.max(east, lng);
        south = Math.min(south, lat);
        north = Math.max(north, lat);
    }
    return [
        [west, south],
        [east, north],
    ];
}

export function formatKm(meters) {
    const km = meters / 1000;
    return km.toLocaleString("es-MX", { minimumFractionDigits: km < 10 ? 1 : 0, maximumFractionDigits: 1 });
}
