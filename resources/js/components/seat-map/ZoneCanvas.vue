<template>
    <div
        ref="host"
        class="konva-host"
        :style="{ width: `${stageWidth}px`, height: `${stageHeight}px` }"
    >
        <v-stage :config="stageConfig">
            <v-layer>
                <v-rect v-if="frame.stageBar && !frame.stageBar.points" :config="stageBarConfig" />
                <v-line v-if="frame.stageBar?.points" :config="stageShapeConfig" />
                <v-text v-if="frame.stageBar" :config="stageBarTextConfig" />
                <v-line
                    v-for="section in drawable"
                    :key="section.key"
                    :config="polygonConfig(section)"
                    @click="emit('select', section.key)"
                    @tap="emit('select', section.key)"
                    @mouseenter="(event) => enter(event, section)"
                    @mouseleave="leave"
                />
                <v-text
                    v-for="section in drawable"
                    :key="`${section.key}-label`"
                    :config="labelConfig(section)"
                />
                <template v-for="section in badged" :key="`${section.key}-badge`">
                    <v-circle :config="badgeConfig(section)" />
                    <v-text :config="badgeTextConfig(section)" />
                </template>
            </v-layer>
        </v-stage>
        <div class="visually-hidden">
            <button
                v-for="section in drawable"
                :key="section.key"
                type="button"
                :aria-pressed="section.key === activeKey"
                :aria-label="zoneAriaLabel(section)"
                @click="emit('select', section.key)"
            >
                {{ section.name }}
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { registerKonva } from "./registerKonva.js";
import { labelPoint } from "./polygonLabel.js";
import { MAP_INK, stageBarStyle, stageTextStyle } from "./mapTheme.js";

registerKonva();

const props = defineProps({
    sections: { type: Array, required: true },
    activeKey: { type: String, default: null },
    zoom: { type: Number, default: 1 },
    canvasSize: { type: Number, default: 2000 },
    mainStage: { type: Object, default: null },
    hoverKey: { type: String, default: null },
    disabledKeys: { type: Array, default: () => [] },
    badges: { type: Object, default: () => ({}) },
    autoHeight: { type: Boolean, default: true },
});

const emit = defineEmits(["select", "hover"]);

const host = ref(null);
const fitWidth = ref(640);
const fitHeight = ref(280);
let observer;

const drawable = computed(() =>
    props.sections.filter((section) => section.polygon.length >= 3),
);

const frame = computed(() => {
    if (!drawable.value.length) {
        const size = props.canvasSize || 2000;
        return {
            minX: 0,
            minY: 0,
            width: size,
            height: size,
            stageBar: null,
        };
    }

    let minX = Infinity;
    let minY = Infinity;
    let maxX = -Infinity;
    let maxY = -Infinity;

    for (const section of drawable.value) {
        for (const point of section.polygon) {
            minX = Math.min(minX, point.x);
            minY = Math.min(minY, point.y);
            maxX = Math.max(maxX, point.x);
            maxY = Math.max(maxY, point.y);
        }
    }

    const span = Math.max(maxX - minX, 200);
    const pad = span * 0.045;

    if (props.mainStage) {
        const bar = {
            x: props.mainStage.x,
            y: props.mainStage.y,
            width: props.mainStage.width,
            height: props.mainStage.height,
            label: props.mainStage.label || "ESCENARIO",
            points: props.mainStage.points?.length >= 3 ? props.mainStage.points : null,
        };
        const frameMinX = Math.min(minX, bar.x) - pad;
        const frameMinY = Math.min(minY, bar.y) - pad;
        const frameMaxX = Math.max(maxX, bar.x + bar.width) + pad;
        const frameMaxY = Math.max(maxY, bar.y + bar.height) + pad;

        return {
            minX: frameMinX,
            minY: frameMinY,
            width: frameMaxX - frameMinX,
            height: frameMaxY - frameMinY,
            stageBar: bar,
        };
    }

    const barWidth = Math.min(span * 0.46, 640);
    const barHeight = Math.max(80, span * 0.09);
    const barX = (minX + maxX) / 2 - barWidth / 2;
    const barY = minY - barHeight - span * 0.05;
    const frameMinX = Math.min(minX, barX) - pad;
    const frameMinY = barY - pad;
    const frameMaxX = Math.max(maxX, barX + barWidth) + pad;
    const frameMaxY = maxY + pad;

    return {
        minX: frameMinX,
        minY: frameMinY,
        width: frameMaxX - frameMinX,
        height: frameMaxY - frameMinY,
        stageBar: { x: barX, y: barY, width: barWidth, height: barHeight, label: "ESCENARIO" },
    };
});

