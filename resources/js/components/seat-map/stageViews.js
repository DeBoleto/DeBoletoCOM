import { getCurrentInstance, onUnmounted, reactive, watch } from "vue";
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

/**
 * En celular la tarjeta llega con un toque (hover.tapped): se cierra sola a los
 * 4 s si no se tocó otro lugar antes.
 */
export const TAP_TIP_MS = 4000;

export function autoCloseTappedTip(hoverRef) {
    let timer = null;
    watch(hoverRef, (value) => {
        clearTimeout(timer);
        if (!value?.tapped) return;
        timer = setTimeout(() => {
            if (hoverRef.value === value) hoverRef.value = null;
        }, TAP_TIP_MS);
    });

    // Cualquier toque (otro asiento, fuera del mapa, botones de zoom, pellizco) o desplazar la página
    // cierra la tarjeta del toque; si el toque fue en un asiento, ese asiento abre la suya enseguida.
    if (typeof window === "undefined") return;
    const close = () => {
        if (hoverRef.value?.tapped) hoverRef.value = null;
    };
    const onPointerDown = (event) => {
        if (event.pointerType === "touch") close();
    };
    window.addEventListener("pointerdown", onPointerDown, { capture: true, passive: true });
    window.addEventListener("scroll", close, { capture: true, passive: true });
    if (getCurrentInstance()) {
        onUnmounted(() => {
            window.removeEventListener("pointerdown", onPointerDown, { capture: true });
            window.removeEventListener("scroll", close, { capture: true });
        });
    }
}

/**
 * Con un toque (celular) la tarjeta solo aparece si tiene una vista del escenario que no falló;
 * el hover de escritorio se muestra siempre.
 */
export function tapTipAllowed(hover, image) {
    if (!hover?.tapped) return true;

    return Boolean(image) && stageViewStatus(image) !== "failed";
}

/** Punto del toque o del mouse de un evento de Konva. */
export function pointerOf(event) {
    const touch = event?.evt?.changedTouches?.[0];
    return { clientX: touch?.clientX ?? event?.evt?.clientX ?? 0, clientY: touch?.clientY ?? event?.evt?.clientY ?? 0 };
}
