<template>
    <div ref="host" class="venue-canvas" :class="{ 'is-grabbing': grabbing }">
        <div class="visually-hidden">
            <template v-if="activeKey === null">
                <button v-for="zone in zoneButtons" :key="zone.key" type="button" @click="emit('zone', zone.key)">
                    {{ zone.name }}
                </button>
            </template>
            <template v-else>
                <button
                    v-for="seat in activeUnits"
                    :key="seat.table ?? seat.id"
                    type="button"
                    :disabled="readonly || seat.status !== 'disponible'"
                    :aria-pressed="seat.status === 'disponible' ? isSelected(seat) : undefined"
                    :aria-label="
                        seat.table
                            ? `Mesa ${seat.table}, ${seat.chairs} sillas, ${statusLabel(seat.status)}`
                            : `Fila ${seat.fila}, asiento ${seat.id}, ${statusLabel(seat.status)}`
                    "
                    @click="emit('toggle', seat)"
                >
                    {{ seat.table ?? seat.id }}
                </button>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import Konva from "konva";
import {
    MAP_INK,
    ROW_BAND,
    SEAT_GAP,
    SEAT_STATUS,
    ZONE_PILL,
    formatPrice,
    seatShape,
    stageBarStyle,
    stageTextStyle,
    zoneSeatColors,
} from "./mapTheme.js";
import { labelPoint, spanAt } from "./polygonLabel.js";
import { seatIcon } from "./seatIcons.js";
import { withoutOverlaps } from "./venueLayout.js";
import { splitTables, tableBody, tableUnit } from "./tableSale.js";
import { pointerOf } from "./stageViews.js";

const GRID = 20;
const RADIUS_MAP = 6;
const RADIUS_ZONE = 8;
const MAX_FIT = { map: 1, zone: 2 };
const ZOOM_STEP = 1.25;
const DIRECT_ON = 3;
const DIRECT_OFF = 2;
const DOUBLE_ZOOM = 3.5;
const DOUBLE_TAP_MS = 300;
const RING_UNTIL = 3;
const RING_PX = 34;

const STATUS_LABEL = {
    disponible: "Disponible",
    no_disponible: "No disponible",
    vendido: "Vendido",
    en_proceso: "En proceso de compra",
};

