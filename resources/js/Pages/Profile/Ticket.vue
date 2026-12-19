<template>
    <Head :title="`Boletos · ${event.name}`" />

    <div class="page-layout">
        <main id="main-content" class="container pass-page">
            <div ref="track" class="pass-track" tabindex="0" aria-label="Boletos de la compra" @scroll.passive="onScroll" @keydown="onKey">
                <article
                    v-for="(ticket, index) in tickets"
                    :key="`${ticket.kind}-${ticket.id}-${index}`"
                    class="pass"
                    :class="{ 'is-scanned': scanned.has(ticket.id) && ticket.kind === 'ticket', 'is-courtesy': ticket.courtesy, 'is-transferred': ticket.transferred, 'pass--race': event.isRace }"
                    :aria-label="`Boleto ${index + 1} de ${tickets.length}`"
                >
                    <RacePass
                        v-if="event.isRace"
                        :event="event"
                        :purchase="purchase"
                        :ticket="ticket"
                        :qr-src="ticket.qr"
                        :scanned="scanned.has(ticket.id) && ticket.kind === 'ticket'"
                    />
                    <template v-else>
                        <header class="pass-hero">
                            <img v-if="event.image" :src="event.image" alt="" />
                            <div class="pass-hero-text">
                                <span v-if="ticket.courtesy" class="pass-chip">Cortesía</span>
                                <h1 class="pass-event">{{ event.name }}</h1>
                            </div>
                        </header>

                        <dl class="pass-when" :class="{ 'has-transfer': canShare }">
                            <div>
                                <dt>Fecha</dt>
                                <dd>{{ event.date || "—" }}</dd>
                            </div>
                            <div>
                                <dt>Hora</dt>
                                <dd>{{ event.time ? `${event.time} h` : "—" }}</dd>
                            </div>
                            <div v-if="canShare" class="pass-when-action">
                                <button type="button" class="pass-transfer-inline" @click="transferOpen = true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3l4 4-4 4M21 7H8M7 21l-4-4 4-4M3 17h13" /></svg>
                                    Traspasar boletos
                                </button>
                            </div>
                            <div class="pass-when-wide">
                                <dt>Lugar</dt>
                                <dd>{{ event.place || [event.venue, event.city].filter(Boolean).join(", ") || "—" }}</dd>
                            </div>
                        </dl>

                        <div class="pass-zone">
                            <div>
                                <span class="pass-caption">{{ ticket.kind === "parking" ? "Pase" : "Zona" }}</span>
                                <strong class="pass-zone-name">{{ ticket.locality || "General" }}</strong>
                                <span v-if="ticket.special" class="pass-special">{{ ticket.special }}</span>
                            </div>
                            <div v-if="ticket.seat" class="pass-seat">
                                <span class="pass-caption">Asiento</span>
                                <strong>{{ ticket.seat }}</strong>
                            </div>
                        </div>

                        <div v-if="ticket.runner" class="pass-runner">
                            <span class="pass-bib">#{{ ticket.runner.number ?? "—" }}</span>
                            <div>
                                <span class="pass-caption">Corredor</span>
                                <strong>{{ ticket.runner.name }}</strong>
                            </div>
                        </div>

                        <div class="pass-cut" aria-hidden="true" />

                        <div class="pass-code">
                            <template v-if="ticket.transferred">
                                <div class="pass-done pass-done--transferred" role="status">
                                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8" /></svg>
                                    <strong>{{ transfer?.transferredTo?.[ticket.id] ? `Transferido a ${transfer.transferredTo[ticket.id]}` : "Boleto transferido" }}</strong>
                                    <span>Este boleto ya no es válido para entrar.</span>
                                </div>
                            </template>
                            <template v-else-if="scanned.has(ticket.id) && ticket.kind === 'ticket'">
                                <div class="pass-done" role="status">
                                    <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
                                    <strong>Boleto ya ingresado</strong>
                                    <span>Este código ya se usó en la entrada.</span>
                                </div>
                            </template>
                            <template v-else-if="ticket.id">
                                <div class="pass-qr">
                                    <img :src="ticket.qr" :alt="`Código de acceso del boleto ${ticket.id}`" width="180" height="180" />
                                </div>
                                <p class="pass-id">{{ ticket.id }}</p>
                            </template>
                        </div>
                    </template>

                    <aside v-if="sponsors.length" class="pass-sponsors" aria-label="Patrocinadores">
                        <div class="pass-sponsors-logos">
                            <component
                                :is="sponsor.url ? 'a' : 'span'"
                                v-for="sponsor in sponsors"
                                :key="sponsor.name"
                                :href="sponsor.url || undefined"
                                :target="sponsor.url ? '_blank' : undefined"
                                :rel="sponsor.url ? 'noopener sponsored' : undefined"
                                class="pass-sponsor"
                            >
                                <img :src="sponsor.image" :alt="sponsor.name" loading="lazy" decoding="async" />
                            </component>
                        </div>
                    </aside>

                    <footer class="pass-foot">
                        <span>Folio {{ purchase.folio }}</span>
                        <span v-if="purchase.holder">{{ purchase.holder }}</span>
                    </footer>
                </article>
            </div>

            <div v-if="tickets.length > 1" class="pass-dots" role="tablist" aria-label="Elegir boleto">
                <button
                    v-for="(ticket, index) in tickets"
                    :key="index"
                    type="button"
                    role="tab"
                    class="pass-dot"
                    :class="{ 'is-active': index === current }"
                    :aria-selected="index === current"
                    :aria-label="`Ver boleto ${index + 1}`"
                    @click="goTo(index)"
                />
            </div>

            <div v-if="walletLinks.length" class="pass-wallets">
                <a v-for="link in walletLinks" :key="link.key" :href="link.url" class="pass-wallet" :class="`pass-wallet--${link.key}`">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="2.5" y="5" width="19" height="15" rx="3" fill="currentColor" opacity="0.25" />
                        <path d="M2.5 9.5h19" stroke="currentColor" stroke-width="2" />
                        <rect x="2.5" y="5" width="19" height="15" rx="3" stroke="currentColor" stroke-width="2" />
                        <circle cx="16.5" cy="14.5" r="1.6" fill="currentColor" />
                    </svg>
                    <span>
                        <small>Agregar a</small>
                        {{ link.label }}
                    </span>
                </a>
            </div>
        </main>

        <p v-if="notice" class="pass-notice" :class="{ 'is-error': notice.error }" role="status">{{ notice.text }}</p>

        <button v-if="canShare" type="button" class="pass-transfer" :class="{ 'pass-transfer--stacked': event.isRace }" :aria-label="transfer.pending.length ? `Transferir boletos (${transfer.pending.length} pendientes)` : 'Transferir boletos'" title="Transferir boletos" @click="transferOpen = true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3l4 4-4 4M21 7H8M7 21l-4-4 4-4M3 17h13" /></svg>
            <span v-if="transfer.pending.length" class="pass-transfer-badge" aria-hidden="true">{{ transfer.pending.length }}</span>
        </button>

        <TransferTicketsDialog
            v-if="transfer"
            :open="transferOpen"
            :purchase-code="purchase.code"
            :tickets="tickets"
            :transferable="transfer.transferable"
            :pending="transfer.pending"
            :whatsapp="transfer.whatsapp"
            @close="transferOpen = false"
        />

        <button v-if="event.isRace" type="button" class="pass-share" aria-label="Compartir boleto por WhatsApp" @click="share">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.2-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.1-.3-.2-.6-.3zM12 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4c-1-1.6-1.5-3.4-1.5-5.2C2.2 6.6 6.6 2.2 12 2.2c2.6 0 5.1 1 6.9 2.9 1.8 1.8 2.9 4.3 2.9 6.9 0 5.4-4.4 9.8-9.8 9.8zM20.3 3.7C18.1 1.5 15.1.2 12 .2 5.5.2.2 5.5.2 12c0 2.1.5 4.1 1.6 5.9L.1 23.8l6.1-1.6c1.7.9 3.7 1.4 5.7 1.4 6.5 0 11.8-5.3 11.8-11.8 0-3.2-1.2-6.1-3.4-8.1z" /></svg>
        </button>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import { getJson } from "@/components/checkout/api.js";
