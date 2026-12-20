<template>
    <Teleport to="body">
        <div v-if="open" class="transfer-backdrop" @click.self="close">
            <section ref="panel" class="transfer-dialog" role="dialog" aria-modal="true" aria-labelledby="transfer-dialog-title" tabindex="-1" @keydown.esc="close">
                <template v-if="step === 'form'">
                    <header class="transfer-head">
                        <h2 id="transfer-dialog-title">Transferir boletos</h2>
                        <button type="button" class="transfer-close" aria-label="Cerrar" @click="close">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
                        </button>
                    </header>

                    <template v-if="choices.length">
                        <p class="transfer-help">Elige los boletos y a quién se los transfieres. Será enviado un enlace para aceptarlos.</p>
                        <p class="transfer-account-note">Quien recibe un boleto transferido debe tener cuenta en DeBoleto.</p>

                        <fieldset class="transfer-tickets">
                            <legend>Boletos</legend>
                            <label v-for="ticket in choices" :key="ticket.id" class="transfer-ticket">
                                <input v-model="form.boletos" type="checkbox" :value="ticket.id" />
                                <span>
                                    <strong>{{ ticket.locality || "General" }}</strong>
                                    <small>{{ ticket.seat ? `Asiento ${ticket.seat}` : `Folio ${ticket.id}` }}</small>
                                </span>
                            </label>
                        </fieldset>
                        <p v-if="form.errors.boletos" class="transfer-error" role="alert">{{ form.errors.boletos }}</p>

                        <div v-if="whatsapp" class="transfer-switch" role="radiogroup" aria-label="Enviar por">
                            <button type="button" role="radio" :aria-checked="mode === 'telefono'" :class="{ 'is-on': mode === 'telefono' }" @click="mode = 'telefono'">Teléfono</button>
                            <button type="button" role="radio" :aria-checked="mode === 'correo'" :class="{ 'is-on': mode === 'correo' }" @click="mode = 'correo'">Correo</button>
                        </div>

                        <label v-if="mode === 'telefono'" class="transfer-field">
                            <span>Teléfono de quien recibe (10 dígitos)</span>
                            <input v-model="form.telefono" type="tel" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="9931234567" />
                        </label>
                        <label v-else class="transfer-field">
                            <span>Correo de quien recibe</span>
                            <input v-model="form.correo" type="email" autocomplete="off" placeholder="nombre@correo.com" />
                        </label>
                        <p v-if="form.errors.telefono || form.errors.correo" class="transfer-error" role="alert">{{ form.errors.telefono || form.errors.correo }}</p>

                        <button type="button" class="transfer-primary" :disabled="!canContinue" @click="step = 'confirm'">Continuar</button>
                    </template>

                    <p v-else class="transfer-help">No tienes boletos para transferir en esta compra.</p>

                    <div v-if="pending.length" class="transfer-pending">
                        <h3>Esperando que acepten</h3>
                        <ul>
                            <li v-for="item in pending" :key="item.id">
                                <span>
                                    {{ item.tickets.length === 1 ? "1 boleto" : `${item.tickets.length} boletos` }} para {{ item.destination }}
                                    <small>Vence {{ when(item.expiresAt) }}</small>
                                </span>
                                <span class="transfer-item-actions">
                                    <button type="button" class="transfer-link transfer-link--resend" :disabled="busy === item.id" @click="resend(item.id)">Reenviar</button>
                                    <button type="button" class="transfer-link" :disabled="busy === item.id" @click="cancel(item.id)">Cancelar</button>
                                </span>
                            </li>
                        </ul>
                    </div>
                </template>

                <template v-else>
                    <h2 id="transfer-dialog-title">¿Transferir {{ form.boletos.length === 1 ? "1 boleto" : `${form.boletos.length} boletos` }}?</h2>
                    <p class="transfer-warning">Una vez que {{ destination }} acepte la transferencia, no podrás recuperar estos boletos.</p>
                    <p class="transfer-help">Hasta que los acepte siguen siendo tuyos y puedes cancelar la transferencia.</p>
                    <div class="transfer-actions">
                        <button type="button" class="transfer-secondary" :disabled="form.processing" @click="step = 'form'">Cancelar</button>
                        <button type="button" class="transfer-primary" :disabled="form.processing" @click="send">{{ form.processing ? "Transfiriendo…" : "Sí, transferir" }}</button>
                    </div>
                </template>
            </section>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, nextTick, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";

const props = defineProps({
    open: { type: Boolean, default: false },
    purchaseCode: { type: String, required: true },
    tickets: { type: Array, default: () => [] },
    transferable: { type: Array, default: () => [] },
    pending: { type: Array, default: () => [] },
    whatsapp: { type: Boolean, default: false },
});

const emit = defineEmits(["close"]);

const panel = ref(null);
const step = ref("form");
const mode = ref(props.whatsapp ? "telefono" : "correo");
const busy = ref(null);
const form = useForm({ boletos: [], telefono: "", correo: "" });

const choices = computed(() => props.tickets.filter((ticket) => ticket.kind === "ticket" && props.transferable.includes(ticket.id)));
const destination = computed(() => (mode.value === "telefono" ? form.telefono.trim() : form.correo.trim()));
const canContinue = computed(() => form.boletos.length > 0 && destination.value !== "");

watch(
    () => props.open,
    async (value) => {
        if (!value) return;
        step.value = "form";
        form.boletos = form.boletos.filter((id) => props.transferable.includes(id));
        await nextTick();
        panel.value?.focus();
    },
);