const props = defineProps({
    seats: { type: Array, required: true },
    zones: { type: Object, required: true },
    activeKey: { type: String, default: null },
    selectedKeys: { type: Array, default: () => [] },
    gapKeys: { type: Array, default: () => [] },
    mainStage: { type: Object, default: null },
    objects: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
    labels: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(["zone", "toggle", "hover", "scale", "direct"]);

const host = ref(null);
const grabbing = ref(false);
const direct = ref(false);

let stage = null;
let layer = null;
let observer = null;
let entrance = null;
let rings = null;
let fitScale = 1;
let zoomRatio = 1;
let lastTap = { id: null, at: 0 };
let pinch = null;
let lastMapTap = { at: 0, x: 0, y: 0 };
let seatedPills = [];
let pillGroup = null;
const nodes = new Map();
// Mesas que se venden completas: se eligen tocando la mesa, no sus sillas.
const tableNodes = new Map();

const reduceMotion = typeof window !== "undefined" && window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;

const activeSeats = computed(() => props.seats.filter((seat) => seat.key === props.activeKey));
const visibleSeats = computed(() => (props.activeKey === null ? props.seats : activeSeats.value));
const activeUnits = computed(() => {
    const { loose, tables } = splitTables(activeSeats.value);
    return [...loose, ...tables.map(unitOf)];
});
// Una zona con filas curvas o en V se ve con su forma real, no en cuadrícula.
const exactZone = computed(() => activeSeats.value.length > 0 && activeSeats.value.every((seat) => seat.exact));
const visibleLabels = computed(() =>
    props.activeKey === null
        ? props.labels
        : props.labels.filter((label) => label.key === props.activeKey && (exactZone.value ? label.exact : !label.exact)),
);
const selected = computed(() => new Set(props.selectedKeys));
const gaps = computed(() => new Set(props.gapKeys));
const index = computed(() => new Map(props.seats.map((seat) => [`${seat.key}:${seat.id}`, seat])));
const zoneButtons = computed(() =>
    Object.entries(props.zones)
        .filter(([, zone]) => zone.available)
        .map(([key, zone]) => ({ key, name: zone.name })),
);

function seatMode() {
    return props.activeKey !== null || direct.value;
}

function updateDirect(ratio) {
    const next = !props.readonly && props.activeKey === null && (ratio >= DIRECT_ON || (direct.value && ratio > DIRECT_OFF));
    if (next === direct.value) return;

    direct.value = next;
    emit("direct", next);
    paint();
}

function statusLabel(status) {
    return STATUS_LABEL[status] ?? status;
}

function isSelected(seat) {
    return selected.value.has(`${seat.key}:${seat.id}`);
}

function colorsFor(seat) {
    return zoneSeatColors(props.zones[seat.key]?.color);
}

function position(item) {
    return props.activeKey === null || exactZone.value ? { x: item.x * GRID, y: item.y * GRID } : { x: item.zx * GRID, y: item.zy * GRID };
}

function isGap(seat) {
    return gaps.value.has(`${seat.key}:${seat.id}`);
}

// Elegido y suelto van a tamaño completo; los demás según su estado.
function shapeOf(seat) {
    if (isSelected(seat) || isGap(seat)) return seatShape("disponible");
    return seatShape(seat.status);
}

// La marca se centra en el asiento con el tamaño que tiene en su estado.
function markStyle(seat, center, base) {
    if (seat.table) return { visible: false };

    const shape = shapeOf(seat);
    const radius = base * shape.scale;
    const placed = (fontSize) => ({ x: center.x - radius, y: center.y - fontSize * 0.48, width: radius * 2, fontSize });

    if (isGap(seat)) return { ...placed(base * 1.3), text: "!", fill: SEAT_GAP.mark, shadowOpacity: 0.8, visible: true };
    if (isSelected(seat)) return { ...placed(base * 1.3), text: "✓", fill: "#ffffff", shadowOpacity: 0, visible: seatMode() };
    if (shape.mark) return { ...placed(radius * 1.5), text: shape.mark, fill: shape.markFill, shadowOpacity: 0, visible: seatMode() };
    return { visible: false };
}

// Ícono de la fila o sección (accesible, VIP…) en blanco dentro del asiento.
// Se ve como las marcas: con los asientos a la vista y sin tapar la palomita
// del elegido ni la marca de vendido.
function iconStyle(seat, center, base) {
    const shape = shapeOf(seat);
    const show = seatMode() && !isSelected(seat) && !isGap(seat) && !shape.mark && shape.scale >= 0.9;
    if (!show) return { visible: false };

    const size = base * shape.scale * 1.25;
    const scale = size / 24;

    return { x: center.x - size / 2, y: center.y - size / 2, scaleX: scale, scaleY: scale, visible: true };
}

function stroke(seat) {
    if (isGap(seat)) return SEAT_GAP.stroke;
    return shapeOf(seat).outline ?? undefined;
}

// Halo del color de la zona en los asientos elegidos.
function glowStyle(seat, base) {
    if (!isSelected(seat)) return { shadowEnabled: false };
    return { shadowEnabled: true, shadowColor: colorsFor(seat).selected, shadowBlur: base * 1.4, shadowOpacity: 0.65 };
}

function seatAttrs(seat, base, zoneMode, size) {
    const shape = shapeOf(seat);
    const outline = stroke(seat);

    return {
        radius: base * shape.scale,
        fill: fill(seat),
        stroke: outline,
        strokeEnabled: Boolean(outline),
        strokeWidth: (seat.status === "en_proceso" ? 1.5 : zoneMode ? 2 : 1.5) * Math.sqrt(size),
        dash: isSelected(seat) || isGap(seat) ? [] : (shape.dash ?? []),
        ...glowStyle(seat, base),
    };
}

function fill(seat) {
    if (isSelected(seat)) return colorsFor(seat).selected;
    if (isGap(seat)) return SEAT_GAP.fill;
    if (seat.status === "disponible") return colorsFor(seat).available;
    return (SEAT_STATUS[seat.status] ?? SEAT_STATUS.no_disponible).fill;
}

function build() {
    if (!stage) return;

    entrance?.stop();
    layer.destroyChildren();
    nodes.clear();
    tableNodes.clear();

    const zoneMode = props.activeKey !== null;

    // Solo escuchan las áreas de acceso general: no tienen asientos, así que
    // tocar su área es la forma de abrirlas desde el mapa.
    const areas = new Konva.Group();
    const dots = new Konva.Group();
    // Etiquetas (objetos "texto"): encima del escenario, los objetos y las
    // áreas, pero debajo de los asientos para no tapar ninguno.
    const texts = new Konva.Group({ listening: false });

    if (!zoneMode) {
        for (const area of props.areas) addArea(areas, area);
        for (const object of props.objects) addObject(object.kind === "texto" ? texts : areas, object);
        if (props.mainStage) addMainStage(areas, props.mainStage);
    }

    // Con el área dibujada detrás no hace falta banda en el mapa completo.
    addRowBands(areas, visibleSeats.value.filter((seat) => zoneMode || !seat.inArea), zoneMode);

    for (const seat of visibleSeats.value) {
        const { x, y } = position(seat);
        const size = zoneMode ? 1 : (seat.size ?? 1);
        const cell = GRID * size;
        const radius = zoneMode ? RADIUS_ZONE : RADIUS_MAP * size;

        const circle = new Konva.Circle({
            x,
            y,
            ...seatAttrs(seat, radius, zoneMode, size),
            perfectDrawEnabled: false,
            shadowForStrokeEnabled: false,
            name: "seat",
            hitFunc(context, shape) {
                context.beginPath();
                context.arc(0, 0, cell / 2, 0, Math.PI * 2);
                context.closePath();
                context.fillStrokeShape(shape);
            },
        });

        const mark = new Konva.Text({
            align: "center",
            fontStyle: "bold",
            shadowColor: "#7f1d1d",
            shadowBlur: 2,
            listening: false,
            ...markStyle(seat, { x, y }, radius),
        });

        const glyph = seatIcon(seat.icon);
        const icon =
            glyph && !seat.table
                ? new Konva.Path({
                      data: glyph.path,
                      fill: "#ffffff",
                      shadowColor: "#0f172a",
                      shadowBlur: 1.5,
                      shadowOpacity: 0.45,
                      listening: false,
                      perfectDrawEnabled: false,
                      ...iconStyle(seat, { x, y }, radius),
                  })
                : null;

        if (seat.table) {
            circle.listening(false);
        } else {
            circle.on("click tap", (event) => onSeat(event, seat));
            circle.on("mouseenter", (event) => enter(event, seat, circle));
            circle.on("mouseleave", () => leave(seat, circle));
        }

        dots.add(circle, mark);
        if (icon) dots.add(icon);
        nodes.set(`${seat.key}:${seat.id}`, { circle, mark, icon, seat, base: radius, size, center: { x, y } });
    }

    const pills = new Konva.Group({ listening: false });
    pillGroup = zoneMode ? null : pills;
    if (!zoneMode) addZonePills(pills);

    for (const label of withoutOverlaps(visibleLabels.value, (label) => labelBox(label, zoneMode))) addRowLabel(areas, label, zoneMode);

    const tables = new Konva.Group();
    for (const table of splitTables(visibleSeats.value).tables) addTable(tables, table, zoneMode);

    rings = new Konva.Group({ listening: false });
    layer.add(areas, texts, tables, dots, pills, rings);
    fit();
    animateEntrance();
}

// Una banda suave por fila que sigue a los asientos (también en filas curvas o
// en V). Se corta en los pasillos para no unir bloques separados.
function addRowBands(group, seats, zoneMode) {
    const rows = new Map();
    for (const seat of seats) {
        const id = `${seat.key}|${seat.fila}`;
        if (!rows.has(id)) rows.set(id, []);
        rows.get(id).push(seat);
    }

    for (const row of rows.values()) {
        const color = props.zones[row[0].key]?.color ?? "#94a3b8";
        const size = zoneMode ? 1 : (row[0].size ?? 1);
        const cell = GRID * size;
        const points = row
            .slice()
            .sort((a, b) => a.zx - b.zx)
            .map(position);

        let segment = [points[0]];
        const flush = () => {
            group.add(bandShape(segment, cell, color, zoneMode));
            segment = [];
        };
        for (let index = 1; index < points.length; index++) {
            const previous = points[index - 1];
            const point = points[index];
            if (Math.hypot(point.x - previous.x, point.y - previous.y) > cell * ROW_BAND.splitAt) flush();
            segment.push(point);
        }
        flush();
    }
}

function bandShape(points, cell, color, zoneMode) {
    const common = { opacity: zoneMode ? ROW_BAND.opacityZone : ROW_BAND.opacityMap, perfectDrawEnabled: false, listening: false };
    const width = cell * ROW_BAND.width;

    if (points.length === 1) return new Konva.Circle({ x: points[0].x, y: points[0].y, radius: width / 2, fill: color, ...common });

    return new Konva.Line({
        points: points.flatMap((point) => [point.x, point.y]),
        stroke: color,
        strokeWidth: width,
        lineCap: "round",
        lineJoin: "round",
        ...common,
    });
}

// Nombre y precio de cada zona con área. En las zonas con asientos se
// esconde al acercar, cuando ya se ven los asientos.
function addZonePills(group) {
    const named = props.areas.map((area) => ({ area, zone: props.zones[area.key] })).filter(({ zone }) => zone?.name);
    const cap = pillCap(named.map(({ area }) => area));
    const candidates = named.map(({ area, zone }) => pillLayout(area, zone, cap));

    seatedPills = [];
    for (const pill of withoutOverlaps(candidates, (pill) => pill.box)) {
        const node = pillNode(pill);
        group.add(node);
        if (!pill.general) seatedPills.push(node);
    }
    showSeatedPills();
}

// Redibuja solo las etiquetas cuando una zona se agota o vuelve a tener lugares.
function refreshPills() {
    if (!pillGroup) return;

    pillGroup.destroyChildren();
    addZonePills(pillGroup);
    layer?.batchDraw();
}

const PILL_FONT = "Arial";
const PILL_LINE = 1.15;
const PILL_MIN = 10;
let measurer = null;

// Ancho del texto en negritas con letra de 1 px (Konva usa Arial).
function textWidth(text) {
    measurer ??= document.createElement("canvas").getContext("2d");
    measurer.font = `bold 100px ${PILL_FONT}`;

    return measurer.measureText(text).width / 100;
}

// Tope de la letra según el tamaño de todo el recinto, para que un área muy
// grande (una pista, un general) no ponga letras gigantes junto a las demás.
function pillCap(areas) {
    const points = areas.flatMap((area) => area.polygon);
    if (!points.length) return 26;
    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);

    return Math.max(26, Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys)) / 36);
}

