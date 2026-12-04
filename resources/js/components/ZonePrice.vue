<template>
    <span v-if="hasTotal" class="zone-price-wrap">
        <button
            ref="trigger"
            type="button"
            class="zone-total"
            :aria-expanded="open"
            :aria-describedby="open ? panelId : undefined"
            :aria-label="`${zone.name}: $${money(zone.totalPrice)} por boleto con comisión. Ver desglose`"
            @pointerdown="pointer = $event.pointerType"
            @pointerenter="onPointerEnter"
            @pointerleave="onPointerLeave"
            @focus="onFocus"
            @blur="hide"
            @click="onClick"
            @keydown.esc="hide"
        >
            <span class="zone-total-amount">${{ money(zone.totalPrice) }}</span>
            <svg
                class="zone-total-info"
                width="14"
                height="14"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="10" />
                <path d="M12 16v-4M12 8h.01" />
            </svg>
        </button>

        <Teleport to="body">
            <Transition name="zone-breakdown">
                <div
                    v-if="open"
                    :id="panelId"
                    ref="panel"
                    role="tooltip"
                    class="zone-breakdown"
                    :class="{ 'zone-breakdown--above': above }"
                    :style="{
                        top: `${position.top}px`,
                        left: `${position.left}px`,
                        width: `${position.width}px`,
                    }"
                >
                    <span
                        class="zone-breakdown-arrow"
                        :style="{ left: `${position.arrow}px` }"
                        aria-hidden="true"
                    />
                    <p class="zone-breakdown-eyebrow">Desglose por boleto</p>
                    <p class="zone-breakdown-zone">{{ zone.name }}</p>

                    <dl class="zone-breakdown-lines">
                        <div class="zone-breakdown-line">
                            <dt>Costo de la zona</dt>
                            <dd>
                                <span
                                    v-if="discounted"
                                    class="zone-breakdown-old"
                                    >${{ money(zone.originalPrice) }}</span
                                >
                                ${{ money(zonePrice) }}
                            </dd>
                        </div>
                        <div class="zone-breakdown-line">
                            <dt>
                                Comisión DeBoleto
                                <small
                                    >Cargo por servicio y pago en línea</small
                                >
                            </dt>
                            <dd>+ ${{ money(zone.fee ?? 0) }}</dd>
                        </div>
                        <div class="zone-breakdown-line zone-breakdown-total">
                            <dt>Total por boleto</dt>
                            <dd>${{ money(zone.totalPrice) }}</dd>
                        </div>
                    </dl>

                    <p v-if="discounted" class="zone-breakdown-note">
                        Incluye el descuento de la promoción de la zona.
                    </p>
                </div>
            </Transition>
        </Teleport>
    </span>

    <!-- Detalle anterior sin comisión: precio de la zona como antes. -->
    <span v-else class="zone-price">
        <span :class="{ 'old-price': discounted }"
            >${{ money(zone.originalPrice) }}</span
        >
        <span v-if="discounted" class="current-price"
            >${{ money(zone.discountPrice) }}</span
        >
    </span>
</template>

<script>
let panels = 0;
</script>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from "vue";

const props = defineProps({
    zone: { type: Object, required: true },
});

const panelId = `zone-breakdown-${++panels}`;
const trigger = ref(null);
const panel = ref(null);
const open = ref(false);
const pointer = ref("");
const above = ref(false);
const position = ref({ top: 0, left: 0, width: 280, arrow: 140 });

const hasTotal = computed(
    () => props.zone.totalPrice !== null && props.zone.totalPrice !== undefined,
);
const discounted = computed(
    () => Number(props.zone.originalPrice) !== Number(props.zone.discountPrice),
);
const zonePrice = computed(() =>
    discounted.value ? props.zone.discountPrice : props.zone.originalPrice,
);

function money(value) {
    const number = Number(value) || 0;
    return number.toLocaleString("es-MX", {
        minimumFractionDigits: Number.isInteger(number) ? 0 : 2,
        maximumFractionDigits: 2,
    });
}

// El panel va en <body> (no lo recorta la barra lateral) y se coloca bajo el precio,
// alineado a su derecha; si no cabe abajo, se abre arriba.
function place() {
    const rect = trigger.value?.getBoundingClientRect();
    if (!rect) return;
    const gutter = 16;
    const gap = 10;
    const width = Math.min(300, window.innerWidth - gutter * 2);
    const left = Math.min(
        Math.max(rect.right - width, gutter),
        window.innerWidth - width - gutter,
    );
    const height = panel.value?.offsetHeight ?? 0;
    above.value =
        rect.bottom + gap + height > window.innerHeight - gutter &&
        rect.top - gap - height > gutter;
    position.value = {
        top: above.value ? rect.top - gap - height : rect.bottom + gap,
        left,
        width,
        arrow: Math.min(
            Math.max(rect.left + rect.width / 2 - left, 18),
            width - 18,
        ),
    };
}

async function show() {
    if (open.value) return;
    open.value = true;
    place();
    await nextTick();
    place();
    window.addEventListener("scroll", hide, { passive: true, capture: true });
    window.addEventListener("resize", hide);
    document.addEventListener("pointerdown", onOutside, true);
}