import RacePass from "@/components/profile/RacePass.vue";
import TransferTicketsDialog from "@/components/profile/TransferTicketsDialog.vue";

const props = defineProps({
    event: { type: Object, required: true },
    purchase: { type: Object, required: true },
    tickets: { type: Array, default: () => [] },
    sponsors: { type: Array, default: () => [] },
    owner: { type: Boolean, default: false },
    scanPollSeconds: { type: Number, default: 35 },
    wallet: { type: Object, default: () => ({ apple: null, google: null }) },
    transfer: { type: Object, default: null },
});

const page = usePage();
const transferOpen = ref(false);
const notice = ref(null);
let noticeTimer;

const canShare = computed(() => props.owner && props.transfer && (props.transfer.transferable.length > 0 || props.transfer.pending.length > 0));

watch(
    () => [page.props.flash?.success, page.props.flash?.error, page.props.errors?.traspaso],
    ([success, error, transferError]) => {
        const text = transferError || error || success;
        if (!text) return;
        notice.value = { text, error: Boolean(transferError || error) };
        window.clearTimeout(noticeTimer);
        noticeTimer = window.setTimeout(() => (notice.value = null), 6000);
    },
    { immediate: true },
);

const platform = mobilePlatform();

const walletLinks = computed(() =>
    [
        platform === "ios" && props.wallet.apple && { key: "apple", label: "Apple Wallet", url: props.wallet.apple },
        platform && props.wallet.google && { key: "google", label: "Google Wallet", url: props.wallet.google },
    ].filter(Boolean),
);