function close() {
    if (form.processing) return;
    emit("close");
}

function send() {
    form.transform((data) => ({
        boletos: data.boletos,
        telefono: mode.value === "telefono" ? data.telefono : null,
        correo: mode.value === "correo" ? data.correo : null,
    })).post(route("profile.transfers.store", props.purchaseCode), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            emit("close");
        },
        onError: () => {
            step.value = "form";
        },
    });
}

function cancel(id) {
    busy.value = id;
    router.post(route("profile.transfers.cancel", id), {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

function resend(id) {
    busy.value = id;
    router.post(route("profile.transfers.resend", id), {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

function when(iso) {
    return new Date(iso).toLocaleString("es-MX", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" });
}
</script>

<style scoped>
.transfer-backdrop {
    position: fixed;
    inset: 0;
    z-index: 100;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    background: rgba(0, 0, 0, 0.6);
}

.transfer-dialog {
    width: min(460px, 100%);
    max-height: 90dvh;
    overflow-y: auto;
    padding: 20px 20px calc(20px + env(safe-area-inset-bottom));
    border-radius: var(--radius-xl) var(--radius-xl) 0 0;
    background: #ffffff;
    color: #111827;
    outline: none;
}

@media (min-width: 640px) {
    .transfer-backdrop {
        align-items: center;
    }

    .transfer-dialog {
        border-radius: var(--radius-xl);
    }
}

.transfer-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.transfer-dialog h2,
.transfer-dialog h3 {
    color: #111827;
}

.transfer-dialog h2 {
    font-size: var(--text-xl);
    font-weight: 800;
}

.transfer-close {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border: none;
    border-radius: 50%;
    background: #f3f4f6;
    color: #374151;
    cursor: pointer;
}

.transfer-help {
    margin-top: 8px;
    color: #4b5563;
    font-size: var(--text-sm);
    line-height: 1.5;
}

.transfer-account-note {
    margin-top: 4px;
    color: #2563eb;
    font-size: var(--text-sm);
    font-weight: 600;
    line-height: 1.5;
}

.transfer-tickets {
    display: grid;
    gap: 8px;
    margin: 16px 0 0;
    padding: 0;
    border: none;
}

.transfer-tickets legend {
    margin-bottom: 8px;
    font-size: var(--text-sm);
    font-weight: 700;
}

.transfer-ticket {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border: 1px solid #e5e7eb;
    border-radius: var(--radius-md);
    cursor: pointer;
}

.transfer-ticket:has(input:checked) {
    border-color: #25a87b;
    background: #ecfdf5;
}

.transfer-ticket input {
    width: 18px;
    height: 18px;
    accent-color: #25a87b;
}

.transfer-ticket span {
    display: grid;
}

.transfer-ticket small {
    color: #6b7280;
}

.transfer-switch {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 4px;
    margin-top: 16px;
    padding: 4px;
    border-radius: var(--radius-md);
    background: #f3f4f6;
}

.transfer-switch button {
    padding: 8px;
    border: none;
    border-radius: calc(var(--radius-md) - 4px);
    background: transparent;
    color: #4b5563;
    font-weight: 700;
    cursor: pointer;
}

.transfer-switch button.is-on {
    background: #ffffff;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
    color: #111827;
}

.transfer-field {
    display: grid;
    gap: 6px;
    margin-top: 12px;
    font-size: var(--text-sm);
    font-weight: 600;
}

.transfer-field input {
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: var(--radius-md);
    color: #111827;
    font-size: var(--text-base);
}

.transfer-field input:focus-visible,
.transfer-dialog button:focus-visible {
    outline: 2px solid #25a87b;
    outline-offset: 2px;
}

.transfer-error {
    margin-top: 8px;
    color: #b91c1c;
    font-size: var(--text-sm);
    font-weight: 600;
}

.transfer-warning {
    margin-top: 12px;
    padding: 12px;
    border-left: 4px solid #f59e0b;
    border-radius: 6px;
    background: #fffbeb;
    color: #78350f;
    font-weight: 700;
    line-height: 1.5;
}

.transfer-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-top: 20px;
}

.transfer-primary,
.transfer-secondary {
    width: 100%;
    padding: 14px;
    border-radius: var(--radius-md);
    font-weight: 800;
    cursor: pointer;
}

.transfer-primary {
    margin-top: 16px;
    border: none;
    background: #25a87b;
    color: #ffffff;
}

.transfer-actions .transfer-primary {
    margin-top: 0;
}

.transfer-secondary {
    border: 1px solid #d1d5db;
    background: #ffffff;
    color: #111827;
}

.transfer-primary:disabled,
.transfer-secondary:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.transfer-pending {
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid #e5e7eb;
}

.transfer-pending h3 {
    font-size: var(--text-sm);
    font-weight: 700;
}

.transfer-pending ul {
    display: grid;
    gap: 8px;
    margin-top: 8px;
    padding: 0;
    list-style: none;
}

.transfer-pending li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    font-size: var(--text-sm);
}

.transfer-pending small {
    display: block;
    color: #6b7280;
}

.transfer-item-actions {
    display: flex;
    flex-shrink: 0;
    gap: 12px;
}

.transfer-link {
    border: none;
    background: none;
    color: #b91c1c;
    font-weight: 700;
    cursor: pointer;
}

.transfer-link--resend {
    color: #047857;
}
</style>