function hide() {
    if (!open.value) return;
    open.value = false;
    window.removeEventListener("scroll", hide, { capture: true });
    window.removeEventListener("resize", hide);
    document.removeEventListener("pointerdown", onOutside, true);
}

// Con mouse se abre al pasar; con teclado, al enfocarlo; en pantallas táctiles, al tocar.
function onPointerEnter(event) {
    if (event.pointerType === "mouse") show();
}

function onPointerLeave(event) {
    if (event.pointerType === "mouse" && !keyboardFocus()) hide();
}

function keyboardFocus() {
    return trigger.value?.matches(":focus-visible") ?? false;
}

function onFocus() {
    if (keyboardFocus()) show();
}

function onClick() {
    if (pointer.value === "mouse") return;
    open.value ? hide() : show();
}

function onOutside(event) {
    if (!trigger.value?.contains(event.target)) hide();
}

onBeforeUnmount(hide);
</script>

<style scoped>
.zone-price-wrap {
    display: inline-flex;
    flex-shrink: 0;
}

.zone-total {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
    margin: -4px -8px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--color-text-primary);
    font: inherit;
    cursor: help;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.zone-total:hover,
.zone-total:focus-visible,
.zone-total[aria-expanded="true"] {
    background: var(--color-brand-dim);
}

.zone-total:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

.zone-total-amount {
    font-size: var(--text-base);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.zone-total-info {
    color: var(--color-text-secondary);
    transition: color 0.15s ease;
}

.zone-total:hover .zone-total-info,
.zone-total[aria-expanded="true"] .zone-total-info {
    color: var(--color-brand);
}

.zone-breakdown {
    position: fixed;
    z-index: 1000;
    padding: var(--space-5);
    border: 1px solid var(--color-border-strong);
    border-radius: var(--radius-lg);
    background: var(--color-surface-2);
    box-shadow: var(--shadow-lg);
    color: var(--color-text-primary);
    pointer-events: none;
    transform-origin: top right;
}

.zone-breakdown--above {
    transform-origin: bottom right;
}

.zone-breakdown-arrow {
    position: absolute;
    top: -6px;
    width: 12px;
    height: 12px;
    margin-left: -6px;
    border-top: 1px solid var(--color-border-strong);
    border-left: 1px solid var(--color-border-strong);
    background: var(--color-surface-2);
    transform: rotate(45deg);
}

.zone-breakdown--above .zone-breakdown-arrow {
    top: auto;
    bottom: -6px;
    transform: rotate(225deg);
}

.zone-breakdown-eyebrow {
    margin: 0;
    font-size: var(--text-xs);
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--color-brand);
}

.zone-breakdown-zone {
    margin: 2px 0 var(--space-4);
    font-size: var(--text-base);
    font-weight: 700;
    overflow-wrap: anywhere;
}

.zone-breakdown-lines {
    display: grid;
    gap: var(--space-3);
    margin: 0;
}

.zone-breakdown-line {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-4);
}

.zone-breakdown-line dt {
    display: grid;
    gap: 2px;
    font-size: var(--text-sm);
    color: var(--color-text-secondary);
}

.zone-breakdown-line dt small {
    font-size: var(--text-xs);
    color: var(--color-text-muted);
}

.zone-breakdown-line dd {
    margin: 0;
    font-size: var(--text-sm);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
    text-align: right;
}

.zone-breakdown-old {
    display: block;
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--color-text-muted);
    text-decoration: line-through;
}

.zone-breakdown-total {
    align-items: center;
    padding-top: var(--space-3);
    border-top: 1px dashed var(--color-border-strong);
}

.zone-breakdown-total dt {
    font-weight: 700;
    color: var(--color-text-primary);
}

.zone-breakdown-total dd {
    font-size: var(--text-lg);
    font-weight: 800;
    color: var(--color-brand);
}

.zone-breakdown-note {
    margin: var(--space-3) 0 0;
    font-size: var(--text-xs);
    color: var(--color-text-muted);
}

.zone-breakdown-enter-active,
.zone-breakdown-leave-active {
    transition:
        opacity 0.16s ease,
        transform 0.16s ease;
}

.zone-breakdown-enter-from,
.zone-breakdown-leave-to {
    opacity: 0;
    transform: translateY(-4px) scale(0.97);
}

.zone-breakdown--above.zone-breakdown-enter-from,
.zone-breakdown--above.zone-breakdown-leave-to {
    transform: translateY(4px) scale(0.97);
}

@media (prefers-reduced-motion: reduce) {
    .zone-breakdown-enter-active,
    .zone-breakdown-leave-active,
    .zone-total {
        transition: none;
    }
}

/* Precio sin comisión (detalle anterior): mismo estilo que antes. */
.zone-price {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-shrink: 0;
}

.old-price {
    font-size: var(--text-sm);
    color: var(--color-text-muted);
    text-decoration: line-through;
}

.current-price {
    font-size: var(--text-base);
    font-weight: 700;
    color: var(--color-text-primary);
}
</style>