// El nombre en 1, 2 o 3 renglones (cortando entre palabras, lo más parejo posible).
function nameLines(name) {
    const words = name.trim().split(/\s+/);
    const options = [[name.trim()]];
    const balanced = (count) => {
        let best = null;
        const walk = (from, lines) => {
            if (lines.length === count - 1) {
                const all = [...lines, words.slice(from).join(" ")];
                const widest = Math.max(...all.map(textWidth));
                if (!best || widest < best.widest) best = { lines: all, widest };
                return;
            }
            for (let end = from + 1; end <= words.length - (count - 1 - lines.length); end++) {
                walk(end, [...lines, words.slice(from, end).join(" ")]);
            }
        };
        walk(0, []);
        return best?.lines;
    };
    if (words.length >= 2) options.push(balanced(2));
    if (words.length >= 3 && words.length <= 12) options.push(balanced(3));

    return options.filter(Boolean);
}

// Nombre y precio a la medida de su área: la letra crece hasta llenar buena
// parte del ancho y el alto libres donde va la etiqueta (así en recintos
// grandes no se ve diminuta) y un nombre largo se parte en renglones.
function pillLayout(area, zone, cap) {
    const spot = labelPoint(area.polygon);
    const unavailable = zone.available === false;
    const agotada = !unavailable && zone.soldOut === true;
    const soldOut = unavailable || agotada;
    const detail = unavailable ? "No disponible" : agotada ? "Agotada" : formatPrice(zone.price);
    const roomWidth = (spanAt(area.polygon, spot, "x") || spot.size) * 0.82;
    const roomHeight = (spanAt(area.polygon, spot, "y") || spot.size) * 0.55;
    const detailWidth = detail ? textWidth(detail) * 0.9 : 0;

    let best = null;
    for (const lines of nameLines(zone.name)) {
        const width = Math.max(detailWidth, ...lines.map(textWidth)) + 1.4;
        const height = PILL_LINE * (lines.length + (detail ? 1 : 0)) + 0.8;
        const fontSize = Math.min(roomWidth / width, roomHeight / height, cap);
        // Un renglón más solo si la letra crece de verdad.
        if (!best || fontSize > best.fontSize * 1.08) best = { lines, width, height, fontSize };
    }

    const fontSize = Math.max(PILL_MIN, best.fontSize);

    return {
        general: area.general,
        name: best.lines.join("\n"),
        lines: best.lines.length,
        detail,
        soldOut,
        agotada,
        fontSize,
        padY: fontSize * 0.4,
        box: { x: spot.x, y: spot.y, width: best.width * fontSize, height: best.height * fontSize },
    };
}

