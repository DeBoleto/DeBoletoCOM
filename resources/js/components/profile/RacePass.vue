<template>
    <header class="race-head">
        <span class="race-tag">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 22V4a1 1 0 0 1 .4-.8A6 6 0 0 1 8 2c3 0 5 2 8 2a6 6 0 0 0 3.6-1.2.5.5 0 0 1 .4.4v11a1 1 0 0 1-.4.8A6 6 0 0 1 16 16c-3 0-5-2-8-2a6 6 0 0 0-4 1.5" /></svg>
            {{ ticket.courtesy ? "Cortesía · Boleto de carrera" : "Boleto de carrera" }}
        </span>
        <h1 class="race-title">{{ event.name }}</h1>
        <p v-if="place" class="race-sub">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>
            {{ place }}
        </p>
        <div v-if="event.date || event.time || canTransfer" class="race-when">
            <p v-if="event.date || event.time" class="race-sub">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                {{ [event.date, event.time && `${event.time} h`].filter(Boolean).join(" · ") }}
            </p>
            <button v-if="canTransfer" type="button" class="race-transfer" @click="emit('transfer')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3l4 4-4 4M21 7H8M7 21l-4-4 4-4M3 17h13" /></svg>
                Transferir boletos
            </button>
        </div>
    </header>

    <section class="race-bib-area">
        <div class="race-bib">
            <span class="race-label">{{ ticket.kind === "parking" ? "Pase" : "Número de corredor" }}</span>
            <strong v-if="ticket.kind === 'parking'" class="race-bib-pending">{{ ticket.locality }}</strong>
            <strong v-else-if="runner?.number" class="race-bib-number">#{{ String(runner.number).padStart(3, "0") }}</strong>
            <strong v-else class="race-bib-pending">Por asignar</strong>
            <span v-if="ticket.kind !== 'parking'" class="race-category">Categoría: {{ ticket.locality || "General" }}</span>
            <span v-if="ticket.special" class="race-special">{{ ticket.special }}</span>
        </div>
    </section>

    <div class="race-divider" aria-hidden="true" />

    <section class="race-runner">
        <span class="race-label">Corredor registrado</span>
        <strong class="race-name">{{ runner?.name || purchase.holder || `Participante ${ticket.number}` }}</strong>

        <dl v-if="runner" class="race-grid">
            <div v-for="detail in runner.details" :key="detail.label" class="race-box">
                <dt>{{ detail.label }}</dt>
                <dd>{{ detail.value }}</dd>
            </div>
            <div v-if="runner.phone" class="race-box">
                <dt>Teléfono</dt>
                <dd>{{ runner.phone }}</dd>
            </div>
            <div v-if="runner.emergency.name || runner.emergency.phone" class="race-box race-box--emergency">
                <dt>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z" /></svg>
                    Contacto de emergencia
                </dt>
                <dd>
                    {{ runner.emergency.name || "—" }}
                    <a v-if="runner.emergency.phone" :href="`tel:${runner.emergency.phone}`">({{ runner.emergency.phone }})</a>
                </dd>
            </div>
        </dl>
    </section>

    <section class="race-access">
        <span class="race-access-title">Acceso dinámico de entrada</span>

        <div v-if="scanned" class="race-done" role="status">
            <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
            <strong>¡Boleto validado!</strong>
            <span>Este código ya se usó en la entrada.</span>
        </div>
        <template v-else-if="ticket.id">
            <div class="race-qr">
                <img :src="qrSrc" :alt="`Código de acceso del boleto ${ticket.id}`" width="170" height="170" />
            </div>
            <span class="race-folio">Folio: {{ ticket.id }}</span>
        </template>
    </section>
</template>

<script setup>
import { computed } from "vue";

const props = defineProps({
    event: { type: Object, required: true },
    purchase: { type: Object, required: true },
    ticket: { type: Object, required: true },
    qrSrc: { type: String, default: null },
    scanned: { type: Boolean, default: false },
    canTransfer: { type: Boolean, default: false },
});

const emit = defineEmits(["transfer"]);

const runner = computed(() => props.ticket.runner);

const place = computed(() => {
    if (props.event.place) return props.event.place;

    const where = [props.event.city, props.event.state].filter(Boolean).join(", ");
    return [props.event.venue, where].filter(Boolean).join(" - ");
});
</script>