function mobilePlatform() {
    const agent = navigator.userAgent;

    if (/iPhone|iPod|iPad/.test(agent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1)) return "ios";
    if (/Android/i.test(agent)) return "android";
    return null;
}

const track = ref(null);
const current = ref(0);
const scanned = ref(new Set(props.tickets.filter((ticket) => ticket.scanned && ticket.kind === "ticket").map((ticket) => ticket.id)));

let scanTimer;

async function pollScans() {
    const { ok, data } = await getJson(route("ticket.scans", props.purchase.code));
    if (ok && Array.isArray(data?.scanned)) scanned.value = new Set(data.scanned);
}

function onScroll() {
    const el = track.value;
    if (!el?.firstElementChild) return;
    const width = el.firstElementChild.getBoundingClientRect().width + 16;
    current.value = Math.min(props.tickets.length - 1, Math.max(0, Math.round(el.scrollLeft / width)));
}

function goTo(index) {
    const card = track.value?.children[index];
    card?.scrollIntoView({ behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", inline: "center", block: "nearest" });
}

function onKey(event) {
    if (event.key === "ArrowRight") goTo(Math.min(current.value + 1, props.tickets.length - 1));
    if (event.key === "ArrowLeft") goTo(Math.max(current.value - 1, 0));
}

function share() {
    const url = route("ticket.shared", props.purchase.code);
    const text = `🏃 ¡Aquí está mi boleto digital para la carrera ${props.event.name}!\n\nPuedes verlo en este enlace:\n🔗 ${url}`;
    const whatsapp = () => window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, "_blank", "noopener");

    if (platform && navigator.share) {
        navigator.share({ title: `${props.event.name} - Boleto de carrera`, text, url }).catch((error) => {
            if (error?.name !== "AbortError") whatsapp();
        });
        return;
    }

    whatsapp();
}

function onVisible() {
    if (!document.hidden) {
        pollScans();
    }
}

onMounted(() => {
    scanTimer = window.setInterval(() => !document.hidden && pollScans(), props.scanPollSeconds * 1000);
    document.addEventListener("visibilitychange", onVisible);
});

onUnmounted(() => {
    window.clearInterval(scanTimer);
    document.removeEventListener("visibilitychange", onVisible);
});
</script>

<style scoped>
.page-layout {
    display: flex;
    flex-direction: column;
    height: 100dvh;
}

.pass-page {
    display: flex;
    flex: 1;
    flex-direction: column;
    width: 100%;
    min-height: 0;
    padding-block: 12px;
}

.pass-track {
    display: flex;
    flex: 1;
    min-height: 0;
    gap: 16px;
    padding: 4px max(0px, calc(50% - 200px)) 12px;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
}

.pass-track::-webkit-scrollbar {
    display: none;
}

.pass-track:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 4px;
    border-radius: var(--radius-xl);
}

.pass {
    --cut: 14px;
    position: relative;
    display: flex;
    flex: 0 0 min(400px, 100%);
    flex-direction: column;
    align-self: center;
    height: 100%;
    max-height: 900px;
    overflow: hidden auto;
    scrollbar-width: none;
    border-radius: var(--radius-xl);
    background: #ffffff;
    box-shadow: 0 24px 48px -16px rgba(0, 0, 0, 0.7);
    color: #111827;
    scroll-snap-align: center;
}

