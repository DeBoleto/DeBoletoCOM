<template>
    <Head :title="`Fila para ${event.name}`" />

    <div class="page-layout">
        <SiteHeader />

        <main id="main-content" class="container queue-page">
            <section class="queue-main">
                <h1>Estás en FILA VIRTUAL, no actualices tu navegador</h1>
                <p class="queue-lead">{{ event.name }}</p>

                <article class="turn-ticket" :class="{ 'is-ready': ready }" aria-label="Tu boleto de turno">
                    <div class="turn-body">
                        <p class="turn-label">Tu turno</p>
                        <p class="turn-number">{{ format(turn.number) }}</p>
                    </div>
                    <div class="turn-stub" aria-hidden="true">
                        <span>Fila virtual</span>
                    </div>
                    <p v-if="ready" class="turn-stamp" role="status">¡Es tu turno!</p>
                </article>

                <div class="queue-board" aria-live="polite">
                    <p class="serving">
                        Ahora entra el turno
                        <span class="serving-roll">
                            <strong :key="ready ? turn.number : turn.serving">{{ format(ready ? turn.number : turn.serving) }}</strong>
                        </span>
                    </p>

                    <div class="line" aria-hidden="true">
                        <span class="line-you" :class="{ 'is-next': turn.ahead === 0 || ready }">Tú</span>
                        <span v-if="hidden > 0" class="line-more">+{{ format(hidden) }}</span>
                        <TransitionGroup tag="ol" name="person" class="line-people">
                            <li v-for="(number, index) in shown" :key="number" class="person" :style="{ '--i': index }"></li>
                        </TransitionGroup>
                        <span class="line-gate">Entrada</span>
                    </div>

                    <div class="progress" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" aria-label="Avance en la fila">
                        <span :style="{ width: `${progress}%` }"></span>
                    </div>

                    <p class="queue-caption">
                        <template v-if="ready">Te llevamos a elegir tus boletos…</template>
                        <template v-else-if="turn.ahead === 0">Sigues tú. Entras en menos de un minuto.</template>
                        <template v-else>
                            {{ format(turn.ahead) }} {{ turn.ahead === 1 ? "persona" : "personas" }} antes que tú, unos {{ turn.minutes }}
                            {{ turn.minutes === 1 ? "minuto" : "minutos" }}.
                        </template>
                    </p>
                </div>

                <ul class="queue-notes">
                    <li>Deja esta pestaña abierta: cuando sea tu turno pasas solo a elegir tus boletos.</li>
                    <li>Recargar la página no te quita tu lugar. Si cierras la pestaña por más de {{ limits.abandonMinutes }} minutos, lo pierdes.</li>
                    <li>Una vez dentro tienes {{ limits.accessMinutes }} minutos para apartar tus asientos.</li>
                </ul>

                <p class="queue-live">
                    <span class="queue-dot" :class="{ 'is-off': offline }" aria-hidden="true"></span>
                    {{ offline ? "Sin conexión; reintentando…" : "Tu lugar se actualiza solo." }}
                </p>
            </section>
        </main>

        <SiteFooter />
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import SiteHeader from "@/components/SiteHeader.vue";
import SiteFooter from "@/components/SiteFooter.vue";
import { getJson } from "@/components/checkout/api.js";

const props = defineProps({
    event: { type: Object, required: true },
    turn: { type: Object, required: true },
    pollSeconds: { type: Number, default: 10 },
    limits: { type: Object, required: true },
});

const VISIBLE_PEOPLE = 8;
const READY_PAUSE_MS = 1200;

const turn = ref({ ...props.turn });
const ready = ref(false);
const offline = ref(false);
const startKey = `vq_start_${props.event.id}_${props.turn.number}`;
const startAhead = ref(Math.max(props.turn.ahead, Number(sessionStorage.getItem(startKey)) || 0));
sessionStorage.setItem(startKey, String(startAhead.value));
let timer = null;

const format = (value) => Number(value || 0).toLocaleString("es-MX");

const shown = computed(() => {
    const count = ready.value ? 0 : Math.min(turn.value.ahead, VISIBLE_PEOPLE);
    return Array.from({ length: count }, (_, index) => turn.value.serving + count - 1 - index);
});
const hidden = computed(() => Math.max(0, turn.value.ahead - VISIBLE_PEOPLE));
const progress = computed(() => {
    if (ready.value) return 100;
    if (startAhead.value === 0) return 92;
    return Math.round(Math.min(92, Math.max(4, (1 - turn.value.ahead / startAhead.value) * 92)));
});

