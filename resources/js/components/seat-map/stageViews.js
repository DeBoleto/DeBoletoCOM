import { reactive } from "vue";
import { usePage } from "@inertiajs/vue3";

/**
 * Fotos de "vista del escenario" (seat.view / section.view del mapa). Se precargan
 * una sola vez por archivo para que la tarjeta del asiento no parpadee, y se
 * recuerda si fallaron para mostrar la tarjeta sin foto.
 */
const status = reactive({});

export function stageViewUrl(file) {
    if (!file) return null;
    const base = usePage().props.stageViewsUrl ?? "";

    return base ? base + encodeURIComponent(file) : null;
}

export function preloadStageView(url) {
    if (!url || status[url] || typeof Image === "undefined") return;

    status[url] = "loading";
    const image = new Image();
    image.onload = () => (status[url] = "loaded");
    image.onerror = () => (status[url] = "failed");
    image.src = url;
}

export function preloadStageViews(sections) {
    const files = new Set();
    for (const section of sections ?? []) {
        if (section.view) files.add(section.view);
        for (const row of section.rows ?? []) {
            for (const seat of row.seats ?? []) if (seat.view) files.add(seat.view);
        }
    }
    files.forEach((file) => preloadStageView(stageViewUrl(file)));
}

export function stageViewStatus(url) {
    return status[url] ?? "loading";
}
