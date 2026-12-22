<template>
    <ProfileShell title="Mis compras">
        <div v-if="purchases.length" class="filters" role="tablist" aria-label="Filtrar compras">
            <button
                v-for="option in filters"
                :key="option.value"
                type="button"
                role="tab"
                class="filter"
                :class="{ 'is-active': filter === option.value }"
                :aria-selected="filter === option.value"
                @click="filter = option.value"
            >
                {{ option.label }} <span class="filter-count">{{ count(option.value) }}</span>
            </button>
        </div>

        <ul v-if="visible.length" class="purchases" role="list">
            <li v-for="purchase in visible" :key="purchase.code" class="purchases-item">
                <!-- Escritorio: tarjeta como en deboleto -->
                <article class="card" :class="{ 'is-muted': !isActive(purchase) }">
                    <div class="card-top">
                        <span class="card-tag">Evento</span>
                        <h2 class="card-title" :title="purchase.event.name">{{ purchase.event.name }}</h2>
                        <p class="card-folio">Folio: <strong>{{ purchase.folio }}</strong></p>
                        <p v-if="place(purchase)" class="card-place">{{ place(purchase) }}</p>
                        <p v-if="transferNote(purchase)" class="transfer-note">{{ transferNote(purchase) }}</p>

                        <dl class="card-details">
                            <div class="card-detail">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                                <dt>Fecha del evento</dt>
                                <dd>{{ shortDate(purchase.event.iso) || purchase.event.date || "--" }}</dd>
                            </div>
                            <div class="card-detail">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>
                                <dt>Localidad</dt>
                                <dd :title="zone(purchase)">{{ zone(purchase) }}</dd>
                            </div>
                            <div class="card-detail">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path :d="SEAT_ICON" /></svg>
                                <dt>Asientos</dt>
                                <dd :title="seats(purchase)">{{ seats(purchase) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <footer class="card-foot">
                        <div class="card-meta">
                            <span>Fecha de compra</span>
                            <strong>{{ longDate(purchase.purchasedAt) }}</strong>
                        </div>
                        <div class="card-meta card-meta--end">
                            <span>Pagado</span>
                            <strong>{{ paid(purchase) }}</strong>
                        </div>
                        <a
                            v-if="purchase.action.url"
                            :href="purchase.action.url"
                            class="card-action"
                            :target="opensTab(purchase) ? '_blank' : undefined"
                            rel="noopener"
                        >
                            {{ actionLabel(purchase) }}
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                            <span v-if="opensTab(purchase)" class="visually-hidden">(se abre en otra pestaña)</span>
                        </a>
                        <span v-else class="card-action is-disabled">{{ purchase.action.label }}</span>
                    </footer>

                    <Link v-if="purchase.participants" :href="purchase.participants.url" class="card-edit">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="m17 11 2 2 4-4" /></svg>
                        <span class="card-edit-label">Editar participantes</span>
                        <span class="card-edit-until">Hasta el {{ purchase.participants.until }}</span>
                    </Link>
                </article>

                <!-- Móvil: boleto con talón como en deboleto -->
                <article class="ticket" :class="{ 'is-muted': !isActive(purchase) }">
                    <div class="ticket-main">
                        <div class="ticket-poster">
                            <img v-if="purchase.event.image" :src="purchase.event.image" alt="" loading="lazy" decoding="async" />
                        </div>

                        <div class="ticket-stub" aria-hidden="true">
                            <span class="ticket-notch ticket-notch--top" />
                            <span class="ticket-folio">#{{ purchase.folio }}</span>
                            <span class="ticket-notch ticket-notch--bottom" />
                        </div>

                        <div class="ticket-info">
                            <h2 class="ticket-title">{{ purchase.event.name }}</h2>
                            <p v-if="transferNote(purchase)" class="transfer-note">{{ transferNote(purchase) }}</p>

                            <div class="ticket-detail">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                                <p>
                                    <strong>Fecha del evento</strong>
                                    <span>{{ fullDate(purchase.event.iso) || purchase.event.date || "--" }}</span>
                                    <span v-if="purchase.event.address || purchase.event.venue" class="ticket-muted">Lugar: {{ purchase.event.address || purchase.event.venue }}</span>
                                </p>
                            </div>

                            <div class="ticket-detail">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path :d="SEAT_ICON" /></svg>
                                <p>
                                    <span><strong>Zona:</strong> {{ zone(purchase) }}</span>
                                    <span class="ticket-seats"><strong>Asientos:</strong> {{ seats(purchase) }}</span>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="ticket-actions">
                        <button
                            type="button"
                            class="ticket-btn ticket-btn--secondary"
                            :aria-expanded="opened.has(purchase.code)"
                            :aria-controls="`details-${purchase.code}`"
                            @click="toggle(purchase.code)"
                        >
                            Detalles compra
                            <svg class="ticket-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                        </button>
                        <a
                            v-if="purchase.action.url"
                            :href="purchase.action.url"
                            class="ticket-btn ticket-btn--primary"
                            :target="opensTab(purchase) ? '_blank' : undefined"
                            rel="noopener"
                        >
                            {{ actionLabel(purchase, true) }}
                        </a>
                        <span v-else class="ticket-btn ticket-btn--disabled">{{ purchase.action.label }}</span>
                        <Link v-if="purchase.participants" :href="purchase.participants.url" class="ticket-btn ticket-btn--edit">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="m17 11 2 2 4-4" /></svg>
                            <span>Editar participantes <small>hasta el {{ purchase.participants.until }}</small></span>
                        </Link>
                    </div>

                    <dl v-show="opened.has(purchase.code)" :id="`details-${purchase.code}`" class="ticket-drawer">
                        <div>
                            <dt>Número de compra</dt>
                            <dd>#{{ purchase.folio }}</dd>
                        </div>
                        <div>
                            <dt>Fecha de compra</dt>
                            <dd>{{ longDate(purchase.purchasedAt) }}</dd>
                        </div>
                        <div>
                            <dt>Boletos</dt>
                            <dd>{{ purchase.tickets }}</dd>
                        </div>
                        <div>
                            <dt>Total pagado</dt>
                            <dd>{{ paid(purchase) }}</dd>
                        </div>
                    </dl>
                </article>
            </li>
        </ul>

        <div v-else class="empty">
            <p class="empty-title">{{ purchases.length ? "No hay compras en esta lista" : "Aún no tienes compras" }}</p>
            <p class="empty-text">Cuando compres boletos los verás aquí con su boleto digital.</p>
            <Link href="/" class="empty-cta">Ver eventos</Link>
        </div>
    </ProfileShell>
</template>

<script setup>
import { computed, reactive, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import ProfileShell from "@/components/profile/ProfileShell.vue";
import { money } from "@/components/checkout/api.js";

const props = defineProps({
    purchases: { type: Array, default: () => [] },
});

const SEAT_ICON =
    "M4 18v3h3v-3h10v3h3v-3c1.1 0 2-.9 2-2V9c0-1.1-.9-2-2-2V5c0-1.66-1.34-3-3-3H7C5.34 2 4 3.34 4 5v2c-1.1 0-2 .9-2 2v7c0 1.1.9 2 2 2zM6 5c0-.55.45-1 1-1h10c.55 0 1 .45 1 1v2H6V5zm-2 4h16v7H4V9z";
const SHORT_MONTHS = ["ENE", "FEB", "MAR", "ABR", "MAY", "JUN", "JUL", "AGO", "SEP", "OCT", "NOV", "DIC"];
const MONTHS = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto", "septiembre", "octubre", "noviembre", "diciembre"];
const DAYS = ["Domingo", "Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado"];
const ACTIVE = ["ticket", "pdf", "bond"];

const filters = [
    { value: "upcoming", label: "Próximos" },
    { value: "past", label: "Anteriores" },
    { value: "all", label: "Todas" },
];

const filter = ref(props.purchases.some(isActive) ? "upcoming" : "all");
const opened = reactive(new Set());

function isActive(purchase) {
    return ACTIVE.includes(purchase.action.type);
}

function matches(purchase, value) {
    if (value === "upcoming") return isActive(purchase);
    if (value === "past") return !isActive(purchase);
    return true;
}

const visible = computed(() => props.purchases.filter((purchase) => matches(purchase, filter.value)));

function count(value) {
    return props.purchases.filter((purchase) => matches(purchase, value)).length;
}

function toggle(code) {
    if (opened.has(code)) opened.delete(code);
    else opened.add(code);
}

function opensTab(purchase) {
    return purchase.action.type === "ticket" || purchase.action.type === "bond";
}

function actionLabel(purchase, short = false) {
    if (purchase.action.type === "ticket") return short ? "Boleto digital" : "Ver boleto digital";
    return purchase.action.label;
}

function place(purchase) {
    return [purchase.event.address || purchase.event.venue, purchase.event.city].filter(Boolean).join(", ");
}

function transferNote(purchase) {
    if (purchase.receivedFrom) return `Recibida de ${purchase.receivedFrom}`;
    if (!purchase.transferredTickets) return "";
    if (!purchase.tickets) return "Transferida";
    return `${purchase.transferredTickets} ${purchase.transferredTickets === 1 ? "boleto transferido" : "boletos transferidos"}`;
}

function paid(purchase) {
    return purchase.receivedFrom ? "Recibida" : money(purchase.total);
}

function zone(purchase) {
    return purchase.localities.length ? purchase.localities.join(", ") : "General";
}

function seats(purchase) {
    if (purchase.seats.length) return purchase.seats.join(", ");
    return purchase.tickets ? `${purchase.tickets} ${purchase.tickets === 1 ? "boleto" : "boletos"}` : "--";
}

function parse(iso) {
    const date = iso ? new Date(String(iso).replace(" ", "T")) : null;
    return date && !Number.isNaN(date.getTime()) ? date : null;
}

const time = (date) => `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`;

function shortDate(iso) {
    const date = parse(iso);
    return date ? `${String(date.getDate()).padStart(2, "0")} ${SHORT_MONTHS[date.getMonth()]} - ${time(date)} hrs` : "";
}

function fullDate(iso) {
    const date = parse(iso);
    return date ? `${DAYS[date.getDay()]}, ${date.getDate()} de ${MONTHS[date.getMonth()]} - ${time(date)} hrs.` : "";
}

function longDate(iso) {
    const date = parse(iso);
    return date ? date.toLocaleDateString("es-MX", { day: "numeric", month: "short", year: "numeric" }) : "—";
}
</script>

<style scoped>
.purchases {
    --paper: #15151f;
    --paper-soft: #1c1c29;
    --paper-line: rgba(255, 255, 255, 0.1);
    --ink: #f0f0f8;
    --ink-2: #d2d2e4;
    --ink-3: #ababc6;
    --ink-4: #8c8caa;
    --ink-5: #7d7d9d;
    --green: var(--color-brand);
    --green-dark: #6fdcb6;
    --on-green: #06291d;
}

.filters {
    display: flex;
    gap: 8px;
    margin-bottom: var(--space-5);
    overflow-x: auto;
    scrollbar-width: none;
}

.filter {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
    padding: 8px 14px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-full);
    background: transparent;
    color: var(--color-text-secondary);
    font: inherit;
    font-size: var(--text-sm);
    font-weight: 700;
    cursor: pointer;
}

.filter.is-active {
    border-color: var(--color-brand);
    color: var(--color-text-primary);
}

.filter-count {
    min-width: 22px;
    padding: 1px 7px;
    border-radius: var(--radius-full);
    background: var(--color-surface-2);
    font-size: 11px;
    font-variant-numeric: tabular-nums;
}

.purchases-item {
    min-width: 0;
}

.purchases {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
    gap: 24px;
    list-style: none;
}

/* ===== Escritorio: tarjeta ===== */

.card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    height: 100%;
    min-height: 240px;
    padding: 20px;
    border: 1px solid var(--paper-line);
    border-radius: 12px;
    background: linear-gradient(180deg, #191925 0%, var(--paper) 100%);
    color: var(--ink);
    box-shadow: 0 8px 24px -12px rgba(0, 0, 0, 0.6);
    transition:
        transform 0.2s ease,
        box-shadow 0.2s ease;
}

.card:hover {
    transform: translateY(-2px);
    border-color: rgba(78, 203, 160, 0.45);
    box-shadow:
        0 16px 30px -12px rgba(0, 0, 0, 0.7),
        0 0 0 1px rgba(78, 203, 160, 0.25);
}

.card-tag {
    color: var(--ink-5);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

.card-title {
    display: -webkit-box;
    min-height: 2.6em;
    margin: 2px 0 6px;
    overflow: hidden;
    color: var(--ink);
    font-size: 16px;
    font-weight: 800;
    line-height: 1.3;
    text-transform: uppercase;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
}

.card-folio,
.card-place {
    color: var(--ink-3);
    font-size: 12px;
}

.card-folio strong {
    color: var(--ink);
    font-variant-numeric: tabular-nums;
}

.card-place {
    margin-top: 2px;
    overflow: hidden;
    color: var(--ink-4);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.card-details {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin: 16px 0;
}

.card-detail {
    display: flex;
    flex-direction: column;
    min-width: 0;
    color: var(--ink-3);
    font-size: 12px;
    line-height: 1.3;
}

.card-detail svg {
    margin-bottom: 4px;
    color: var(--ink-4);
}

.card-detail dt {
    margin-bottom: 2px;
    color: var(--ink-2);
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.02em;
    text-transform: uppercase;
}

.card-detail dd {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.card-foot {
    display: grid;
    grid-template-columns: auto auto 1fr;
    align-items: center;
    gap: 16px;
    padding-top: 12px;
    border-top: 1px dashed var(--paper-line);
}

.card-meta {
    display: flex;
    flex-direction: column;
    color: var(--ink-4);
    font-size: 10.5px;
    line-height: 1.3;
}

.card-meta strong {
    color: var(--ink);
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.card-action {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 4px;
    justify-self: end;
    color: var(--green);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.02em;
    text-align: right;
    text-transform: uppercase;
    transition: color 0.2s ease;
}

.card-action:hover {
    color: var(--green-dark);
}

.card-action:hover svg {
    transform: translateX(2px);
}

.card-action svg {
    flex-shrink: 0;
    transition: transform 0.2s ease;
}

.card-action.is-disabled {
    color: var(--ink-5);
    cursor: default;
}

.card.is-muted .card-title,
.ticket.is-muted .ticket-title {
    color: var(--ink-3);
}

/* ===== Móvil: boleto ===== */

.ticket {
    display: none;
    overflow: hidden;
    border: 1px solid var(--paper-line);
    border-radius: 16px;
    background: var(--paper);
    color: var(--ink);
    box-shadow: 0 8px 24px -12px rgba(0, 0, 0, 0.6);
}

.ticket-main {
    display: flex;
    align-items: stretch;
    min-height: 150px;
}

.ticket-poster {
    flex-shrink: 0;
    width: 92px;
    background: linear-gradient(160deg, #0e4d4a, #12121a);
}

.ticket-poster img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.ticket.is-muted .ticket-poster img {
    filter: grayscale(0.8);
}

.ticket-stub {
    position: relative;
    flex-shrink: 0;
    width: 22px;
    background:
        repeating-linear-gradient(to bottom, rgba(255, 255, 255, 0.2) 0 5px, transparent 5px 9px) center / 1px 100% no-repeat,
        var(--paper);
}

.ticket-notch {
    position: absolute;
    left: 50%;
    width: 20px;
    height: 20px;
    margin-left: -10px;
    border-radius: 50%;
    background: var(--color-bg);
}

.ticket-notch--top {
    top: -11px;
    box-shadow: inset 0 -1px 0 var(--paper-line);
}

.ticket-notch--bottom {
    bottom: -11px;
    box-shadow: inset 0 1px 0 var(--paper-line);
}

.ticket-folio {
    position: absolute;
    top: 50%;
    left: 50%;
    padding: 2px 4px;
    background: var(--paper);
    color: var(--ink-5);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.08em;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
    transform: translate(-50%, -50%) rotate(-90deg);
}

.ticket-info {
    flex: 1;
    min-width: 0;
    padding: 14px 14px 10px 6px;
}

.ticket-title {
    display: -webkit-box;
    margin-bottom: 10px;
    overflow: hidden;
    color: var(--ink);
    font-size: 15px;
    font-weight: 800;
    line-height: 1.2;
    text-transform: uppercase;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
}

.ticket-detail {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 8px;
    color: var(--ink-3);
    font-size: 12px;
    line-height: 1.35;
}

.ticket-detail svg {
    flex-shrink: 0;
    margin-top: 2px;
    color: var(--ink-4);
}

.ticket-detail p {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.ticket-detail strong {
    color: var(--ink-2);
}

.ticket-muted {
    color: var(--ink-4);
}

.ticket-seats {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ticket-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    padding: 0 12px 12px;
}

.ticket-btn {
    display: inline-flex;
    min-width: 0;
    overflow-wrap: anywhere;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 42px;
    padding: 6px 10px;
    border-radius: 8px;
    font: inherit;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.02em;
    line-height: 1.15;
    text-align: center;
    text-transform: uppercase;
    cursor: pointer;
}

.ticket-btn--secondary {
    border: 1px solid var(--paper-line);
    background: var(--paper-soft);
    color: var(--ink-2);
}

.ticket-btn--primary {
    border: none;
    background: var(--green);
    color: var(--on-green);
}

.ticket-btn--primary:active {
    background: var(--green-dark);
}

.ticket-btn--disabled {
    border: 1px solid var(--paper-line);
    background: transparent;
    color: var(--ink-4);
    cursor: default;
}

.card-edit {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    padding: 10px 12px;
    border: 1px solid rgba(78, 203, 160, 0.4);
    border-radius: 8px;
    background: rgba(78, 203, 160, 0.08);
    color: var(--green);
    font-size: 12px;
    font-weight: 800;
    transition:
        background 0.2s ease,
        border-color 0.2s ease;
}

.card-edit:hover {
    border-color: var(--green);
    background: rgba(78, 203, 160, 0.16);
}

.card-edit svg {
    flex-shrink: 0;
}

.card-edit-label {
    letter-spacing: 0.02em;
    text-transform: uppercase;
}

.card-edit-until {
    margin-left: auto;
    color: var(--ink-3);
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.ticket-btn--edit {
    grid-column: 1 / -1;
    border: 1px solid rgba(78, 203, 160, 0.45);
    background: rgba(78, 203, 160, 0.08);
    color: var(--green);
}

.ticket-btn--edit small {
    display: block;
    color: var(--ink-3);
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
}

.ticket-chevron {
    flex-shrink: 0;
    transition: transform 0.2s ease;
}

.ticket-btn[aria-expanded="true"] .ticket-chevron {
    transform: rotate(180deg);
}

.ticket-drawer {
    display: grid;
    gap: 6px;
    padding: 12px 15px;
    border-top: 1px dashed var(--paper-line);
    background: var(--paper-soft);
    color: var(--ink-3);
    font-size: 12px;
}

.ticket-drawer div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}

.ticket-drawer dt {
    font-weight: 700;
}

.ticket-drawer dd {
    color: var(--ink);
    font-variant-numeric: tabular-nums;
    text-align: right;
}

.filter:focus-visible,
.card-action:focus-visible,
.card-edit:focus-visible,
.ticket-btn:focus-visible,
.empty-cta:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

@media (max-width: 767px) {
    .purchases {
        grid-template-columns: minmax(0, 1fr);
        gap: 18px;
    }

    .card {
        display: none;
    }

    .ticket {
        display: block;
    }
}

@media (max-width: 360px) {
    .ticket-poster {
        width: 76px;
    }

    .ticket-btn {
        font-size: 11px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .card,
    .card-action svg,
    .ticket-chevron {
        transition: none;
    }

    .card:hover {
        transform: none;
    }
}

/* ===== Sin compras ===== */

.empty {
    display: grid;
    justify-items: center;
    gap: 8px;
    padding: var(--space-12) var(--space-6);
    border: 1px dashed var(--color-border-strong);
    border-radius: var(--radius-xl);
    text-align: center;
}

.empty-title {
    font-size: var(--text-lg);
    font-weight: 800;
}

.empty-text {
    margin-bottom: 8px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
}

.empty-cta {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: var(--radius-md);
    background: var(--color-brand);
    color: #06291d;
    font-size: var(--text-sm);
    font-weight: 800;
}
.transfer-note {
    margin-top: 4px;
    color: var(--color-brand);
    font-size: var(--text-sm);
    font-weight: 700;
}
</style>
