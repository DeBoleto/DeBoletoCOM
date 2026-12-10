<template>
    <Head :title="`Fila para ${event.name}`" />

    <div class="page-layout">
        <SiteHeader />

        <main id="main-content" class="container queue-page">
            <section class="queue-main" aria-live="polite">
                <p class="queue-event">{{ event.name }}</p>
                <h1>Estás en la fila para comprar</h1>

                <div class="queue-turn">
                    <template v-if="ready">
                        <p class="queue-count is-ready">Es tu turno</p>
                        <p class="queue-caption">Te llevamos a elegir tus boletos…</p>
                    </template>
                    <template v-else-if="turn.ahead === 0">
                        <p class="queue-count">Sigues tú</p>
                        <p class="queue-caption">Entras en menos de un minuto.</p>
                    </template>
                    <template v-else>
                        <p class="queue-count">{{ ahead }}</p>
                        <p class="queue-caption">
                            {{ turn.ahead === 1 ? "persona antes que tú" : "personas antes que tú" }} · unos {{ turn.minutes }}
                            {{ turn.minutes === 1 ? "minuto" : "minutos" }}
                        </p>
                    </template>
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

const turn = ref({ ...props.turn });
const ready = ref(false);
const offline = ref(false);
let timer = null;

const ahead = computed(() => turn.value.ahead.toLocaleString("es-MX"));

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
            window.location.assign(data.redirect);
            return;
        }

        if (ok && data?.status === "waiting") {
            turn.value = { ahead: data.ahead, minutes: data.minutes };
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
    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

.queue-page {
    flex: 1;
    padding-block: var(--space-12) var(--space-16);
}

.queue-main {
    max-width: 560px;
}

.queue-event {
    color: var(--color-brand);
    font-weight: 700;
    font-size: var(--text-sm);
}

.queue-main h1 {
    margin-top: 6px;
    font-size: var(--text-3xl);
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.02em;
    text-wrap: balance;
}

.queue-turn {
    margin-top: var(--space-8);
    padding: var(--space-6);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-lg);
    background: var(--color-surface-1);
}

.queue-count {
    font-size: clamp(3rem, 12vw, 5rem);
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
}

.queue-count.is-ready {
    color: var(--color-brand);
    font-size: clamp(2.25rem, 9vw, 3.5rem);
}

.queue-caption {
    margin-top: var(--space-3);
    color: var(--color-text-secondary);
    font-size: var(--text-lg);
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

@keyframes queue-pulse {
    50% {
        opacity: 0.3;
    }
}

@media (prefers-reduced-motion: reduce) {
    .queue-dot {
        animation: none;
    }
}
</style>