function pillNode({ name, lines, detail, soldOut, agotada, fontSize, padY, box }) {
    const node = new Konva.Group({ x: box.x - box.width / 2, y: box.y - box.height / 2, listening: false });
    const text = {
        x: 0,
        width: box.width,
        align: "center",
        wrap: "none",
        ellipsis: true,
        fontFamily: PILL_FONT,
        lineHeight: PILL_LINE,
        listening: false,
        perfectDrawEnabled: false,
    };

    node.add(
        new Konva.Rect({
            width: box.width,
            height: box.height,
            cornerRadius: Math.min(box.height / 2, fontSize * 1.2),
            fill: ZONE_PILL.fill,
            opacity: ZONE_PILL.fillOpacity,
            shadowColor: ZONE_PILL.shadow,
            shadowBlur: fontSize * 0.6,
            shadowOpacity: 0.18,
            shadowOffsetY: fontSize * 0.1,
            perfectDrawEnabled: false,
            listening: false,
        }),
        new Konva.Text({ ...text, y: padY, text: name, fontSize, fontStyle: "bold", fill: soldOut ? ZONE_PILL.soldOut : ZONE_PILL.name }),
    );
    if (detail) {
        node.add(
            new Konva.Text({
                ...text,
                y: padY + fontSize * PILL_LINE * lines,
                text: detail,
                fontSize: fontSize * 0.9,
                fontStyle: "bold",
                fill: agotada ? ZONE_PILL.agotada : soldOut ? ZONE_PILL.soldOut : ZONE_PILL.price,
            }),
        );
    }

    return node;
}

function showSeatedPills() {
    const visible = !direct.value && zoomRatio < DIRECT_ON;
    for (const node of seatedPills) node.visible(visible);
}

function labelFont(label, zoneMode) {
    const size = zoneMode && !exactZone.value ? 1 : (label.size ?? 1);

    return { size, fontSize: (zoneMode ? 11 : 9) * size };
}

// Lo que ocupa el texto (aprox. 0.65 em por letra en negritas), no la caja de 2 celdas.
function labelBox(label, zoneMode) {
    const { x, y } = position(label);
    const { fontSize } = labelFont(label, zoneMode);

    return { x, y, width: Math.max(1, label.name.length) * fontSize * 0.65 + 2, height: fontSize + 2 };
}

// Nombre de la fila en sus extremos (<labels> del XML).
function addRowLabel(group, label, zoneMode) {
    const { x, y } = position(label);
    const { size, fontSize } = labelFont(label, zoneMode);
    const width = GRID * 2 * size;

    group.add(
        new Konva.Text({
            x: x - width / 2,
            y: y - fontSize / 2,
            width,
            text: label.name,
            align: "center",
            fontSize,
            fontStyle: "bold",
            fill: MAP_INK.rowLabel,
            listening: false,
            perfectDrawEnabled: false,
        }),
    );
}

// Las áreas vienen en px del mapa general, igual que el escenario.
function addArea(group, area) {
    const zone = props.zones[area.key];
    const color = zone?.color ?? "#94a3b8";
    const clickable = area.general && zone?.available !== false && !props.readonly;
    const opacity = area.hidden ? 0 : zone?.available === false ? 0.08 : area.general ? 0.3 : 0.16;

    const shape = new Konva.Line({
        points: area.polygon.flatMap((point) => [point.x, point.y]),
        closed: true,
        fill: color,
        opacity,
        stroke: color,
        strokeWidth: 3,
        lineJoin: "round",
        perfectDrawEnabled: false,
        listening: clickable,
    });
    group.add(shape);

    if (!clickable) return;

    shape.on("click tap", (event) => {
        event.cancelBubble = true;
        emit("zone", area.key);
    });
    shape.on("mouseenter", () => {
        stage.container().style.cursor = "pointer";
        shape.opacity(0.45);
    });
    shape.on("mouseleave", () => {
        stage.container().style.cursor = "default";
        shape.opacity(opacity);
    });
}