const scale = computed(() => {
    if (!frame.value.width || !frame.value.height) return 1;
    const contain = Math.min(
        fitWidth.value / frame.value.width,
        fitHeight.value / frame.value.height,
    );
    return contain * props.zoom;
});

const fittedWidth = computed(() => frame.value.width * scale.value);
const fittedHeight = computed(() => frame.value.height * scale.value);

const stageWidth = computed(() => {
    const drawn = Math.max(1, Math.floor(fittedWidth.value));
    if (props.zoom > 1) return drawn;
    return Math.max(drawn, Math.floor(fitWidth.value));
});
const stageHeight = computed(() => {
    const drawn = Math.max(1, Math.floor(fittedHeight.value));
    if (props.zoom > 1) return drawn;
    return Math.max(drawn, Math.floor(fitHeight.value));
});

const offsetX = computed(() =>
    props.zoom > 1 ? 0 : (stageWidth.value - fittedWidth.value) / 2,
);
const offsetY = computed(() =>
    props.zoom > 1 ? 0 : (stageHeight.value - fittedHeight.value) / 2,
);

const stageConfig = computed(() => ({
    width: stageWidth.value,
    height: stageHeight.value,
    pixelRatio: window.devicePixelRatio || 1,
}));

const stageBarConfig = computed(() => {
    const bar = frame.value.stageBar;
    if (!bar) return {};
    return {
        x: px(bar.x),
        y: py(bar.y),
        width: bar.width * scale.value,
        height: bar.height * scale.value,
        ...stageBarStyle(bar.width * scale.value, bar.height * scale.value),
    };
});

// Escenario de forma libre (points del mapeador).
const stageShapeConfig = computed(() => {
    const bar = frame.value.stageBar;
    if (!bar?.points) return {};
    return {
        ...stageBarStyle(bar.width * scale.value, bar.height * scale.value),
        points: bar.points.flatMap((point) => [px(point.x), py(point.y)]),
        closed: true,
        lineJoin: "round",
        fillLinearGradientStartPoint: { x: px(bar.x), y: 0 },
        fillLinearGradientEndPoint: { x: px(bar.x + bar.width), y: 0 },
    };
});

const stageBarTextConfig = computed(() => {
    const bar = frame.value.stageBar;
    if (!bar) return {};
    if (bar.points) {
        const spot = labelPoint(bar.points);
        const width = Math.min(bar.width, spot.size * 1.8) * scale.value;
        const text = stageTextStyle(bar.label, width, Math.min(bar.height, spot.size) * scale.value);
        return { x: px(spot.x) - width / 2, y: py(spot.y) - text.fontSize / 2, width, text: bar.label, ...text };
    }
    const text = stageTextStyle(bar.label, bar.width * scale.value, bar.height * scale.value);
    return {
        x: px(bar.x),
        y: py(bar.y + bar.height / 2) - text.fontSize / 2,
        width: bar.width * scale.value,
        text: bar.label,
        ...text,
    };
});

function px(x) {
    return (x - frame.value.minX) * scale.value + offsetX.value;
}

function py(y) {
    return (y - frame.value.minY) * scale.value + offsetY.value;
}

const badged = computed(() =>
    drawable.value.filter((section) => (props.badges[section.key] ?? 0) > 0),
);

function polygonConfig(section) {
    const active = section.key === props.activeKey;
    const hovered = section.key === props.hoverKey;
    const disabled = props.disabledKeys.includes(section.key);
    return {
        points: section.polygon.flatMap((point) => [px(point.x), py(point.y)]),
        closed: true,
        fill: section.areaColor,
        opacity: disabled ? 0.28 : 1,
        stroke: active || hovered ? MAP_INK.highlight : MAP_INK.areaStroke,
        strokeWidth: (active ? 16 : hovered ? 12 : 4) * scale.value,
        shadowColor: MAP_INK.highlight,
        shadowBlur: hovered && !disabled ? 28 * scale.value : 0,
        shadowOpacity: 0.7,
        lineJoin: "round",
    };
}

function badgeRadius() {
    return Math.max(11, 34 * scale.value);
}

function badgeCenter(section) {
    const xs = section.polygon.map((point) => point.x);
    const ys = section.polygon.map((point) => point.y);
    return { x: px(Math.max(...xs)), y: py(Math.min(...ys)) };
}

