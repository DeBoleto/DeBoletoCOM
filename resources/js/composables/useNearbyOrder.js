import { ref } from "vue";

/**
 * Orden por cercanía de los eventos del Home (carrusel y "Cerca de ti"):
 * primero los de la ciudad del usuario, luego los de su estado y al final los
 * demás; dentro de cada grupo, de la fecha más próxima a la más lejana.
 *
 * La ubicación se pide una sola vez y se comparte entre componentes. La ciudad
 * del usuario es la del escenario con coordenadas más cercano (a menos de
 * CITY_KM); si no hay ninguno, solo se conoce su estado (el más cercano).
 * Los eventos traen city, estado, startsAt y latitude/longitude (listados de
 * Redis de deboletoadmin).
 */

export const ESTADO_COORDS = {
    Aguascalientes: [22.0109, -102.3491],
    "Baja California": [30.5834, -115.4334],
    " B.C.": [25.1445, -110.5885],
    "Baja California Sur": [25.1445, -110.5885],
    Campeche: [19.0, -90.5],
    Chiapas: [16.5, -92.5],
    Chihuahua: [28.6333, -106.0694],
    CDMX: [19.4326, -99.1332],
    "Ciudad de México": [19.4326, -99.1332],
    Coahuila: [27.2, -101.3],
    Colima: [19.2433, -103.7245],
    Durango: [24.934, -104.8683],
    "Estado de México": [19.35, -99.65],
    Guanajuato: [20.9, -101.0],
    Guerrero: [17.44, -99.75],
    Hidalgo: [20.48, -98.8],
    Jalisco: [20.6, -103.5],
    Michoacán: [19.4, -101.9],
    Morelos: [18.7, -99.1],
    Nayarit: [21.8, -104.9],
    "Nuevo León": [25.6, -100.0],
    Oaxaca: [17.05, -96.6],
    Puebla: [18.9, -97.95],
    Querétaro: [20.59, -100.2],
    "Quintana Roo": [19.6, -88.0],
    "San Luis Potosí": [22.15, -100.9],
    Sinaloa: [25.0, -107.5],
    Sonora: [29.0, -110.0],
    Tabasco: [17.9, -92.6],
    Tamaulipas: [24.0, -98.7],
    Tlaxcala: [19.3, -98.2],
    Veracruz: [19.5, -96.8],
    Yucatán: [20.8, -89.1],
    Zacatecas: [22.77, -102.5],
};

// Hasta esta distancia del escenario de un evento se toma su ciudad como la del usuario.
const CITY_KM = 40;

const userLocation = ref(null);
const userState = ref(null);
const userCity = ref(null);
const locationFailed = ref(false);
let requested = false;

export function normalize(text) {
    return String(text || "")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .trim()
        .toLowerCase();
}

export function haversineKm(lat1, lon1, lat2, lon2) {
    const R = 6371;
    const toRad = (deg) => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function hasCoords(event) {
    return Number.isFinite(event.latitude) && Number.isFinite(event.longitude);
}

function nearestVenue(events, latitude, longitude) {
    let nearest = null;
    let nearestKm = CITY_KM;

    events.forEach((event) => {
        if (!hasCoords(event) || !event.estado) return;
        const km = haversineKm(
            latitude,
            longitude,
            event.latitude,
            event.longitude,
        );
        if (km <= nearestKm) {
            nearestKm = km;
            nearest = event;
        }
    });

    return nearest;
}

function nearestEstado(events, latitude, longitude) {
    const estados = new Set(
        events.map((event) => event.estado).filter(Boolean),
    );
    let nearest = null;
    let nearestKm = Infinity;

    estados.forEach((estado) => {
        const coords = ESTADO_COORDS[estado];
        if (!coords) return;
        const km = haversineKm(latitude, longitude, coords[0], coords[1]);
        if (km < nearestKm) {
            nearestKm = km;
            nearest = estado;
        }
    });

    return nearest;
}

function locateUser(events) {
    if (requested || typeof navigator === "undefined") return;
    requested = true;

    if (!navigator.geolocation) {
        locationFailed.value = true;
        return;
    }

    navigator.geolocation.getCurrentPosition(
        ({ coords: { latitude, longitude } }) => {
            userLocation.value = { latitude, longitude };
            const venue = nearestVenue(events, latitude, longitude);
            if (venue) {
                userCity.value = venue.city;
                userState.value = venue.estado;
                return;
            }
            userState.value = nearestEstado(events, latitude, longitude);
        },
        () => {
            locationFailed.value = true;
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
    );
}

function startTime(event) {
    const time = Date.parse(event.startsAt || "");
    return Number.isNaN(time) ? Infinity : time;
}

function priorityOf(event) {
    const priority = Number(event.priority);
    return Number.isFinite(priority) && priority >= 1 ? priority : 2;
}

/**
 * Copia ordenada: primero por prioridad del evento (1 → 3, la pone
 * deboletoadmin); dentro de cada prioridad ciudad → estado → resto y cada
 * grupo por fecha más próxima.
 */
function byCloseness(events, estado = userState.value, city = userCity.value) {
    const state = normalize(estado);
    const town = normalize(city);
    const group = (event) => {
        if (!state || normalize(event.estado) !== state) return 2;
        return town && normalize(event.city) === town ? 0 : 1;
    };

    return events
        .map((event, index) => ({
            event,
            index,
            priority: priorityOf(event),
            group: group(event),
            time: startTime(event),
        }))
        .sort(
            (a, b) =>
                a.priority - b.priority ||
                a.group - b.group ||
                a.time - b.time ||
                a.index - b.index,
        )
        .map(({ event }) => event);
}

/** Distancia del usuario al escenario (o al centro de su estado), p. ej. "12 km". */
function distanceFor(event) {
    if (!userLocation.value) return "—";
    const coords = hasCoords(event)
        ? [event.latitude, event.longitude]
        : ESTADO_COORDS[event.estado];
    if (!coords) return "—";
    const km = haversineKm(
        userLocation.value.latitude,
        userLocation.value.longitude,
        coords[0],
        coords[1],
    );
    return `${Math.round(km)} km`;
}

export function useNearbyOrder() {
    return {
        userLocation,
        userState,
        userCity,
        locationFailed,
        locateUser,
        byCloseness,
        distanceFor,
    };
}
