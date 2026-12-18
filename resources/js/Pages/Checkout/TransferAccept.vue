<template>
    <Head :title="`Boletos para ${event.name || 'tu evento'}`" />

    <div class="page-layout">
        <SiteHeader />

        <main id="main-content" class="container transfer-page">
            <section class="transfer-card" aria-labelledby="transfer-title">
                <p class="transfer-from">{{ sender }} te envió</p>
                <h1 id="transfer-title">{{ count === 1 ? "1 boleto" : `${count} boletos` }} para {{ event.name }}</h1>
                <p v-if="event.date || event.venue" class="transfer-when">{{ [event.date, event.venue].filter(Boolean).join(" en ") }}</p>

                <ul class="transfer-tickets">
                    <li v-for="(ticket, index) in tickets" :key="index">
                        <span>{{ ticket.locality || "General" }}</span>
                        <strong v-if="ticket.seat">Asiento {{ ticket.seat }}</strong>
                    </li>
                </ul>

                <template v-if="status === 'pendiente'">
                    <p class="transfer-note">
                        Al aceptarlos quedan a tu nombre con un código nuevo y {{ sender }} ya no podrá usarlos. El enlace vence el {{ expires }}.
                    </p>
                    <p v-if="error" class="transfer-error" role="alert">{{ error }}</p>

                    <template v-if="session === 'customer'">
                        <p class="transfer-note">Los boletos se agregarán a tu cuenta.</p>
                        <button type="button" class="transfer-accept" :disabled="form.processing" @click="accept">
                            {{ form.processing ? "Aceptando…" : "Aceptar boletos" }}
                        </button>
                    </template>
                    <template v-else-if="session === 'guest'">
                        <p class="transfer-note">Para aceptarlos inicia sesión o crea tu cuenta en DeBoleto.</p>
                        <Link :href="route('transfer.login', token)" class="transfer-accept">Iniciar sesión para aceptar</Link>
                    </template>
                    <template v-else>
                        <p class="transfer-error" role="alert">Estos boletos los enviaste tú desde esta cuenta. Para aceptarlos inicia sesión con otra cuenta.</p>
                        <button type="button" class="transfer-accept" :disabled="switching" @click="switchAccount">
                            {{ switching ? "Cerrando sesión…" : "Cambiar de cuenta" }}
                        </button>
                    </template>
                </template>

                <p v-else class="transfer-state" role="status">{{ stateMessage }}</p>
            </section>
        </main>

        <SiteFooter />
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import SiteHeader from "@/components/SiteHeader.vue";
import SiteFooter from "@/components/SiteFooter.vue";

const props = defineProps({
    token: { type: String, required: true },
    status: { type: String, required: true },
    session: { type: String, default: "guest" },
    sender: { type: String, required: true },
    destination: { type: String, default: "" },
    expiresAt: { type: String, required: true },
    event: { type: Object, required: true },
    tickets: { type: Array, default: () => [] },
});

const page = usePage();
const form = useForm({});

const count = computed(() => props.tickets.length);
const error = computed(() => page.props.errors?.traspaso);
const expires = computed(() =>
    new Date(props.expiresAt).toLocaleString("es-MX", { day: "numeric", month: "long", hour: "2-digit", minute: "2-digit" }),
);
const stateMessage = computed(
    () =>
        ({
            aceptado: "Estos boletos ya se aceptaron. Búscalos en el enlace que te enviamos o en Mis compras.",
            cancelado: `${props.sender} canceló el envío. Si aún quieres los boletos, pídele que te los mande de nuevo.`,
            vencido: "El enlace venció. Pide que te envíen los boletos de nuevo.",
        })[props.status] ?? "Este enlace ya no está disponible.",
);

const switching = ref(false);

function accept() {
    form.post(route("transfer.accept", props.token), { preserveScroll: true });
}

function switchAccount() {
    switching.value = true;
    router.post(route("customer.logout"), {}, {
        onSuccess: () => router.visit(route("transfer.login", props.token)),
        onFinish: () => (switching.value = false),
    });
}
</script>

<style scoped>
.page-layout {
    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

.transfer-page {
    flex: 1;
    padding-block: var(--space-12) var(--space-16);
}

.transfer-card {
    max-width: 520px;
    margin-inline: auto;
}

.transfer-from {
    color: var(--color-brand);
    font-weight: 700;
}

.transfer-card h1 {
    margin-top: var(--space-1);
    font-size: var(--text-3xl);
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.02em;
    text-wrap: balance;
}

.transfer-when {
    margin-top: var(--space-2);
    color: var(--color-text-secondary);
}

.transfer-tickets {
    display: grid;
    gap: var(--space-2);
    margin-top: var(--space-6);
    padding: 0;
    list-style: none;
}

.transfer-tickets li {
    display: flex;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border: 1px dashed var(--color-border);
    border-radius: var(--radius-md);
}

.transfer-note,
.transfer-state {
    margin-top: var(--space-6);
    color: var(--color-text-secondary);
    line-height: 1.5;
}

.transfer-error {
    margin-top: var(--space-4);
    color: #f87171;
    font-weight: 600;
}

.transfer-accept {
    display: block;
    box-sizing: border-box;
    text-align: center;
    text-decoration: none;
    width: 100%;
    margin-top: var(--space-6);
    padding: var(--space-4);
    border: none;
    border-radius: var(--radius-md);
    background: var(--color-brand);
    color: #062016;
    font-size: var(--text-lg);
    font-weight: 800;
    cursor: pointer;
}

.transfer-accept:disabled {
    opacity: 0.6;
    cursor: wait;
}

.transfer-accept:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 3px;
}
</style>
