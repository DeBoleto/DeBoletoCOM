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
                <v-text v-if="frame.stageBar?.label" :config="stageBarTextConfig" />
                <template v-for="(object, index) in shapeObjects" :key="`object-${index}`">
                    <v-line v-if="object.points" :config="objectShapeConfig(object)" />
                    <v-group v-else :config="objectGroupConfig(object)">
                        <v-ellipse v-if="object.kind !== 'texto' && object.shape === 'ellipse'" :config="objectEllipseConfig(object)" />
                        <v-rect v-else-if="object.kind !== 'texto'" :config="objectRectConfig(object)" />
                        <v-text v-if="object.label" :config="objectBoxTextConfig(object)" />
                    </v-group>
                    <v-text v-if="object.points && object.label" :config="objectShapeTextConfig(object)" />
                </template>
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
                <!-- Etiquetas (objetos "texto"): encima del escenario, los objetos y las zonas. -->
                <v-group
                    v-for="(object, index) in textObjects"
                    :key="`text-${index}`"
                    :config="objectGroupConfig(object)"
                >
                    <v-text v-if="object.label" :config="objectBoxTextConfig(object)" />
                </v-group>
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
    objects: { type: Array, default: () => [] },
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

// Objetos del recinto (barras, baños, entradas, textos, escenarios extra…) como
// se guardaron en el mapa. Las mesas van dentro de su zona y no se dibujan aquí.
const shownObjects = computed(() =>
    (props.objects ?? [])
        .filter((object) => object.kind !== "mesa" && object.width > 0 && object.height > 0)
        .map((object) => ({ ...object, points: object.points?.length >= 3 && object.kind !== "texto" ? object.points : null })),
);
const shapeObjects = computed(() => shownObjects.value.filter((object) => object.kind !== "texto"));
const textObjects = computed(() => shownObjects.value.filter((object) => object.kind === "texto"));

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
    let bar;

    if (props.mainStage) {
        bar = {
            x: props.mainStage.x,
            y: props.mainStage.y,
            width: props.mainStage.width,
            height: props.mainStage.height,
            label: props.mainStage.label ?? "ESCENARIO",
            points: props.mainStage.points?.length >= 3 ? props.mainStage.points : null,
        };
    } else {
        const barWidth = Math.min(span * 0.46, 640);
        const barHeight = Math.max(80, span * 0.09);
        bar = {
            x: (minX + maxX) / 2 - barWidth / 2,
            y: minY - barHeight - span * 0.05,
            width: barWidth,
            height: barHeight,
            label: "ESCENARIO",
        };
    }

    for (const box of [bar, ...shownObjects.value]) {
        minX = Math.min(minX, box.x);
        minY = Math.min(minY, box.y);
        maxX = Math.max(maxX, box.x + box.width);
        maxY = Math.max(maxY, box.y + box.height);
    }

    return {
        minX: minX - pad,
        minY: minY - pad,
        width: maxX - minX + 2 * pad,
        height: maxY - minY + 2 * pad,
        stageBar: bar,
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

// Mismo tamaño de letra que en el mapa de asientos (VenueCanvas).
function objectFontSize(object, width, height) {
    return Math.max(8, Math.min(height * 0.5, (width / Math.max(object.label.length, 3)) * 1.25, 48)) * scale.value;
}

function objectShapeConfig(object) {
    return {
        points: object.points.flatMap((point) => [px(point.x), py(point.y)]),
        closed: true,
        lineJoin: "round",
        fill: object.color,
        opacity: 0.85,
        listening: false,
    };
}

function objectShapeTextConfig(object) {
    const spot = labelPoint(object.points);
    const width = Math.min(object.width, spot.size * 1.8);
    const fontSize = objectFontSize(object, width, spot.size);
    return {
        x: px(spot.x) - (width * scale.value) / 2,
        y: py(spot.y) - fontSize / 2,
        width: width * scale.value,
        text: object.label,
        align: "center",
        fontSize,
        fontStyle: "bold",
        fill: "#ffffff",
        listening: false,
    };
}

// Rectángulos, elipses y textos giran alrededor de su centro, como en el mapeador.
function objectGroupConfig(object) {
    return {
        x: px(object.x + object.width / 2),
        y: py(object.y + object.height / 2),
        rotation: object.rotation ?? 0,
        listening: false,
    };
}

function objectRectConfig(object) {
    const width = object.width * scale.value;
    const height = object.height * scale.value;
    return { x: -width / 2, y: -height / 2, width, height, cornerRadius: 4 * scale.value, fill: object.color, opacity: 0.85, listening: false };
}

function objectEllipseConfig(object) {
    return {
        radiusX: (object.width * scale.value) / 2,
        radiusY: (object.height * scale.value) / 2,
        fill: object.color,
        opacity: 0.85,
        listening: false,
    };
}

function objectBoxTextConfig(object) {
    const fontSize = objectFontSize(object, object.width, object.height);
    const width = object.width * scale.value;
    return {
        x: -width / 2,
        y: -fontSize / 2,
        width,
        text: object.label,
        align: "center",
        fontSize,
        fontStyle: "bold",
        fill: object.kind === "texto" ? object.color : "#ffffff",
        listening: false,
    };
}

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