// El escenario viene en px del mapa general, la misma escala que los asientos (1 celda = GRID px).
function addMainStage(group, bar) {
    // Sin texto si en el mapeador se dejó vacío (label="").
    const label = bar.label ?? "ESCENARIO";

    // Forma libre (escenario en T, con pasarela…): se dibuja con sus puntos y el nombre en su parte más ancha.
    if (bar.points?.length >= 3) {
        const spot = labelPoint(bar.points);
        const width = Math.min(bar.width, spot.size * 1.8);
        const text = stageTextStyle(label, width, Math.min(bar.height, spot.size));
        const style = stageBarStyle(bar.width, bar.height);

        group.add(
            new Konva.Line({
                ...style,
                points: bar.points.flatMap((point) => [point.x, point.y]),
                closed: true,
                lineJoin: "round",
                fillLinearGradientStartPoint: { x: bar.x, y: 0 },
                fillLinearGradientEndPoint: { x: bar.x + bar.width, y: 0 },
            }),
        );
        if (label) group.add(new Konva.Text({ x: spot.x - width / 2, y: spot.y - text.fontSize / 2, width, text: label, ...text }));

        return;
    }

    const text = stageTextStyle(label, bar.width, bar.height);

    group.add(
        new Konva.Rect({ x: bar.x, y: bar.y, width: bar.width, height: bar.height, ...stageBarStyle(bar.width, bar.height) }),
    );
    if (label) group.add(new Konva.Text({ x: bar.x, y: bar.y + bar.height / 2 - text.fontSize / 2, width: bar.width, text: label, ...text }));
}

// Objeto del recinto en px del mapa general; gira alrededor de su centro como en el editor.
function addObject(group, object) {
    const text = object.kind === "texto";

    if (object.points?.length >= 3 && !text) {
        group.add(
            new Konva.Line({
                points: object.points.flatMap((point) => [point.x, point.y]),
                closed: true,
                lineJoin: "round",
                fill: object.color,
                opacity: 0.85,
                perfectDrawEnabled: false,
                listening: false,
            }),
        );

        if (object.label) {
            const spot = labelPoint(object.points);
            const width = Math.min(object.width, spot.size * 1.8);
            const fontSize = Math.max(8, Math.min(spot.size * 0.5, (width / Math.max(object.label.length, 3)) * 1.25, 48));
            group.add(
                new Konva.Text({
                    x: spot.x - width / 2,
                    y: spot.y - fontSize / 2,
                    width,
                    text: object.label,
                    align: "center",
                    fontSize,
                    fontStyle: "bold",
                    fill: "#ffffff",
                    listening: false,
                }),
            );
        }

        return;
    }

    const box = new Konva.Group({
        x: object.x + object.width / 2,
        y: object.y + object.height / 2,
        rotation: object.rotation ?? 0,
        listening: false,
    });

    if (!text) {
        const common = { fill: object.color, opacity: 0.85, perfectDrawEnabled: false, listening: false };
        box.add(
            object.shape === "ellipse"
                ? new Konva.Ellipse({ radiusX: object.width / 2, radiusY: object.height / 2, ...common })
                : new Konva.Rect({ x: -object.width / 2, y: -object.height / 2, width: object.width, height: object.height, cornerRadius: 4, ...common }),
        );
    }

    if (object.label) {
        const fontSize = Math.max(8, Math.min(object.height * 0.5, (object.width / Math.max(object.label.length, 3)) * 1.25, 48));
        box.add(
            new Konva.Text({
                x: -object.width / 2,
                y: -fontSize / 2,
                width: object.width,
                text: object.label,
                align: "center",
                fontSize,
                fontStyle: "bold",
                fill: text ? object.color : "#ffffff",
                listening: false,
            }),
        );
    }

    group.add(box);
}

// La mesa se dibuja entre sus sillas y recibe el toque en toda su huella:
// tocar cualquiera de sus sillas también elige la mesa.
function addTable(group, table, zoneMode) {
    const size = zoneMode ? 1 : (table.chairs[0].size ?? 1);
    const chairRadius = zoneMode ? RADIUS_ZONE : RADIUS_MAP * size;
    const body = tableBody(table.chairs.map(position), chairRadius, table.chairs[0].tableShape);
    const reachAround = (cx, cy) =>
        function hitFunc(context, node) {
            context.beginPath();
            context.arc(cx, cy, body.reach, 0, Math.PI * 2);
            context.closePath();
            context.fillStrokeShape(node);
        };
    const common = { x: body.x, y: body.y, name: "seat", perfectDrawEnabled: false, shadowForStrokeEnabled: false };
    const shape =
        body.shape === "rect"
            ? new Konva.Rect({
                  ...common,
                  width: body.width,
                  height: body.height,
                  offsetX: body.width / 2,
                  offsetY: body.height / 2,
                  rotation: body.rotation,
                  cornerRadius: Math.min(body.width, body.height) * 0.2,
                  hitFunc: reachAround(body.width / 2, body.height / 2),
              })
            : new Konva.Circle({ ...common, radius: body.radius, hitFunc: reachAround(0, 0) });
    const inner = body.shape === "rect" ? Math.min(body.width, body.height) : body.radius * 2;
    const fontSize = Math.max(3, Math.min(inner * 0.42, (inner * 1.5) / Math.max(2, String(table.id).length)));
    const label = new Konva.Text({
        x: body.x - inner,
        y: body.y - fontSize * 0.5,
        width: inner * 2,
        text: String(table.id),
        align: "center",
        fontSize,
        fontStyle: "bold",
        listening: false,
    });

    shape.setAttrs(tableAttrs(table, size));
    label.setAttrs(tableLabelAttrs(table));
    shape.on("click tap", (event) => onTable(event, table));
    shape.on("mouseenter", (event) => enterTable(event, table, shape));
    shape.on("mouseleave", () => leave(null, shape));

    group.add(shape, label);
    tableNodes.set(`${table.key}:${table.id}`, { shape, label, table, size });
}

