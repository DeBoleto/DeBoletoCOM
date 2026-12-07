<template>
    <figure
        class="rr"
        :class="{ 'is-fullscreen': fullscreen, 'has-tabs': routes.length > 1 }"
    >
        <div ref="root" class="rr-stage">
            <div
                ref="mapEl"
                class="rr-map"
                role="region"
                :aria-label="`Mapa de la ruta ${active.name}`"
            ></div>

            <p v-if="failed" class="rr-fallback">
                No se pudo cargar el mapa en este dispositivo. Consulta la ruta
                en la convocatoria.
            </p>

            <div
                v-if="routes.length > 1"
                class="rr-tabs"
                role="tablist"
                aria-label="Distancias"
            >
                <button
                    v-for="(route, index) in routes"
                    :key="route.id"
                    type="button"
                    role="tab"
                    class="rr-tab"
                    :aria-selected="index === activeIndex"
                    @click="select(index)"
                >
                    {{ route.name }} · {{ lapsLabel(route.laps) }}
                </button>
            </div>

            <div class="rr-chip" aria-live="polite">
                <strong class="rr-km">{{ shownKm }} km</strong>
                <span>{{ chipDetail }}</span>
            </div>

            <div class="rr-controls">
                <button
                    type="button"
                    class="rr-btn"
                    title="Ir a la salida"
                    aria-label="Ir a la salida"
                    @click="goToStart"
                >
                    <svg
                        viewBox="0 0 24 24"
                        width="20"
                        height="20"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M4 22V4" />
                        <path d="M4 4h13l-2 4 2 4H4" />
                    </svg>
                </button>
                <div class="rr-group">
                    <button
                        type="button"
                        class="rr-btn"
                        title="Acercar"
                        aria-label="Acercar"
                        @click="map?.zoomIn()"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            width="20"
                            height="20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.4"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        class="rr-btn"
                        title="Alejar"
                        aria-label="Alejar"
                        @click="map?.zoomOut()"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            width="20"
                            height="20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.4"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M5 12h14" />
                        </svg>
                    </button>
                </div>
                <button
                    v-if="canFullscreen"
                    type="button"
                    class="rr-btn"
                    :title="
                        fullscreen
                            ? 'Salir de pantalla completa'
                            : 'Pantalla completa'
                    "
                    :aria-label="
                        fullscreen
                            ? 'Salir de pantalla completa'
                            : 'Pantalla completa'
                    "
                    @click="toggleFullscreen"
                >
                    <svg
                        viewBox="0 0 24 24"
                        width="20"
                        height="20"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path
                            d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"
                        />
                    </svg>
                </button>
                <button
                    type="button"
                    class="rr-btn"
                    title="Ver el recorrido de nuevo"
                    aria-label="Ver el recorrido de nuevo"
                    @click="replay"
                >
                    <svg
                        viewBox="0 0 24 24"
                        width="20"
                        height="20"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8" />
                        <path d="M3 3v5h5" />
                    </svg>
                </button>
            </div>
        </div>

        <figcaption v-if="legend.length" class="rr-legend">
            <span
                v-for="item in legend"
                :key="item.type"
                class="rr-legend-item"
            >
                <span
                    class="rr-legend-dot"
                    :style="{ background: item.color, color: item.ink }"
                    v-html="item.icon"
                ></span>
                {{ item.label
                }}<template v-if="item.count > 1"> ({{ item.count }})</template>
            </span>
        </figcaption>
    </figure>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from "vue";
import "maplibre-gl/dist/maplibre-gl.css";
import {
    bounds,
    cumulative,
    distanceAlong,
    formatKm,
    pointAt,
    sliceTo,
} from "./routeGeometry.js";
import { POINT_TYPES, pointType } from "./pointTypes.js";

const props = defineProps({
    routes: { type: Array, required: true },
});

const STYLE =
    import.meta.env.VITE_ROUTE_MAP_STYLE ||
    "https://tiles.openfreemap.org/styles/dark";
const LOCALE = {
    "CooperativeGesturesHandler.WindowsHelpText":
        "Usa Ctrl + rueda del ratón para acercar el mapa",
    "CooperativeGesturesHandler.MacHelpText":
        "Usa ⌘ + rueda del ratón para acercar el mapa",
    "CooperativeGesturesHandler.MobileHelpText":
        "Usa dos dedos para mover el mapa",
    "NavigationControl.ZoomIn": "Acercar",
    "NavigationControl.ZoomOut": "Alejar",
};