function badgeConfig(section) {
    const center = badgeCenter(section);
    return {
        x: center.x - badgeRadius() * 0.6,
        y: center.y + badgeRadius() * 0.6,
        radius: badgeRadius(),
        fill: "#4ecba0",
        stroke: "#0a0a0f",
        strokeWidth: Math.max(2, 5 * scale.value),
        listening: false,
    };
}

function badgeTextConfig(section) {
    const center = badgeCenter(section);
    const radius = badgeRadius();
    const fontSize = radius * 1.05;
    return {
        x: center.x - radius * 0.6 - radius,
        y: center.y + radius * 0.6 - fontSize / 2,
        width: radius * 2,
        text: String(props.badges[section.key]),
        align: "center",
        fontSize,
        fontStyle: "bold",
        fill: "#06291d",
        listening: false,
    };
}

function enter(event, section) {
    setCursor(event, section);
    emit("hover", section.key);
}

function leave(event) {
    resetCursor(event);
    emit("hover", null);
}

function labelConfig(section) {
    const xs = section.polygon.map((point) => point.x);
    const ys = section.polygon.map((point) => point.y);
    const width = Math.max(...xs) - Math.min(...xs);
    const height = Math.max(...ys) - Math.min(...ys);
    const byWidth = (width / Math.max(section.name.length, 1)) * 1.35;
    const spot = labelPoint(section.polygon);
    // En un aro el alto total no sirve: manda el grosor de la franja.
    const byHeight = Math.min(height * 0.18, spot.size * 0.5);
    const fontSize = Math.max(18, Math.min(64, byWidth, byHeight)) * scale.value;

    return {
        x: px(spot.x - width / 2),
        y: py(spot.y) - fontSize / 2,
        width: width * scale.value,
        text: section.name,
        align: "center",
        fontSize,
        fontStyle: "bold",
        fill: fillTextColor(section.areaColor),
        listening: false,
    };
}

function fillTextColor(hex) {
    const value = String(hex || "").replace("#", "");
    if (value.length !== 6) return "#ffffff";
    const red = parseInt(value.slice(0, 2), 16);
    const green = parseInt(value.slice(2, 4), 16);
    const blue = parseInt(value.slice(4, 6), 16);
    const luminance = (0.299 * red + 0.587 * green + 0.114 * blue) / 255;
    return luminance > 0.62 ? "#111827" : "#ffffff";
}

function zonePriceLabel(section) {
    if (!section?.price) return "Precio no disponible";
    const current = section.price.discountPrice ?? section.price.originalPrice;
    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: "MXN",
    }).format(current);
}

function zoneAriaLabel(section) {
    return `Zona ${section.name}, ${zonePriceLabel(section)}`;
}

function setCursor(event, section) {
    const stage = event.target.getStage();
    if (stage) stage.container().style.cursor = section && props.disabledKeys.includes(section.key) ? "not-allowed" : "pointer";
}

function resetCursor(event) {
    const stage = event.target.getStage();
    if (stage) stage.container().style.cursor = "default";
}

let measuring = false;

function reservedBottom() {
    const nav = document.querySelector(".mobile-bottom-nav");
    if (!nav || getComputedStyle(nav).display === "none") return 36;
    return Math.ceil(nav.getBoundingClientRect().height) + 20;
}

function measure() {
    const viewport = host.value?.closest(".viewport");
    if (!viewport || measuring) return;
    measuring = true;
    try {
        if (props.autoHeight && window.scrollY <= 0) {
            const top = viewport.getBoundingClientRect().top;
            const desired = Math.max(240, Math.floor(window.innerHeight - top - reservedBottom()));
            const current = Math.round(viewport.getBoundingClientRect().height);
            if (Math.abs(current - desired) > 1) {
                viewport.style.height = `${desired}px`;
            }
        }
        fitWidth.value = Math.max(1, viewport.clientWidth);
        fitHeight.value = Math.max(1, viewport.clientHeight);
    } finally {
        measuring = false;
    }
}

onMounted(() => {
    measure();
    const viewport = host.value?.closest(".viewport");
    if (viewport) {
        observer = new ResizeObserver(measure);
        observer.observe(viewport);
    }
    window.addEventListener("resize", measure);
});

onUnmounted(() => {
    observer?.disconnect();
    window.removeEventListener("resize", measure);
});
</script>

<style scoped>
.konva-host {
    display: block;
}
</style>