function unitOf(table) {
    return tableUnit(table, (seat) => latest(seat).status);
}

function tableAttrs(table, size) {
    const unit = unitOf(table);
    const colors = colorsFor(unit);
    const chosen = isSelected(unit);
    const status = SEAT_STATUS[unit.status] ?? SEAT_STATUS.no_disponible;
    const available = unit.status === "disponible";

    return {
        fill: chosen ? colors.selected : available ? colors.available : status.fill,
        stroke: chosen ? colors.glow : available ? "#ffffff" : (status.stroke ?? "#94a3b8"),
        strokeWidth: 1.5 * Math.sqrt(size),
        dash: unit.status === "en_proceso" ? [3, 2] : [],
        shadowEnabled: chosen,
        shadowColor: colors.selected,
        shadowBlur: 12 * Math.sqrt(size),
        shadowOpacity: 0.65,
    };
}

function tableLabelAttrs(table) {
    const unit = unitOf(table);
    const colors = colorsFor(unit);
    const chosen = isSelected(unit);

    return {
        fill: chosen ? colors.selectedText : unit.status === "disponible" ? colors.availableText : (SEAT_STATUS[unit.status] ?? SEAT_STATUS.no_disponible).text,
        visible: seatMode(),
    };
}

function onTable(event, table) {
    event.cancelBubble = true;

    if (!seatMode()) {
        mapTap();
        return;
    }

    const id = `${table.key}:${table.id}`;
    const now = Date.now();
    if (lastTap.id === id && now - lastTap.at < 400) return;
    lastTap = { id, at: now };

    const unit = unitOf(table);
    // En celular el toque también abre la tarjeta (con la vista del escenario, si hay).
    if (event.type === "tap") emit("hover", { seat: unit, zoneMode: true, ...pointerOf(event), tapped: true });
    if (props.readonly || unit.status !== "disponible" || !props.zones[table.key]?.available) return;

    emit("toggle", unit);

    const shape = tableNodes.get(id)?.shape;
    if (shape && !isSelected(unit) && !reduceMotion) {
        shape.scale({ x: 1.2, y: 1.2 });
        shape.to({ scaleX: 1, scaleY: 1, duration: 0.5, easing: Konva.Easings.ElasticEaseOut });
    }
}

function enterTable(event, table, shape) {
    const unit = unitOf(table);
    const picking = seatMode();
    const clickable = picking && !props.readonly && props.zones[table.key]?.available && unit.status === "disponible";
    stage.container().style.cursor = clickable ? "pointer" : picking ? "default" : "zoom-in";

    if (clickable && !reduceMotion) shape.to({ scaleX: 1.08, scaleY: 1.08, duration: 0.15 });

    emit("hover", { seat: unit, zoneMode: picking, clientX: event.evt?.clientX ?? 0, clientY: event.evt?.clientY ?? 0 });
}

function latest(seat) {
    return index.value.get(`${seat.key}:${seat.id}`) ?? seat;
}

function paint() {
    const zoneMode = props.activeKey !== null;
    for (const { circle, mark, icon, seat, base, size, center } of nodes.values()) {
        const current = latest(seat);
        circle.setAttrs(seatAttrs(current, base, zoneMode, size));
        mark.setAttrs(markStyle(current, center, base));
        icon?.setAttrs(iconStyle(current, center, base));
    }

    for (const { shape, label, table, size } of tableNodes.values()) {
        shape.setAttrs(tableAttrs(table, size));
        label.setAttrs(tableLabelAttrs(table));
    }

    showSeatedPills();
    drawRings();
    layer?.batchDraw();
}

function zoomed(ratio) {
    zoomRatio = ratio;
    emit("scale", ratio);
    updateDirect(ratio);
    showSeatedPills();
    drawRings();
    layer?.batchDraw();
}