.pass::-webkit-scrollbar {
    display: none;
}

.pass > * {
    flex: none;
}

.pass-hero {
    position: relative;
    height: clamp(96px, 22dvh, 225px);
    background: linear-gradient(135deg, #0e4d4a, #12121a);
}

.pass-hero img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.pass-hero::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(to bottom, rgba(0, 0, 0, 0) 40%, rgba(0, 0, 0, 0.85) 100%);
}

.pass-hero-text {
    position: absolute;
    inset-inline: 0;
    bottom: 0;
    z-index: 1;
    padding: 14px 18px;
}

.pass-event {
    color: #ffffff;
    font-size: var(--text-xl);
    font-weight: 800;
    line-height: 1.2;
    text-shadow: 0 1px 3px rgba(0, 0, 0, 0.6);
}

.pass-chip {
    display: inline-block;
    margin-bottom: 6px;
    padding: 2px 10px;
    border-radius: var(--radius-full);
    background: #c026d3;
    color: #ffffff;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.pass-when {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 16px;
    padding: 16px 18px 12px;
}

.pass-when.has-transfer {
    grid-template-columns: minmax(0, 1fr) minmax(0, auto) auto;
}

.pass-when-wide {
    grid-column: 1 / -1;
}

.pass-when-action {
    display: flex;
    align-items: center;
    justify-content: flex-end;
}