const root = ref(null);
const mapEl = ref(null);
const map = shallowRef(null);
const activeIndex = ref(0);
const failed = ref(false);
const fullscreen = ref(false);
const shownMeters = ref(0);
const lap = ref(0);
const canFullscreen =
    typeof document !== "undefined" && !!document.fullscreenEnabled;
const reduceMotion =
    typeof window !== "undefined" &&
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;

let maplibregl = null;
let geometry = null;
let markers = [];
let runner = null;
let frame = 0;
let counterFrame = 0;
let startedAt = 0;
let elapsed = 0;
let running = false;
let visible = false;
let observer = null;

const active = computed(
    () => props.routes[activeIndex.value] ?? props.routes[0],
);

const lapMeters = computed(() => {
    const route = active.value;
    if (route.distance > 0) return route.distance;
    const cum = cumulative(route.path);
    return cum[cum.length - 1];
});

const shownKm = computed(() => formatKm(shownMeters.value));

const chipDetail = computed(() => {
    const route = active.value;
    const parts = [lapsLabel(route.laps), route.name];
    if (route.laps > 1) {
        parts.push(
            lap.value > 0
                ? `vuelta ${lap.value} de ${route.laps}`
                : `total ${formatKm(lapMeters.value * route.laps)} km`,
        );
    }
    return parts.join(" · ");
});

const legend = computed(() => {
    const counts = {};
    for (const point of active.value.points)
        counts[point.type] = (counts[point.type] ?? 0) + 1;
    return Object.keys(POINT_TYPES)
        .filter((type) => counts[type])
        .map((type) => ({ type, count: counts[type], ...POINT_TYPES[type] }));
});

function lapsLabel(laps) {
    return laps === 1 ? "1 vuelta" : `${laps} vueltas`;
}

function padding() {
    const narrow = (mapEl.value?.clientWidth ?? 600) < 520;
    if (!narrow) return { top: 90, bottom: 40, left: 90, right: 40 };
    return {
        top: props.routes.length > 1 ? 140 : 84,
        bottom: 36,
        left: 64,
        right: 24,
    };
}

function arrowImage() {
    const size = 32;
    const canvas = document.createElement("canvas");
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext("2d");
    ctx.strokeStyle = "#ffffff";
    ctx.lineWidth = 4;
    ctx.lineCap = "round";
    ctx.lineJoin = "round";
    ctx.beginPath();
    ctx.moveTo(12, 9);
    ctx.lineTo(20, 16);
    ctx.lineTo(12, 23);
    ctx.stroke();
    return ctx.getImageData(0, 0, size, size);
}

function line(coordinates) {
    return {
        type: "Feature",
        properties: {},
        geometry: { type: "LineString", coordinates },
    };
}

function buildLayers() {
    const m = map.value;
    m.addImage("rr-arrow", arrowImage(), { pixelRatio: 2 });
    m.addSource("rr-full", {
        type: "geojson",
        data: line([
            [0, 0],
            [0, 0],
        ]),
    });
    m.addSource("rr-progress", {
        type: "geojson",
        data: line([
            [0, 0],
            [0, 0],
        ]),
    });
    m.addLayer({
        id: "rr-casing",
        type: "line",
        source: "rr-full",
        layout: { "line-cap": "round", "line-join": "round" },
        paint: {
            "line-color": "#000000",
            "line-width": 10,
            "line-opacity": 0.35,
        },
    });
    m.addLayer({
        id: "rr-base",
        type: "line",
        source: "rr-full",
        layout: { "line-cap": "round", "line-join": "round" },
        paint: {
            "line-color": "#f5b82e",
            "line-width": 5,
            "line-opacity": 0.28,
        },
    });
    m.addLayer({
        id: "rr-line",
        type: "line",
        source: "rr-progress",
        layout: { "line-cap": "round", "line-join": "round" },
        paint: { "line-color": "#f5b82e", "line-width": 5 },
    });
    m.addLayer({
        id: "rr-arrows",
        type: "symbol",
        source: "rr-progress",
        layout: {
            "symbol-placement": "line",
            "symbol-spacing": 70,
            "icon-image": "rr-arrow",
            "icon-size": 0.7,
            "icon-allow-overlap": true,
            "icon-ignore-placement": true,
        },
        paint: { "icon-opacity": 0.85 },
    });
}