// Con el mapa completo poco acercado los asientos elegidos se pierden entre
// los demás: se marcan con un círculo del color de la zona, uno por grupo de
// asientos cercanos.
function drawRings() {
    if (!rings || !stage) return;

    rings.destroyChildren();
    if (props.activeKey !== null || zoomRatio >= RING_UNTIL) return;

    const scale = stage.scaleX();
    const reach = RING_PX / scale;
    const groups = [];

    for (const { circle, seat } of nodes.values()) {
        if (!isSelected(seat)) continue;

        const point = { x: circle.x(), y: circle.y() };
        const group = groups.find((candidate) => candidate.key === seat.key && Math.hypot(candidate.x - point.x, candidate.y - point.y) < reach);

        if (group) {
            group.count++;
            group.x += (point.x - group.x) / group.count;
            group.y += (point.y - group.y) / group.count;
        } else {
            groups.push({ key: seat.key, x: point.x, y: point.y, count: 1, color: colorsFor(seat).selected });
        }
    }

    for (const group of groups) {
        rings.add(
            new Konva.Circle({ x: group.x, y: group.y, radius: reach, fill: group.color, opacity: 0.12, perfectDrawEnabled: false }),
            new Konva.Circle({ x: group.x, y: group.y, radius: reach, stroke: group.color, strokeWidth: 4 / scale, opacity: 0.55, perfectDrawEnabled: false }),
        );
    }
}

function contentBox() {
    return layer.getClientRect({ relativeTo: layer, skipShadow: true, skipStroke: true });
}

function fit() {
    if (!stage) return;

    rings?.destroyChildren();
    const box = contentBox();
    if (!box.width || !box.height) return;

    const margin = 0.92;
    const limit = props.activeKey === null ? MAX_FIT.map : MAX_FIT.zone;
    fitScale = Math.min((stage.width() * margin) / box.width, (stage.height() * margin) / box.height, limit);

    stage.scale({ x: fitScale, y: fitScale });
    stage.position({
        x: (stage.width() - box.width * fitScale) / 2 - box.x * fitScale,
        y: (stage.height() - box.height * fitScale) / 2 - box.y * fitScale,
    });
    stage.batchDraw();
    zoomed(1);
}

function zoomAt(next, point) {
    if (!stage) return;

    const min = fitScale * 0.8;
    const max = Math.max(fitScale * 6, 3);
    const scale = Math.max(min, Math.min(max, next));
    const old = stage.scaleX();
    const anchor = { x: (point.x - stage.x()) / old, y: (point.y - stage.y()) / old };

    stage.scale({ x: scale, y: scale });
    stage.position({ x: point.x - anchor.x * scale, y: point.y - anchor.y * scale });
    stage.batchDraw();
    zoomed(scale / fitScale);
}

function center() {
    return { x: stage.width() / 2, y: stage.height() / 2 };
}

function zoomToPoint(pointer) {
    const old = stage.scaleX();
    const scale = fitScale * DOUBLE_ZOOM;
    const world = { x: (pointer.x - stage.x()) / old, y: (pointer.y - stage.y()) / old };
    const target = { x: stage.width() / 2 - world.x * scale, y: stage.height() / 2 - world.y * scale };
    const done = () => zoomed(DOUBLE_ZOOM);

    if (reduceMotion) {
        stage.scale({ x: scale, y: scale });
        stage.position(target);
        stage.batchDraw();
        done();
        return;
    }

    stage.to({ scaleX: scale, scaleY: scale, x: target.x, y: target.y, duration: 0.35, easing: Konva.Easings.EaseInOut, onFinish: done });
}

function zoomIn() {
    zoomAt(stage.scaleX() * ZOOM_STEP, center());
}

function zoomOut() {
    zoomAt(stage.scaleX() / ZOOM_STEP, center());
}

// En el mapa completo un toque no hace nada: dos toques seguidos acercan el
// mapa centrado donde se tocó.
function mapTap() {
    const pointer = stage.getPointerPosition();
    const now = Date.now();
    const second = pointer && now - lastMapTap.at < DOUBLE_TAP_MS && Math.hypot(pointer.x - lastMapTap.x, pointer.y - lastMapTap.y) < 40;

    if (second) {
        lastMapTap = { at: 0, x: 0, y: 0 };
        zoomToPoint(pointer);
        return;
    }

    lastMapTap = { at: now, x: pointer?.x ?? 0, y: pointer?.y ?? 0 };
}

function onStageTap(event) {
    // Tocar fuera de los asientos cierra la tarjeta abierta con un toque.
    if (event.type === "tap" && event.target === stage) emit("hover", null);
    if (seatMode() || pinch) return;
    if (event.target !== stage && event.target.name() === "seat") return;
    mapTap();
}

function onSeat(event, seat) {
    event.cancelBubble = true;

    if (!seatMode()) {
        mapTap();
        return;
    }

    const id = `${seat.key}:${seat.id}`;
    const now = Date.now();
    if (lastTap.id === id && now - lastTap.at < 400) return;
    lastTap = { id, at: now };

    const current = latest(seat);
    // En celular el toque también abre la tarjeta (con la vista del escenario, si hay).
    if (event.type === "tap") emit("hover", { seat: current, zoneMode: true, ...pointerOf(event), tapped: true });
    if (props.readonly || current.status !== "disponible" || !props.zones[seat.key]?.available) return;

    emit("toggle", current);
    if (!isSelected(current)) ripple(nodes.get(id)?.circle, colorsFor(current).glow);
}

function enter(event, stale, circle) {
    const seat = latest(stale);
    const picking = seatMode();
    const available = props.zones[seat.key]?.available;
    const clickable = picking && !props.readonly && available && seat.status === "disponible";
    stage.container().style.cursor = clickable ? "pointer" : picking ? "default" : "zoom-in";

    if (picking && clickable && !reduceMotion) {
        circle.to({ scaleX: 1.35, scaleY: 1.35, duration: 0.15 });
    }

    emit("hover", { seat, zoneMode: picking, clientX: event.evt?.clientX ?? 0, clientY: event.evt?.clientY ?? 0 });
}