.pass-transfer-inline {
    display: inline-flex;
    align-items: center;
    gap: 6px;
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

.pass-transfer-inline:focus-visible {
    outline: 2px solid #25a87b;
    outline-offset: 2px;
}

.pass-when dt,
.pass-caption {
    display: block;
    color: #6b7280;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.pass-when dd {
    font-size: var(--text-sm);
    font-weight: 700;
}

.pass-zone {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
    margin: 0 18px;
    padding: 12px 14px;
    border-radius: var(--radius-md);
    background: #ecfdf5;
}

.pass-zone-name {
    display: block;
    color: #065f46;
    font-size: var(--text-lg);
    font-weight: 800;
    line-height: 1.2;
}

.pass-special {
    display: block;
    color: #047857;
    font-size: var(--text-xs);
    font-weight: 700;
}

.pass-seat {
    text-align: right;
}

.pass-seat strong {
    font-size: var(--text-2xl);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.pass-runner {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 10px 18px 0;
}

.pass-bib {
    padding: 6px 12px;
    border: 2px solid #111827;
    border-radius: var(--radius-sm);
    font-size: var(--text-xl);
    font-weight: 900;
    font-variant-numeric: tabular-nums;
}

.pass-cut {
    position: relative;
    height: var(--cut);
    margin: 14px 0 4px;
}

.pass-cut::before {
    content: "";
    position: absolute;
    top: 50%;
    left: calc(var(--cut) + 6px);
    right: calc(var(--cut) + 6px);
    border-top: 2px dashed #d1d5db;
}

.pass-cut::after {
    content: "";
    position: absolute;
    inset: 0 calc(var(--cut) * -1);
    background:
        radial-gradient(circle at left center, var(--color-bg) var(--cut), transparent calc(var(--cut) + 0.5px)),
        radial-gradient(circle at right center, var(--color-bg) var(--cut), transparent calc(var(--cut) + 0.5px));
}

.pass .pass-code {
    flex: 1 1 0;
}

.pass-code {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 190px;
    padding: 6px 18px 14px;
    container-type: size;
}

.pass-qr {
    padding: 10px;
    border: 1px solid #e5e7eb;
    border-radius: var(--radius-md);
}

.pass-qr img {
    display: block;
    width: max(110px, min(100cqw - 64px, 100cqh - 96px, 320px));
    height: max(110px, min(100cqw - 64px, 100cqh - 96px, 320px));
    image-rendering: pixelated;
}

.pass-id {
    color: #9ca3af;
    font-size: var(--text-xs);
    font-weight: 700;
    letter-spacing: 0.1em;
    font-variant-numeric: tabular-nums;
}

.pass-done {
    display: grid;
    justify-items: center;
    gap: 4px;
    padding: 30px 0;
    color: #059669;
    text-align: center;
}

.pass-done span {
    color: #6b7280;
    font-size: var(--text-sm);
}

.pass.is-scanned .pass-hero img {
    filter: grayscale(1);
}

.pass-sponsors {
    display: flex;
    justify-content: center;
    margin: 0 18px;
    padding: 10px 0 12px;
    border-top: 1px solid #f1f5f9;
}

.pass-sponsors-logos {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 8px 18px;
}

.pass-sponsor {
    display: flex;
    align-items: center;
    border-radius: var(--radius-sm);
}

.pass-sponsor img {
    display: block;
    width: auto;
    max-width: 140px;
    height: clamp(26px, 5dvh, 40px);
    object-fit: contain;
}

.pass-sponsor:focus-visible {
    outline: 2px solid #10b981;
    outline-offset: 3px;
}

.pass-foot {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 18px;
    background: #f9fafb;
    color: #6b7280;
    font-size: var(--text-xs);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.pass--race {
    --race-green: #25a87b;
    border: 1px solid #e2e8f0;
}

.pass-share {
    position: fixed;
    right: 20px;
    bottom: calc(24px + env(safe-area-inset-bottom));
    z-index: 50;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border: none;
    border-radius: 50%;
    background: #25a87b;
    box-shadow: 0 6px 20px rgba(37, 168, 123, 0.4);
    color: #ffffff;
    cursor: pointer;
    transition: transform var(--transition-fast);
}

.pass-share:hover {
    transform: scale(1.08);
}

.pass-share:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 3px;
}

.pass-dots {
    display: flex;
    justify-content: center;
    gap: 8px;
    margin-top: 4px;
}

.pass-dot {
    width: 8px;
    height: 8px;
    padding: 0;
    border: none;
    border-radius: var(--radius-full);
    background: var(--color-border-strong);
    cursor: pointer;
    transition:
        width var(--transition-fast),
        background var(--transition-fast);
}

.pass-dot.is-active {
    width: 24px;
    background: var(--color-brand);
}

.pass-wallets {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 10px;
    margin-top: 12px;
}

.pass-wallet {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 48px;
    padding: 6px 18px 6px 14px;
    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: 12px;
    background: #000000;
    color: #ffffff;
    font-size: var(--text-base);
    font-weight: 700;
    line-height: 1.1;
}

.pass-wallet small {
    display: block;
    font-size: 11px;
    font-weight: 500;
    opacity: 0.8;
}

.pass-wallet--google {
    background: #1f1f1f;
}

.pass-wallet:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

.pass-dot:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

@media (max-width: 767px) {
    .pass-page {
        padding-inline: 12px;
    }

    .pass-track {
        padding-inline: 0;
    }

    .pass {
        flex-basis: 100%;
    }
}
.pass.is-transferred .pass-hero,
.pass.is-transferred .pass-zone {
    opacity: 0.55;
}

.pass-done--transferred {
    color: #6b7280;
}

.pass-transfer {
    position: fixed;
    right: 20px;
    bottom: calc(24px + env(safe-area-inset-bottom));
    z-index: 50;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border: none;
    border-radius: 50%;
    background: #25a87b;
    box-shadow: 0 6px 20px rgba(37, 168, 123, 0.4);
    color: #ffffff;
    cursor: pointer;
    transition: transform var(--transition-fast);
}

.pass-transfer--stacked {
    bottom: calc(88px + env(safe-area-inset-bottom));
}

.pass-transfer:hover {
    transform: scale(1.06);
}

.pass-transfer:focus-visible {
    outline: 2px solid #ffffff;
    outline-offset: 3px;
}

.pass-transfer-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    display: grid;
    place-items: center;
    min-width: 22px;
    height: 22px;
    padding-inline: 6px;
    border-radius: 999px;
    background: #ffffff;
    color: #25a87b;
    font-size: var(--text-xs);
}

.pass-notice {
    position: fixed;
    top: calc(12px + env(safe-area-inset-top));
    left: 50%;
    z-index: 60;
    width: min(420px, calc(100% - 24px));
    padding: 12px 16px;
    border-radius: var(--radius-md);
    background: #065f46;
    color: #ffffff;
    font-weight: 600;
    text-align: center;
    transform: translateX(-50%);
}

.pass-notice.is-error {
    background: #991b1b;
}
</style>