function pointElement(point) {
    const type = pointType(point.type);
    const el = document.createElement("div");
    el.className = "rr-point";
    el.innerHTML = `${type.tag ? `<span class="rr-tag"><b>${type.tag}</b>${point.name ? `<small>${escapeHtml(point.name)}</small>` : ""}</span>` : ""}<span class="rr-pin" style="background:${type.color};color:${type.ink}">${type.icon}</span>${!type.tag && point.name ? `<span class="rr-name">${escapeHtml(point.name)}</span>` : ""}`;
    el.setAttribute("role", "img");
    el.setAttribute(
        "aria-label",
        point.name ? `${type.label}: ${point.name}` : type.label,
    );
    return el;
}

function escapeHtml(text) {
    return String(text).replace(
        /[&<>"']/g,
        (c) =>
            ({
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                '"': "&quot;",
                "'": "&#39;",
            })[c],
    );
}

function clearMarkers() {
    markers.forEach(({ marker }) => marker.remove());
    markers = [];
    runner?.remove();
    runner = null;
}

function showRoute(animateCamera) {
    const m = map.value;
    if (!m) return;
    const route = active.value;
    const path = route.path;
    const cum = cumulative(path);
    geometry = { path, cum, length: cum[cum.length - 1] };

    for (const layer of ["rr-base", "rr-line"])
        m.setPaintProperty(layer, "line-color", route.color);
    m.getSource("rr-full").setData(line(path));
    m.getSource("rr-progress").setData(line([path[0], path[0]]));

    clearMarkers();
    markers = route.points.map((point) => {
        const el = pointElement(point);
        const marker = new maplibregl.Marker({ element: el, anchor: "bottom" })
            .setLngLat([point.lng, point.lat])
            .addTo(m);
        return {
            marker,
            el,
            along: distanceAlong(path, cum, [point.lng, point.lat]),
        };
    });

    const runnerEl = document.createElement("div");
    runnerEl.className = "rr-runner";
    runnerEl.setAttribute("aria-hidden", "true");
    runnerEl.innerHTML =
        '<span class="rr-halo"></span><span class="rr-dot"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13" cy="4" r="2"/><path d="m4 22 4-7 3 2 1-5 5 2"/><path d="m9 9 3-2 3 3 3 1"/></svg></span>';
    runner = new maplibregl.Marker({ element: runnerEl })
        .setLngLat(path[0])
        .addTo(m);

    m.fitBounds(bounds(path), {
        padding: padding(),
        duration: animateCamera && !reduceMotion ? 900 : 0,
        maxZoom: 17,
    });
    countTo(lapMeters.value);
    restart();
}

function render(meters, lapIndex) {
    const { path, cum } = geometry;
    const drawn = lapIndex > 0 ? geometry.length : meters;
    map.value.getSource("rr-progress").setData(line(sliceTo(path, cum, drawn)));
    runner?.setLngLat(pointAt(path, cum, meters));
    for (const item of markers)
        item.el.classList.toggle(
            "is-shown",
            lapIndex > 0 || item.along <= drawn + 8,
        );
}

function lapDuration() {
    return Math.min(11000, Math.max(4500, (geometry.length / 1000) * 1800));
}

function tick(now) {
    const duration = lapDuration();
    elapsed = now - startedAt;
    const laps = active.value.laps;
    const lapIndex = Math.floor(elapsed / duration);

    if (lapIndex >= laps) {
        render(geometry.length, laps);
        lap.value = 0;
        running = false;
        return;
    }

    if (laps > 1 && lap.value !== lapIndex + 1) lap.value = lapIndex + 1;
    render(((elapsed % duration) / duration) * geometry.length, lapIndex);
    frame = requestAnimationFrame(tick);
}

function play() {
    if (!geometry || running || !visible) return;
    running = true;
    startedAt = performance.now() - elapsed;
    frame = requestAnimationFrame(tick);
}

function pause() {
    cancelAnimationFrame(frame);
    running = false;
}

function restart() {
    pause();
    elapsed = 0;
    lap.value = 0;
    if (reduceMotion) {
        render(geometry.length, active.value.laps);
        runner?.setLngLat(geometry.path[0]);
        return;
    }
    render(0, 0);
    play();
}

function replay() {
    if (geometry) restart();
}

function countTo(target) {
    cancelAnimationFrame(counterFrame);
    if (reduceMotion) {
        shownMeters.value = target;
        return;
    }
    const from = shownMeters.value;
    const start = performance.now();
    const step = (now) => {
        const t = Math.min(1, (now - start) / 700);
        shownMeters.value = from + (target - from) * (1 - (1 - t) ** 3);
        if (t < 1) counterFrame = requestAnimationFrame(step);
    };
    counterFrame = requestAnimationFrame(step);
}

function select(index) {
    if (index === activeIndex.value) return;
    activeIndex.value = index;
    showRoute(true);
}

function goToStart() {
    if (!map.value || !geometry) return;
    map.value.flyTo({
        center: geometry.path[0],
        zoom: Math.max(map.value.getZoom(), 16),
        duration: reduceMotion ? 0 : 900,
    });
}

function toggleFullscreen() {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else root.value?.requestFullscreen?.();
}

function onFullscreenChange() {
    fullscreen.value = document.fullscreenElement === root.value;
    requestAnimationFrame(() => map.value?.resize());
}

function onVisibility() {
    if (document.hidden) pause();
    else if (visible) play();
}

async function createMap() {
    try {
        maplibregl = (await import("maplibre-gl")).default;
        const first = active.value.path;
        const m = new maplibregl.Map({
            container: mapEl.value,
            style: STYLE,
            bounds: bounds(first),
            fitBoundsOptions: { padding: padding(), maxZoom: 17 },
            attributionControl: { compact: true },
            cooperativeGestures: true,
            dragRotate: false,
            pitchWithRotate: false,
            touchPitch: false,
            locale: LOCALE,
        });
        m.touchZoomRotate.disableRotation();
        // El estilo base pide íconos que su sprite no trae: se dejan vacíos.
        m.on("styleimagemissing", (e) => {
            if (!m.hasImage(e.id))
                m.addImage(e.id, {
                    width: 1,
                    height: 1,
                    data: new Uint8Array(4),
                });
        });
        map.value = m;
        m.on("load", () => {
            buildLayers();
            showRoute(false);
        });
    } catch {
        failed.value = true;
    }
}

onMounted(() => {
    shownMeters.value = reduceMotion ? lapMeters.value : 0;
    document.addEventListener("fullscreenchange", onFullscreenChange);
    document.addEventListener("visibilitychange", onVisibility);

    observer = new IntersectionObserver(
        ([entry]) => {
            visible = entry.isIntersecting;
            if (visible && !map.value && !failed.value) createMap();
            if (visible) play();
            else pause();
        },
        { rootMargin: "200px 0px" },
    );
    observer.observe(root.value);
});

onBeforeUnmount(() => {
    pause();
    cancelAnimationFrame(counterFrame);
    observer?.disconnect();
    document.removeEventListener("fullscreenchange", onFullscreenChange);
    document.removeEventListener("visibilitychange", onVisibility);
    clearMarkers();
    map.value?.remove();
});
</script>

<style scoped>
.rr {
    margin: 0;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 18px;
    background: #0d0d14;
}

.rr-stage {
    position: relative;
    background: #0d0d14;
}

.rr-map {
    width: 100%;
    height: clamp(380px, 62vh, 560px);
}

.rr.is-fullscreen .rr-map {
    height: 100dvh;
}

.rr-fallback {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    padding: 24px;
    color: var(--color-text-secondary);
    text-align: center;
}

.rr-tabs,
.rr-chip,
.rr-btn,
.rr-group {
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(17, 17, 24, 0.88);
    backdrop-filter: blur(8px);
    box-shadow: 0 10px 24px -14px rgba(0, 0, 0, 0.9);
}

.rr-tabs {
    position: absolute;
    top: 12px;
    left: 12px;
    display: flex;
    gap: 4px;
    max-width: calc(100% - 150px);
    padding: 4px;
    overflow-x: auto;
    border-radius: 14px;
    scrollbar-width: none;
}

.rr-tab {
    flex-shrink: 0;
    min-height: 40px;
    padding: 0 14px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    cursor: pointer;
    color: #c4c4d8;
    font-size: 14px;
    font-weight: 700;
    transition:
        background-color 0.2s,
        color 0.2s;
}

.rr-tab[aria-selected="true"] {
    background: #f5b82e;
    color: #1a1406;
}

.rr-chip {
    position: absolute;
    top: 12px;
    right: 12px;
    display: grid;
    justify-items: end;
    padding: 8px 14px;
    border-radius: 14px;
    color: #c4c4d8;
    font-size: 12.5px;
    line-height: 1.3;
}

.rr-km {
    color: #ffffff;
    font-size: clamp(20px, 3.4vw, 28px);
    font-variant-numeric: tabular-nums;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.rr-controls {
    position: absolute;
    bottom: 34px;
    left: 12px;
    display: grid;
    gap: 8px;
}

.rr-group {
    display: grid;
    overflow: hidden;
    border-radius: 12px;
}

.rr-btn {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 12px;
    color: #ffffff;
    cursor: pointer;
}

.rr :deep(.maplibregl-ctrl-attrib) {
    background: rgba(13, 13, 20, 0.75);
    color: #9a9ab0;
    font-size: 11px;
}

.rr :deep(.maplibregl-ctrl-attrib a) {
    color: #c4c4d8;
}

.rr :deep(.maplibregl-ctrl-attrib-button) {
    filter: invert(1);
}

.rr-group .rr-btn {
    border: 0;
    border-radius: 0;
    background: transparent;
    box-shadow: none;
    backdrop-filter: none;
}

.rr-group .rr-btn + .rr-btn {
    border-top: 1px solid rgba(255, 255, 255, 0.1);
}

.rr-btn:hover {
    color: #f5b82e;
}

.rr-btn:focus-visible,
.rr-tab:focus-visible {
    outline: 2px solid #f5b82e;
    outline-offset: 2px;
}

.rr-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 16px;
    padding: 12px 16px;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    color: #c4c4d8;
    font-size: 13px;
}

.rr-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.rr-legend-dot {
    display: grid;
    place-items: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
}

.rr-legend-dot :deep(svg) {
    width: 13px;
    height: 13px;
}

.rr :deep(.rr-point) {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    opacity: 0;
    transform: translateY(6px) scale(0.6);
    transition:
        opacity 0.35s ease-out,
        transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1);
    pointer-events: none;
}