function leave(seat, circle) {
    stage.container().style.cursor = "default";
    if (seatMode() && !reduceMotion) circle.to({ scaleX: 1, scaleY: 1, duration: 0.15 });
    emit("hover", null);
}

function ripple(circle, color) {
    if (!circle || reduceMotion) return;

    circle.scale({ x: 1.7, y: 1.7 });
    circle.to({ scaleX: 1, scaleY: 1, duration: 0.5, easing: Konva.Easings.ElasticEaseOut });

    const wave = new Konva.Circle({
        x: circle.x(),
        y: circle.y(),
        radius: circle.radius(),
        stroke: color,
        strokeWidth: 3,
        listening: false,
    });
    circle.getParent().add(wave);
    wave.to({
        radius: circle.radius() * 3,
        strokeWidth: 0.5,
        opacity: 0,
        duration: 0.55,
        easing: Konva.Easings.EaseOut,
        onFinish: () => wave.destroy(),
    });
}

function easeOutBack(t) {
    const c1 = 1.70158;
    return 1 + (c1 + 1) * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
}

function animateEntrance() {
    const circles = layer.find(".seat");
    if (!circles.length || reduceMotion || circles.length > 4000) return;

    let minY = Infinity;
    let maxY = -Infinity;
    circles.forEach((circle) => {
        minY = Math.min(minY, circle.y());
        maxY = Math.max(maxY, circle.y());
    });
    const span = maxY - minY || 1;

    circles.forEach((circle) => {
        circle.setAttr("delay", ((circle.y() - minY) / span) * 500);
        circle.scale({ x: 0, y: 0 });
    });

    entrance = new Konva.Animation((frame) => {
        let done = true;
        circles.forEach((circle) => {
            const progress = Math.min(1, Math.max(0, (frame.time - circle.getAttr("delay")) / 360));
            if (progress < 1) done = false;
            const scale = easeOutBack(progress);
            circle.scale({ x: scale, y: scale });
        });
        if (done) entrance.stop();
    }, layer);
    entrance.start();
}

function distance(a, b) {
    return Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
}

function onTouchMove(event) {
    const touches = event.evt.touches;
    if (touches.length !== 2) return;

    event.evt.preventDefault();
    stage.draggable(false);

    const rect = stage.container().getBoundingClientRect();
    const midpoint = {
        x: (touches[0].clientX + touches[1].clientX) / 2 - rect.left,
        y: (touches[0].clientY + touches[1].clientY) / 2 - rect.top,
    };
    const gap = distance(touches[0], touches[1]);

    if (!pinch) emit("hover", null);
    if (pinch) zoomAt(stage.scaleX() * (gap / pinch), midpoint);
    pinch = gap;
}

function onTouchEnd() {
    pinch = null;
    stage.draggable(true);
}

function onWheel(event) {
    event.evt.preventDefault();
    emit("hover", null);
    const pointer = stage.getPointerPosition();
    if (!pointer) return;
    zoomAt(stage.scaleX() * (event.evt.deltaY > 0 ? 1 / 1.1 : 1.1), pointer);
}

function resize() {
    if (!stage || !host.value) return;
    const { clientWidth, clientHeight } = host.value;
    if (!clientWidth || !clientHeight) return;
    if (clientWidth === stage.width() && clientHeight === stage.height()) return;
    stage.size({ width: clientWidth, height: clientHeight });
    fit();
}

watch(() => props.activeKey, build);
watch(
    () => Object.entries(props.zones).map(([key, zone]) => `${key}:${zone.soldOut ? 1 : 0}`).join("|"),
    refreshPills,
);
watch(() => [props.mainStage, props.objects, props.areas, props.labels], build);
watch(() => props.seats.map((seat) => seat.key + seat.id).join("|"), build);
watch([() => props.seats, () => props.selectedKeys, () => props.gapKeys], paint);

onMounted(() => {
    stage = new Konva.Stage({
        container: host.value,
        width: host.value.clientWidth || 320,
        height: host.value.clientHeight || 320,
        draggable: true,
    });
    layer = new Konva.Layer();
    stage.add(layer);

    stage.on("dragstart", () => {
        grabbing.value = true;
        emit("hover", null);
    });
    stage.on("dragend", () => (grabbing.value = false));
    stage.on("wheel", onWheel);
    stage.on("touchmove", onTouchMove);
    stage.on("touchend touchcancel", onTouchEnd);
    stage.on("click tap", onStageTap);

    build();

    if (typeof ResizeObserver !== "undefined") {
        observer = new ResizeObserver(resize);
        observer.observe(host.value);
    }
});

onBeforeUnmount(() => {
    observer?.disconnect();
    entrance?.stop();
    stage?.destroy();
});

defineExpose({ zoomIn, zoomOut, reset: fit });
</script>

<style scoped>
.venue-canvas {
    position: relative;
    width: 100%;
    height: 100%;
    touch-action: none;
    cursor: grab;
    user-select: none;
    -webkit-user-select: none;
}

.venue-canvas.is-grabbing {
    cursor: grabbing;
}
</style>