<style scoped>
.race-head {
    padding: 22px 20px 20px;
    background: var(--race-green);
    color: #ffffff;
    text-align: center;
}

.race-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 12px;
    padding: 5px 16px;
    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: var(--radius-full);
    background: rgba(255, 255, 255, 0.2);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.race-title {
    margin-bottom: 8px;
    font-size: clamp(20px, 6vw, 24px);
    font-weight: 800;
    line-height: 1.25;
    letter-spacing: 0.02em;
    text-transform: uppercase;
}

.race-sub {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: 4px;
    color: rgba(255, 255, 255, 0.95);
    font-size: 13px;
    font-weight: 500;
}

.race-sub svg {
    flex: none;
}

.race-bib-area {
    padding: 20px 16px;
    background: #f4f6f8;
}

.race-bib {
    position: relative;
    display: grid;
    justify-items: center;
    max-width: 360px;
    margin: 0 auto;
    padding: 18px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    background: #ffffff;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.04);
    text-align: center;
}

.race-bib::before,
.race-bib::after {
    content: "";
    position: absolute;
    top: 14px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #cbd5e1;
    box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.25);
}

.race-bib::before {
    left: 14px;
}

.race-bib::after {
    right: 14px;
}

.race-label,
.race-box dt {
    display: block;
    color: #94a3b8;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.race-bib-number {
    margin: 4px 0 12px;
    color: var(--race-green);
    font-size: clamp(44px, 14vw, 52px);
    font-weight: 900;
    line-height: 1;
    letter-spacing: -0.02em;
    font-variant-numeric: tabular-nums;
}

.race-bib-pending {
    margin: 8px 0 14px;
    color: #64748b;
    font-size: 22px;
    font-weight: 800;
}

.race-category {
    padding: 6px 18px;
    border-radius: var(--radius-full);
    background: #e6f6f1;
    color: var(--race-green);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.race-special {
    margin-top: 8px;
    color: #475569;
    font-size: 12px;
    font-weight: 700;
}

.race-divider {
    border-bottom: 2px dashed #cbd5e1;
}

.race-runner {
    padding: 22px 20px 8px;
}

.race-name {
    display: block;
    margin: 4px 0 18px;
    color: #0f172a;
    font-size: clamp(17px, 5vw, 19px);
    font-weight: 800;
    letter-spacing: 0.01em;
    text-transform: uppercase;
}

.race-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.race-box {
    min-width: 0;
    padding: 12px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
}

.race-box dt {
    margin-bottom: 4px;
    font-size: 10px;
}

.race-box dd {
    color: #0f172a;
    font-size: 14px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.race-box--emergency {
    grid-column: 1 / -1;
    border: 1.5px dotted var(--race-green);
    background: #f0fdf4;
}

.race-box--emergency dt {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--race-green);
    font-size: 11px;
}

.race-box--emergency dd {
    font-weight: 700;
}

.race-box--emergency a {
    color: inherit;
    text-decoration: underline;
}

.race-access {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
    padding: 22px 20px 24px;
    text-align: center;
}

.race-access-title {
    color: #64748b;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.race-qr {
    padding: 16px;
    border: 1.5px solid #e2e8f0;
    border-radius: 20px;
    background: #ffffff;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
}

.race-qr img {
    display: block;
    width: min(62vw, 220px);
    height: min(62vw, 220px);
    image-rendering: pixelated;
}

.race-folio {
    padding: 8px 24px;
    border-radius: 10px;
    background: #f1f5f9;
    color: #1e293b;
    font-size: 15px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.race-done {
    display: grid;
    justify-items: center;
    gap: 4px;
    padding: 18px 0;
    color: var(--race-green);
}

.race-done strong {
    font-weight: 800;
}

.race-done span {
    color: #6b7280;
    font-size: var(--text-sm);
}
.race-when {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

.race-transfer {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    padding: 8px 12px;
    border: none;
    border-radius: 999px;
    background: #25a87b;
    color: #ffffff;
    font-size: var(--text-xs);
    font-weight: 800;
    white-space: nowrap;
    cursor: pointer;
}

.race-transfer:focus-visible {
    outline: 2px solid #25a87b;
    outline-offset: 2px;
}
</style>