.rr :deep(.rr-point.is-shown) {
    opacity: 1;
    transform: none;
}

.rr :deep(.rr-pin) {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 2px solid rgba(13, 13, 20, 0.9);
    border-radius: 50%;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.5);
}

.rr :deep(.rr-name) {
    order: -1;
    padding: 2px 8px;
    border-radius: 6px;
    background: rgba(13, 13, 20, 0.82);
    color: #ffffff;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.rr :deep(.rr-tag) {
    display: grid;
    justify-items: center;
    padding: 4px 10px;
    border-radius: 8px;
    background: rgba(13, 13, 20, 0.92);
    line-height: 1.25;
    white-space: nowrap;
}

.rr :deep(.rr-tag b) {
    color: #f5b82e;
    font-size: 11.5px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.rr :deep(.rr-tag small) {
    color: #ffffff;
    font-size: 11px;
}

.rr :deep(.rr-runner) {
    position: relative;
    width: 34px;
    height: 34px;
}

.rr :deep(.rr-dot) {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    border: 2px solid #1a1406;
    border-radius: 50%;
    background: #f5b82e;
    color: #1a1406;
}

.rr :deep(.rr-halo) {
    position: absolute;
    inset: -10px;
    border-radius: 50%;
    background: rgba(245, 184, 46, 0.35);
    animation: rr-pulse 1.6s ease-out infinite;
}

@keyframes rr-pulse {
    from {
        transform: scale(0.55);
        opacity: 0.9;
    }
    to {
        transform: scale(1.35);
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .rr :deep(.rr-point) {
        opacity: 1;
        transform: none;
        transition: none;
    }

    .rr :deep(.rr-halo) {
        animation: none;
    }
}

@media (max-width: 520px) {
    .rr-tabs {
        right: 12px;
        max-width: none;
    }

    .rr.has-tabs .rr-chip {
        top: 70px;
    }
}
</style>