function schedule() {
    const jitter = 0.8 + Math.random() * 0.4;
    timer = setTimeout(check, props.pollSeconds * 1000 * jitter);
}

async function check() {
    try {
        const { ok, data } = await getJson(route("checkout.queue.status", props.event.id));
        offline.value = !ok;

        if (ok && data?.status === "active") {
            ready.value = true;
            sessionStorage.removeItem(startKey);
            const pause = window.matchMedia("(prefers-reduced-motion: reduce)").matches ? 0 : READY_PAUSE_MS;
            setTimeout(() => window.location.assign(data.redirect), pause);
            return;
        }

        if (ok && data?.status === "waiting") {
            turn.value = { ahead: data.ahead, minutes: data.minutes, number: data.number, serving: data.serving };
        }
    } catch {
        offline.value = true;
    }

    schedule();
}

onMounted(schedule);
onUnmounted(() => clearTimeout(timer));
</script>

<style scoped>
.page-layout {
    --paper: #e9fbf3;
    --paper-edge: #c9efdd;
    --ink: #0f2a20;
    --ink-soft: #3d6656;

    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

.queue-page {
    flex: 1;
    padding-block: var(--space-12) var(--space-16);
}

.queue-main {
    max-width: 600px;
}

.queue-main h1 {
    font-size: var(--text-3xl);
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.02em;
    text-wrap: balance;
}

.queue-lead {
    margin-top: var(--space-2);
    color: var(--color-text-secondary);
    font-size: var(--text-lg);
}

/* Boleto de turno */
.turn-ticket {
    position: relative;
    display: grid;
    grid-template-columns: 1fr auto;
    margin-top: var(--space-8);
    overflow: hidden;
    border-radius: var(--radius-lg);
    background:
        radial-gradient(circle at 0 50%, var(--color-bg) 14px, transparent 15px),
        radial-gradient(circle at 100% 50%, var(--color-bg) 14px, transparent 15px),
        var(--paper);
    color: var(--ink);
    box-shadow: 0 18px 40px -18px rgba(78, 203, 160, 0.45);
    animation: ticket-in 700ms cubic-bezier(0.2, 0.9, 0.25, 1.2) both;
}

.turn-ticket::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(105deg, transparent 35%, rgba(255, 255, 255, 0.75) 50%, transparent 65%);
    transform: translateX(-120%);
    animation: ticket-shine 6s ease-in-out 1.2s infinite;
    pointer-events: none;
}

.turn-body {
    padding: var(--space-6) var(--space-6) var(--space-6) var(--space-8);
}

.turn-label {
    color: var(--ink-soft);
    font-size: var(--text-sm);
    font-weight: 600;
}

.turn-number {
    margin-top: 2px;
    font-size: clamp(3.25rem, 15vw, 5.5rem);
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.04em;
    font-variant-numeric: tabular-nums;
}

.turn-stub {
    display: grid;
    place-items: center;
    padding-inline: var(--space-4);
    border-left: 2px dashed var(--paper-edge);
}

.turn-stub span {
    writing-mode: vertical-rl;
    transform: rotate(180deg);
    color: var(--ink-soft);
    font-size: var(--text-xs);
    font-weight: 700;
    letter-spacing: 0.08em;
}

.turn-stamp {
    position: absolute;
    top: 50%;
    left: 62%;
    padding: 6px 14px;
    white-space: nowrap;
    background: rgba(233, 251, 243, 0.85);
    border: 3px solid var(--color-accent);
    border-radius: var(--radius-sm);
    color: #15803d;
    font-size: clamp(1.25rem, 6vw, 1.75rem);
    font-weight: 800;
    transform: translate(-50%, -50%) rotate(-8deg);
    animation: stamp 420ms cubic-bezier(0.3, 1.6, 0.5, 1) both;
}

/* Tablero: turno que entra, hilera y avance */
.queue-board {
    margin-top: var(--space-6);
    padding: var(--space-5) var(--space-6);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-lg);
    background: var(--color-surface-1);
}

.serving {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 0.4em;
    color: var(--color-text-secondary);
}

.serving-roll {
    display: inline-block;
    overflow: hidden;
    height: 1.3em;
    font-size: var(--text-2xl);
    line-height: 1.3;
}

.serving-roll strong {
    display: inline-block;
    color: var(--color-brand);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    animation: roll-in 360ms ease-out both;
}

.line {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: var(--space-5);
}

.line-you {
    flex: none;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: var(--radius-full);
    background: var(--color-brand);
    color: var(--ink);
    font-size: var(--text-sm);
    font-weight: 800;
    box-shadow: 0 0 0 0 rgba(78, 203, 160, 0.55);
    animation: you-pulse 2.4s ease-out infinite;
}

.line-you.is-next {
    background: var(--color-accent);
}

.line-more {
    flex: none;
    color: var(--color-text-muted);
    font-size: var(--text-xs);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.line-people {
    position: relative;
    display: flex;
    flex: 1;
    justify-content: flex-end;
    gap: 8px;
    min-width: 0;
}

.person {
    flex: none;
    width: 14px;
    height: 14px;
    border-radius: var(--radius-full);
    background: var(--color-surface-3);
    border: 1px solid var(--color-border-strong);
    animation: bob 1.8s ease-in-out infinite;
    animation-delay: calc(var(--i) * -0.22s);
}

.person-move {
    transition: transform 500ms ease;
}

.person-enter-active,
.person-leave-active {
    transition: transform 500ms ease, opacity 500ms ease;
}

.person-leave-active {
    position: absolute;
    right: 0;
}

.person-enter-from {
    transform: translateX(-16px);
    opacity: 0;
}

.person-leave-to {
    transform: translateX(40px) scale(0.6);
    opacity: 0;
}

.line-gate {
    position: relative;
    z-index: 1;
    flex: none;
    background: var(--color-surface-1);
    padding: 8px 10px;
    border: 1px dashed var(--color-brand);
    border-radius: var(--radius-sm);
    color: var(--color-brand);
    font-size: var(--text-xs);
    font-weight: 700;
}

.progress {
    height: 6px;
    margin-top: var(--space-5);
    overflow: hidden;
    border-radius: var(--radius-full);
    background: var(--color-surface-3);
}

.progress span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, var(--color-brand), var(--color-accent));
    transition: width 800ms ease;
}

.queue-caption {
    margin-top: var(--space-4);
    color: var(--color-text-primary);
    font-size: var(--text-lg);
    font-variant-numeric: tabular-nums;
}

.queue-notes {
    display: grid;
    gap: var(--space-2);
    margin-top: var(--space-6);
    padding-left: 1.1em;
    list-style: disc;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    line-height: 1.6;
}

.queue-live {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: var(--space-8);
    color: var(--color-text-muted);
    font-size: var(--text-sm);
}

.queue-dot {
    width: 8px;
    height: 8px;
    border-radius: var(--radius-full);
    background: var(--color-brand);
    animation: queue-pulse 2s ease-in-out infinite;
}

.queue-dot.is-off {
    background: var(--color-danger);
    animation: none;
}

@keyframes ticket-in {
    from {
        opacity: 0;
        transform: translateY(-24px) rotate(-3deg);
    }
}

@keyframes ticket-shine {
    0%,
    70% {
        transform: translateX(-120%);
    }
    100% {
        transform: translateX(120%);
    }
}

@keyframes stamp {
    from {
        opacity: 0;
        transform: translate(-50%, -50%) rotate(-8deg) scale(2.2);
    }
}

@keyframes roll-in {
    from {
        opacity: 0;
        transform: translateY(100%);
    }
}

@keyframes bob {
    50% {
        transform: translateY(-4px);
    }
}

@keyframes you-pulse {
    70%,
    100% {
        box-shadow: 0 0 0 12px rgba(78, 203, 160, 0);
    }
}

@keyframes queue-pulse {
    50% {
        opacity: 0.3;
    }
}

@media (max-width: 420px) {
    .turn-body {
        padding-left: var(--space-6);
    }

    .person {
        width: 12px;
        height: 12px;
    }

    .line-people {
        gap: 6px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .turn-ticket,
    .turn-ticket::after,
    .turn-stamp,
    .serving-roll strong,
    .person,
    .line-you,
    .queue-dot {
        animation: none;
    }

    .turn-ticket::after {
        display: none;
    }

    .person-move,
    .person-enter-active,
    .person-leave-active,
    .progress span {
        transition: none;
    }
}
</style>
