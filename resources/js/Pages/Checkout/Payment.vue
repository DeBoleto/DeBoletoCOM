<template>
    <Head :title="`Pago · ${event.name}`" />

    <div class="page-layout">
        <SiteHeader />

        <main id="main-content">
            <div class="progress-bar">
                <div class="progress-inner">
                    <CheckoutSteps :current="1" class="progress-steps" />
                    <div class="hold-pill" :class="{ 'is-urgent': urgent }" role="timer" :aria-label="`Tus lugares están apartados: ${clock}`">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8" /><path d="M12 9v4l2 2M9 2h6" /></svg>
                        <span class="hold-pill-label">Tus lugares están apartados</span>
                        <strong class="hold-pill-clock">{{ clock }}</strong>
                    </div>
                </div>
            </div>

            <div class="pay-page">
                <aside class="brand-panel" aria-label="Resumen de tu compra">
                    <div>
                        <p class="panel-event">{{ event.name }}</p>
                        <p v-if="when" class="panel-meta panel-meta--first">{{ when }}</p>
                        <p v-if="event.venue" class="panel-meta">{{ event.venue }}<template v-if="event.city">, {{ event.city }}</template></p>
                    </div>

                    <ul class="seat-chips" aria-label="Tus boletos">
                        <li v-for="(line, index) in quote.lines" :key="`${line.label}-${index}`" class="seat-chip">
                            <span class="seat-chip-kicker">{{ line.locality }}</span>
                            <span class="seat-chip-label">{{ line.label }}</span>
                            <span class="seat-chip-price">
                                <template v-if="line.courtesy">Promoción · {{ money(0) }}</template>
                                <template v-else>{{ line.package || (line.type && line.type !== "Regular" ? line.type : "") }}<template v-if="line.package || (line.type && line.type !== 'Regular')"> · </template>{{ money(line.price) }}</template>
                            </span>
                        </li>
                    </ul>

                    <dl class="breakdown">
                        <div><dt>{{ ticketCountLabel }}</dt><dd>{{ money(quote.subtotal) }}</dd></div>
                        <div><dt>Cargo por servicio</dt><dd>{{ money(quote.service) }}</dd></div>
                        <div><dt>{{ quote.installments ? `Cargo ${quote.installments} meses sin intereses` : "Cargo por pago en línea" }}</dt><dd>{{ money(quote.payment) }}</dd></div>
                        <div v-if="quote.parking"><dt>{{ quote.parking.label }}</dt><dd>{{ money(quote.parking.amount) }}</dd></div>
                        <div><dt>Envío digital</dt><dd>{{ money(quote.delivery) }}</dd></div>
                        <div v-if="quote.defender > 0"><dt>Ticket Defender</dt><dd>{{ money(quote.defender) }}</dd></div>
                        <div v-if="quote.discount > 0" class="is-discount">
                            <dt>{{ quote.coupon ? `Código ${quote.coupon.code}` : "Descuento" }}</dt>
                            <dd>−{{ money(quote.discount) }}</dd>
                        </div>
                        <div class="breakdown-total">
                            <dt>Total a pagar</dt>
                            <dd>{{ money(quote.total) }}</dd>
                        </div>
                        <p v-if="quote.installments" class="breakdown-note">{{ quote.installments }} pagos de {{ money(quote.total / quote.installments) }}</p>
                    </dl>
                </aside>

                <form class="pay-card" novalidate @submit.prevent="pay">
                    <div class="pay-card-inner">
                        <div class="pay-heading">
                            <div>
                                <p class="pay-kicker">Paso 2 de 3: pago</p>
                                <h1>Completa tu compra</h1>
                            </div>
                            <Link :href="seatsUrl" class="back-link">Cambiar boletos</Link>
                        </div>

                        <p v-if="blocked" class="notice notice--error" role="alert">{{ blocked }}</p>
                        <p v-if="promotionText" class="notice notice--promo">Promoción {{ promotionText }} aplicada.</p>

                        <section class="step" aria-labelledby="step-method">
                            <h2 id="step-method" class="step-title"><span class="step-num" aria-hidden="true">1</span>¿Cómo quieres pagar?</h2>

                            <div class="options" role="radiogroup" aria-labelledby="step-method">
                                <label class="option" :class="{ 'is-active': method === 'card' }">
                                    <input v-model="method" type="radio" name="metodo" value="card" />
                                    <span>
                                        <strong>Tarjeta</strong>
                                        <span class="option-hint">Débito o crédito<template v-if="options.installments.length">, hasta {{ maxInstallments }} MSI</template></span>
                                    </span>
                                </label>
                                <label v-if="transferEnabled" class="option" :class="{ 'is-active': method === 'transfer' }">
                                    <input v-model="method" type="radio" name="metodo" value="transfer" />
                                    <span>
                                        <strong>Transferencia SPEI</strong>
                                        <span class="option-hint">Tienes {{ transferHours }} horas para pagar</span>
                                    </span>
                                </label>
                                <label v-if="stripeOn" class="option" :class="{ 'is-active': method === 'stripe' }">
                                    <input v-model="method" type="radio" name="metodo" value="stripe" />
                                    <span>
                                        <strong>Pagar con Stripe</strong>
                                        <span class="option-hint">Con tarjeta, en la página segura de Stripe</span>
                                    </span>
                                </label>
                            </div>

                            <template v-if="method === 'card'">
                                <div v-if="savedCards.length" class="saved-cards" role="radiogroup" aria-label="Tarjetas guardadas">
                                    <label v-for="saved in savedCards" :key="saved.id" class="saved-card" :class="{ 'is-active': cardChoice === saved.id }">
                                        <input v-model="cardChoice" type="radio" name="tarjeta" :value="saved.id" />
                                        <span class="brand-badge" :class="`brand-badge--${saved.brand}`">{{ brandShort(saved.brand) }}</span>
                                        <span class="saved-card-text">
                                            <strong>{{ brandName(saved.brand) }} terminación {{ saved.last4 }}</strong>
                                            <span>Vence {{ saved.expiration }}</span>
                                        </span>
                                    </label>
                                    <label class="saved-card" :class="{ 'is-active': cardChoice === 'new' }">
                                        <input v-model="cardChoice" type="radio" name="tarjeta" value="new" />
                                        <span class="brand-badge brand-badge--ghost" aria-hidden="true">+</span>
                                        <span class="saved-card-text"><strong>Usar otra tarjeta</strong></span>
                                    </label>
                                </div>

                                <div v-if="cardChoice === 'new'" class="card-fields">
                                    <div class="field field--full" :class="{ 'has-error': showError('number') }">
                                        <label for="card-number">Número de tarjeta</label>
                                        <div class="input-wrap">
                                            <input
                                                id="card-number"
                                                :value="card.number"
                                                inputmode="numeric"
                                                autocomplete="cc-number"
                                                maxlength="23"
                                                placeholder="0000 0000 0000 0000"
                                                required
                                                :aria-invalid="showError('number')"
                                                :aria-describedby="showError('number') ? 'card-number-error' : undefined"
                                                @input="formatCardNumber"
                                                @blur="touched.number = true"
                                            />
                                            <Transition name="pop">
                                                <span v-if="cardBrand" class="brand-badge brand-badge--inline" :class="`brand-badge--${cardBrand}`">{{ brandShort(cardBrand) }}</span>
                                            </Transition>
                                        </div>
                                        <p v-if="showError('number')" id="card-number-error" class="field-error">{{ fieldErrors.number }}</p>
                                    </div>
                                    <div class="field field--full" :class="{ 'has-error': showError('holder') }">
                                        <label for="card-holder">Nombre como aparece en la tarjeta</label>
                                        <input
                                            id="card-holder"
                                            v-model.trim="card.holder"
                                            autocomplete="cc-name"
                                            required
                                            :aria-invalid="showError('holder')"
                                            :aria-describedby="showError('holder') ? 'card-holder-error' : undefined"
                                            @blur="touched.holder = true"
                                        />
                                        <p v-if="showError('holder')" id="card-holder-error" class="field-error">{{ fieldErrors.holder }}</p>
                                    </div>
                                    <div class="field" :class="{ 'has-error': showError('expiration') }">
                                        <label for="card-exp">Vencimiento</label>
                                        <input
                                            id="card-exp"
                                            :value="card.expiration"
                                            inputmode="numeric"
                                            autocomplete="cc-exp"
                                            maxlength="5"
                                            placeholder="MM/AA"
                                            required
                                            :aria-invalid="showError('expiration')"
                                            :aria-describedby="showError('expiration') ? 'card-exp-error' : undefined"
                                            @input="formatExpiration"
                                            @blur="touched.expiration = true"
                                        />
                                        <p v-if="showError('expiration')" id="card-exp-error" class="field-error">{{ fieldErrors.expiration }}</p>
                                    </div>
                                    <div class="field" :class="{ 'has-error': showError('cvv') }">
                                        <label for="card-cvv">CVV</label>
                                        <input
                                            id="card-cvv"
                                            v-model="card.cvv"
                                            v-digits
                                            inputmode="numeric"
                                            autocomplete="cc-csc"
                                            maxlength="4"
                                            :placeholder="cardBrand === 'american_express' ? '4 dígitos' : '3 dígitos'"
                                            required
                                            :aria-invalid="showError('cvv')"
                                            :aria-describedby="showError('cvv') ? 'card-cvv-error' : undefined"
                                            @blur="touched.cvv = true"
                                        />
                                        <p v-if="showError('cvv')" id="card-cvv-error" class="field-error">{{ fieldErrors.cvv }}</p>
                                    </div>
                                    <label class="check field--full">
                                        <input v-model="saveCard" type="checkbox" />
                                        Guardar esta tarjeta para mis próximas compras
                                    </label>
                                </div>

                                <div v-else class="card-fields">
                                    <div class="field" :class="{ 'has-error': showError('cvv') }">
                                        <label for="saved-cvv">CVV de la tarjeta</label>
                                        <input
                                            id="saved-cvv"
                                            v-model="card.cvv"
                                            v-digits
                                            inputmode="numeric"
                                            autocomplete="cc-csc"
                                            maxlength="4"
                                            placeholder="123"
                                            required
                                            :aria-invalid="showError('cvv')"
                                            :aria-describedby="showError('cvv') ? 'saved-cvv-error' : undefined"
                                            @blur="touched.cvv = true"
                                        />
                                        <p v-if="showError('cvv')" id="saved-cvv-error" class="field-error">{{ fieldErrors.cvv }}</p>
                                    </div>
                                </div>

                                <div v-if="options.installments.length" class="plans" role="radiogroup" aria-label="Meses sin intereses">
                                    <label class="plan" :class="{ 'is-active': installments === null }">
                                        <input v-model="installments" type="radio" name="meses" :value="null" :disabled="quoting" />
                                        Un solo pago
                                    </label>
                                    <label v-for="plan in options.installments" :key="plan" class="plan" :class="{ 'is-active': installments === plan }">
                                        <input v-model="installments" type="radio" name="meses" :value="plan" :disabled="quoting" />
                                        {{ plan }} MSI<template v-if="quote.installments === plan"> de {{ money(quote.total / plan) }}</template>
                                    </label>
                                </div>
                            </template>

                            <ol v-else-if="method === 'stripe'" class="transfer-steps">
                                <li><span>1</span>Te llevamos a la página segura de Stripe con el monto exacto.</li>
                                <li><span>2</span>Captura tu tarjeta ahí; tu banco puede pedirte confirmar el pago.</li>
                                <li><span>3</span>Al confirmarse el pago regresas aquí y te enviamos tus boletos.</li>
                            </ol>

                            <ol v-else class="transfer-steps">
                                <li><span>1</span>Confirma y te mostramos una cuenta CLABE con el monto exacto.</li>
                                <li><span>2</span>Transfiere desde la app de tu banco en menos de {{ transferHours }} horas.</li>
                                <li><span>3</span>Al recibir tu pago te enviamos tus boletos. Si no llega a tiempo, los lugares se liberan.</li>
                            </ol>
                        </section>

                        <section class="step" aria-labelledby="step-delivery">
                            <h2 id="step-delivery" class="step-title"><span class="step-num" aria-hidden="true">2</span>¿Dónde te enviamos tus boletos?</h2>
                            <div class="options">
                                <div class="option option--static">
                                    <span>
                                        <strong>Correo</strong>
                                        <span class="option-hint">Siempre incluido</span>
                                    </span>
                                </div>
                                <label v-if="whatsappAvailable" class="option" :class="{ 'is-active': sendWhatsapp }">
                                    <input v-model="sendWhatsapp" type="checkbox" />
                                    <span>
                                        <strong>También por WhatsApp</strong>
                                        <span class="option-hint">{{ whatsappHint }}</span>
                                    </span>
                                </label>
                            </div>
                            <div v-if="whatsappAvailable && sendWhatsapp" class="field whatsapp-field" :class="{ 'has-error': showWhatsappError }">
                                <label for="whatsapp">Número de WhatsApp (10 dígitos)</label>
                                <input
                                    id="whatsapp"
                                    v-model="whatsappPhone"
                                    v-digits
                                    type="tel"
                                    inputmode="numeric"
                                    autocomplete="tel-national"
                                    maxlength="10"
                                    :aria-invalid="showWhatsappError"
                                    @blur="touched.whatsapp = true"
                                />
                                <p v-if="form.errors.whatsapp" class="field-error">{{ form.errors.whatsapp }}</p>
                                <p v-else-if="showWhatsappError" class="field-error">Escribe los 10 dígitos de tu número.</p>
                            </div>
                        </section>

                        <section class="step" aria-labelledby="step-review">
                            <h2 id="step-review" class="step-title"><span class="step-num" aria-hidden="true">3</span>Revisa y paga</h2>

                            <div>
                                <div class="coupon">
                                    <label class="field coupon-field">
                                        <span class="coupon-label">Código promocional (opcional)</span>
                                        <input
                                            v-model.trim="couponInput"
                                            placeholder="Escribe tu código"
                                            maxlength="40"
                                            autocomplete="off"
                                            :disabled="Boolean(quote.coupon)"
                                            @keydown.enter.prevent="quote.coupon || applyCoupon()"
                                        />
                                    </label>
                                    <button v-if="quote.coupon" type="button" class="coupon-btn" @click="removeCoupon">Quitar</button>
                                    <button v-else type="button" class="coupon-btn" :disabled="!couponInput || quoting" @click="applyCoupon">Aplicar</button>
                                </div>
                                <p v-if="couponError" class="field-error">{{ couponError }}</p>
                                <p v-else-if="quote.coupon" class="coupon-ok">{{ quote.coupon.description }}</p>
                            </div>

                            <label v-if="options.defender" class="option defender" :class="{ 'is-active': defender }">
                                <input v-model="defender" type="checkbox" :disabled="quoting" />
                                <span>
                                    <strong>Ticket Defender</strong>
                                    <span class="option-hint">
                                        Protege tu compra si no puedes asistir por una eventualidad cubierta.
                                        <a v-if="legal.defender" :href="legal.defender" target="_blank" rel="noopener" @click.stop>Ver qué cubre</a>
                                    </span>
                                </span>
                            </label>

                            <label class="check">
                                <input v-model="accepted" type="checkbox" />
                                <span>
                                    Acepto los
                                    <a v-if="legal.terms" :href="legal.terms" target="_blank" rel="noopener">términos y condiciones</a><template v-else>términos y condiciones</template>
                                    y la
                                    <a v-if="legal.privacy" :href="legal.privacy" target="_blank" rel="noopener">política de privacidad</a><template v-else>política de privacidad</template>.
                                </span>
                            </label>
                            <p v-if="form.errors.acepto" class="field-error">{{ form.errors.acepto }}</p>

                            <Transition name="pay-alert">
                                <div v-if="barError" :key="errorKey" class="pay-alert" role="alert">
                                    <svg class="pay-alert-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10" /><path d="M12 7v6M12 17h.01" /></svg>
                                    <p class="pay-alert-text">{{ barError }}</p>
                                    <button type="button" class="pay-alert-close" aria-label="Cerrar aviso" @click="dismissedError = barError">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </Transition>

                            <button type="submit" class="pay-btn" :disabled="!canPay" :aria-describedby="pendingReason ? 'pay-reason' : undefined">
                                <template v-if="paying">
                                    <span class="spinner" aria-hidden="true" />
                                    Procesando pago…
                                </template>
                                <template v-else>
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></svg>
                                    {{ payLabel }} {{ money(quote.total) }}
                                </template>
                            </button>
                            <p v-if="pendingReason" id="pay-reason" class="pay-reason">{{ pendingReason }}</p>
                            <button v-if="stripeOn && method === 'card'" type="button" class="stripe-switch" @click="method = 'stripe'">Pagar con Stripe</button>
                            <p v-if="method === 'card'" class="secure-note">Tu banco confirma el pago (3D Secure). DeBoleto no guarda el número de tu tarjeta.</p>
                            <p v-else-if="method === 'stripe'" class="secure-note">Stripe procesa el pago. DeBoleto no guarda el número de tu tarjeta.</p>
                        </section>
                    </div>
                </form>
            </div>
        </main>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import SiteHeader from "@/components/SiteHeader.vue";
import CheckoutSteps from "@/components/checkout/CheckoutSteps.vue";
import { money, postJson } from "@/components/checkout/api.js";
import { loadOpenPay, tokenizeCard } from "@/components/checkout/openpay.js";

const props = defineProps({
    event: { type: Object, required: true },
    function: { type: Object, required: true },
    quote: { type: Object, required: true },
    promotionText: { type: String, default: "" },
    options: { type: Object, required: true },
    savedCards: { type: Array, default: () => [] },
    openpay: { type: Object, required: true },
    heldUntil: { type: Number, required: true },
    transferEnabled: { type: Boolean, default: false },
    transferHours: { type: Number, default: 6 },
    stripeAvailable: { type: Boolean, default: false },
    notice: { type: String, default: null },
    whatsapp: { type: String, default: "" },
    whatsappAvailable: { type: Boolean, default: true },
    blocked: { type: String, default: null },
    legal: { type: Object, default: () => ({}) },
    seatsUrl: { type: String, required: true },
});

const page = usePage();
const when = computed(() => [props.function.date, props.function.time].filter(Boolean).join(", "));

const quote = ref(props.quote);
const method = ref("card");
const stripeOn = ref(props.stripeAvailable);
const payLabel = computed(() => ({ transfer: "Generar ficha SPEI", stripe: "Pagar con Stripe" })[method.value] ?? "Pagar");
const cardChoice = ref(props.savedCards[0]?.id ?? "new");
const card = reactive({ holder: "", number: "", expiration: "", cvv: "" });
const touched = reactive({ holder: false, number: false, expiration: false, cvv: false, whatsapp: false });
const saveCard = ref(true);
const installments = ref(null);
const defender = ref(false);
const couponInput = ref("");
const couponCode = ref(null);
const couponError = ref("");
const quoting = ref(false);
const sendWhatsapp = ref(true);
const whatsappPhone = ref(props.whatsapp ?? "");
const accepted = ref(false);
const paying = ref(false);
const clientError = ref("");
const deviceSessionId = ref("");

const now = ref(Math.floor(Date.now() / 1000));
const remaining = computed(() => Math.max(0, props.heldUntil - now.value));
const urgent = computed(() => remaining.value > 0 && remaining.value <= 60);
const clock = computed(() => `${String(Math.floor(remaining.value / 60)).padStart(2, "0")}:${String(remaining.value % 60).padStart(2, "0")}`);
let clockTimer;

const form = useForm({});

const errorMessage = computed(() => clientError.value || page.props.flash?.error || Object.values(form.errors)[0] || props.notice || "");
const dismissedError = ref("");
const errorKey = ref(0);
const barError = computed(() =>
    !props.blocked && errorMessage.value && errorMessage.value !== dismissedError.value && errorMessage.value !== form.errors.acepto ? errorMessage.value : "",
);

watch(errorMessage, (message) => {
    if (!message) return;
    dismissedError.value = "";
    errorKey.value++;
});

const ticketCountLabel = computed(() => {
    const count = quote.value.lines?.length ?? 0;
    return `${count} ${count === 1 ? "boleto" : "boletos"}`;
});

const whatsappHint = computed(() =>
    whatsappPhone.value.length === 10 ? `Al ${whatsappPhone.value.slice(0, 3)} ••• ${whatsappPhone.value.slice(-4)}` : "Te pedimos tu número",
);

const maxInstallments = computed(() => Math.max(...props.options.installments));

const cardDigits = computed(() => card.number.replace(/\D/g, ""));

const cardBrand = computed(() => {
    const digits = cardDigits.value;
    if (/^4/.test(digits)) return "visa";
    if (/^3[47]/.test(digits)) return "american_express";
    if (/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d\d|27[01]\d|2720)/.test(digits)) return "mastercard";
    return null;
});

const expirationValid = computed(() => {
    const match = /^(\d{2})\/(\d{2})$/.exec(card.expiration);
    if (!match) return false;
    const month = Number(match[1]);
    return month >= 1 && month <= 12;
});

const fieldErrors = computed(() => ({
    number: cardDigits.value.length >= 13 ? "" : "Revisa el número de tu tarjeta.",
    holder: card.holder.length > 2 ? "" : "Escribe el nombre tal como aparece en la tarjeta.",
    expiration: expirationValid.value ? "" : "Usa el formato MM/AA.",
    cvv: /^\d{3,4}$/.test(card.cvv) ? "" : "Son los 3 o 4 dígitos al reverso de la tarjeta.",
}));

function showError(field) {
    return Boolean(touched[field] && fieldErrors.value[field]);
}

const cardReady = computed(() => {
    if (method.value !== "card") return true;
    if (cardChoice.value !== "new") return !fieldErrors.value.cvv;

    return !fieldErrors.value.number && !fieldErrors.value.holder && !fieldErrors.value.expiration && !fieldErrors.value.cvv;
});

const deliveryDone = computed(() => !props.whatsappAvailable || !sendWhatsapp.value || whatsappPhone.value.length === 10);
const showWhatsappError = computed(() => touched.whatsapp && !deliveryDone.value);

const canPay = computed(() => !props.blocked && accepted.value && cardReady.value && deliveryDone.value && !paying.value && !quoting.value);

const missingReason = computed(() => {
    if (method.value === "card") {
        if (cardChoice.value === "new") {
            if (fieldErrors.value.number) return "Falta el número de tarjeta";
            if (fieldErrors.value.holder) return "Falta el nombre del titular";
            if (fieldErrors.value.expiration) return "Falta el vencimiento";
        }
        if (fieldErrors.value.cvv) return "Falta el CVV";
    }
    if (!deliveryDone.value) return "Falta tu número de WhatsApp";
    if (!accepted.value) return "Acepta los términos para continuar";
    return "";
});

const pendingReason = computed(() => {
    if (paying.value) return "";
    if (props.blocked) return props.blocked;
    if (quoting.value) return "Actualizando el total…";
    return missingReason.value;
});

function brandShort(brand) {
    return { visa: "VISA", mastercard: "MC", american_express: "AMEX" }[brand] ?? "Tarjeta";
}

function brandName(brand) {
    return { visa: "Visa", mastercard: "Mastercard", american_express: "American Express" }[brand] ?? "Tarjeta";
}

function formatCardNumber(event) {
    const digits = event.target.value.replace(/\D/g, "").slice(0, 19);
    card.number = digits.replace(/(\d{4})(?=\d)/g, "$1 ");
    event.target.value = card.number;
}

function formatExpiration(event) {
    const digits = event.target.value.replace(/\D/g, "").slice(0, 4);
    card.expiration = digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
    event.target.value = card.expiration;
}

async function requote() {
    quoting.value = true;

    const { ok, status, data } = await postJson(route("checkout.quote", props.event.id), {
        meses: method.value === "card" ? installments.value : null,
        defender: defender.value,
        cupon: couponCode.value,
        envio_whatsapp: props.whatsappAvailable && sendWhatsapp.value,
        metodo: method.value,
    });

    quoting.value = false;

    if (ok) {
        quote.value = data.quote;
        couponError.value = "";
        return true;
    }

    if (status === 409) {
        router.visit(props.seatsUrl);
        return false;
    }

    couponError.value = data?.errors?.cupon?.[0] ?? data?.message ?? "No pudimos actualizar el total.";
    return false;
}

async function applyCoupon() {
    if (!couponInput.value || quoting.value) return;
    couponCode.value = couponInput.value;
    if (!(await requote())) {
        couponCode.value = null;
    }
}

async function removeCoupon() {
    couponCode.value = null;
    couponInput.value = "";
    await requote();
}

watch([installments, defender, sendWhatsapp], () => requote());

watch(method, (value, previous) => {
    if (value !== "card" && installments.value !== null) {
        installments.value = null;
        return;
    }

    if (value === "stripe" || previous === "stripe") requote();
});

watch(
    () => props.stripeAvailable,
    (available) => {
        if (available) stripeOn.value = true;
    },
);

async function reportCardFailure() {
    const { ok, data } = await postJson(route("checkout.card-failed", props.event.id), {});
    if (ok && data?.stripeAvailable) stripeOn.value = true;
}

watch(remaining, (value, previous) => {
    if (value === 0 && previous > 0) router.visit(props.seatsUrl);
});

async function pay() {
    if (!canPay.value) {
        if (!paying.value) {
            Object.keys(touched).forEach((field) => (touched[field] = true));
            document.activeElement?.blur();
        }
        return;
    }

    clientError.value = "";
    dismissedError.value = "";
    paying.value = true;

    const payload = {
        metodo: method.value,
        meses: method.value === "card" ? installments.value : null,
        defender: defender.value,
        cupon: couponCode.value,
        whatsapp: props.whatsappAvailable && sendWhatsapp.value ? whatsappPhone.value : null,
        acepto: accepted.value,
    };

    if (method.value === "card") {
        try {
            payload.device_session_id = deviceSessionId.value || (await loadOpenPay(props.openpay));

            if (cardChoice.value === "new") {
                const [month, year] = card.expiration.split("/");
                try {
                    payload.token_id = await tokenizeCard({
                        card_number: cardDigits.value,
                        holder_name: card.holder,
                        expiration_month: month,
                        expiration_year: year,
                        cvv2: card.cvv,
                    });
                } catch (error) {
                    reportCardFailure();
                    throw error;
                }
                payload.guardar_tarjeta = saveCard.value;
            } else {
                payload.card_id = cardChoice.value;
                payload.cvv = card.cvv;
            }
        } catch (error) {
            clientError.value = error.message;
            paying.value = false;
            return;
        }
    }

    form.transform(() => payload).post(route("checkout.pay", props.event.id), {
        preserveScroll: true,
        onFinish: () => {
            paying.value = false;
            card.cvv = "";
            touched.cvv = false;
        },
    });
}

onMounted(async () => {
    clockTimer = window.setInterval(() => {
        now.value = Math.floor(Date.now() / 1000);
    }, 1000);

    if (remaining.value === 0) router.visit(props.seatsUrl);

    try {
        deviceSessionId.value = await loadOpenPay(props.openpay);
    } catch (error) {
        clientError.value = error.message;
    }
});

onUnmounted(() => window.clearInterval(clockTimer));
</script>

<style scoped>
.page-layout {
    --ink: #13201c;
    --ink-2: #33433e;
    --soft: #51625d;
    --line: #dfe8e5;
    --line-strong: #c9d6d2;
    --panel: #0f5c47;
    --panel-text: #c4f0df;
    --mint: #4ecba0;
    --brand-dark: #0f7a5a;
    --pay: #22c55e;
    --pay-ink: #052e16;
    --danger: #b42318;

    display: flex;
    flex-direction: column;
    min-height: 100dvh;
    background: var(--color-bg);
}

main {
    flex: 1;
}

.progress-bar {
    position: sticky;
    top: var(--header-height);
    z-index: 40;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(10, 10, 15, 0.94);
    backdrop-filter: blur(12px);
    color: #f0f0f8;
}

.progress-inner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px 16px;
    max-width: 1200px;
    margin: 0 auto;
    padding: 14px 24px;
}

.progress-steps :deep(.step) {
    gap: 8px;
    color: #9fbfb5;
    font-size: 14px;
}

.progress-steps :deep(.step + .step::before) {
    width: 28px;
    height: 2px;
    background: rgba(255, 255, 255, 0.25);
}

.progress-steps :deep(.step.is-done + .step::before) {
    background: var(--mint);
}

.progress-steps :deep(.step-dot) {
    width: 24px;
    height: 24px;
    border: 2px solid rgba(255, 255, 255, 0.35);
    font-size: 12px;
    font-weight: 800;
}

.progress-steps :deep(.step.is-done) {
    color: #b8e9d8;
}

.progress-steps :deep(.step.is-done .step-dot) {
    border-color: var(--mint);
    background: var(--mint);
    color: #0e3b30;
}

.progress-steps :deep(.step.is-current) {
    color: #ffffff;
}

.progress-steps :deep(.step.is-current .step-dot) {
    border-color: #ffffff;
    background: #ffffff;
    color: #0e3b30;
}

.hold-pill {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 14px;
    border: 1px solid rgba(78, 203, 160, 0.45);
    border-radius: 999px;
    background: rgba(78, 203, 160, 0.16);
    color: var(--mint);
}

.hold-pill-label {
    color: #cfeee3;
    font-size: 13px;
}

.hold-pill-clock {
    color: #ffffff;
    font-size: 18px;
    font-variant-numeric: tabular-nums;
}

.hold-pill.is-urgent {
    border-color: rgba(248, 113, 113, 0.6);
    background: rgba(248, 113, 113, 0.16);
    color: #fca5a5;
}

.pay-page {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 24px;
    max-width: 1280px;
    margin: 0 auto;
    padding: 32px 24px 56px;
}

.brand-panel {
    flex: 1 1 380px;
    display: flex;
    flex-direction: column;
    gap: 28px;
    box-sizing: border-box;
    padding: 32px clamp(20px, 3vw, 40px) 40px;
    border-radius: 24px;
    background: var(--panel);
    color: #ffffff;
}

.panel-event {
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.15;
    overflow-wrap: anywhere;
}

.panel-meta {
    margin-top: 2px;
    color: var(--panel-text);
    font-size: 15px;
}

.panel-meta--first {
    margin-top: 10px;
}

.seat-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.seat-chip {
    display: flex;
    flex-direction: column;
    min-width: 120px;
    padding: 12px 16px;
    border-radius: 14px;
    background: #ffffff;
    color: var(--ink);
}

.seat-chip-kicker,
.seat-chip-price {
    color: var(--soft);
    font-size: 13px;
}

.seat-chip-kicker {
    font-size: 12px;
}

.seat-chip-label {
    font-size: 22px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.breakdown {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin: 0;
    padding-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.18);
    font-size: 15px;
}

.breakdown > div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}

.breakdown dt {
    color: var(--panel-text);
}

.breakdown dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
}

.breakdown .is-discount dd {
    color: #7fe0bd;
}

.breakdown > .breakdown-total {
    align-items: baseline;
    margin-top: 4px;
    padding-top: 14px;
    border-top: 1px solid rgba(255, 255, 255, 0.18);
}

.breakdown-total dt {
    color: #ffffff;
    font-size: 17px;
    font-weight: 700;
}

.breakdown-total dd {
    font-size: 36px;
    font-weight: 800;
    letter-spacing: -0.02em;
}

.breakdown-note {
    color: var(--panel-text);
    font-size: 14px;
    text-align: right;
}

.pay-card {
    flex: 999 1 560px;
    min-width: 0;
    box-sizing: border-box;
    padding: 36px clamp(20px, 4vw, 48px) 40px;
    border-radius: 24px;
    background: #ffffff;
    color: var(--ink);
}

.pay-card-inner {
    display: flex;
    flex-direction: column;
    gap: 28px;
    max-width: 640px;
}

.pay-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}

.pay-kicker {
    color: var(--brand-dark);
    font-size: 14px;
    font-weight: 600;
}

.pay-heading h1 {
    margin-top: 6px;
    color: var(--ink);
    font-size: 32px;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.15;
}

.back-link,
.check a,
.option-hint a {
    color: var(--brand-dark);
    font-weight: 600;
}

.option-hint a {
    text-decoration: underline;
}

.back-link {
    flex-shrink: 0;
    margin-top: 4px;
    font-size: 14px;
}

.back-link:hover,
.check a:hover {
    color: #0b5c44;
}

.notice {
    padding: 12px 16px;
    border-radius: 12px;
    font-size: 14px;
}

.notice--error {
    border: 1px solid #fda29b;
    background: #fef3f2;
    color: var(--danger);
}

.notice--promo {
    border: 1px solid var(--mint);
    background: #f0fbf6;
    color: var(--brand-dark);
    font-weight: 700;
}

.step {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.step-title {
    color: var(--ink);
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 19px;
    font-weight: 700;
}

.step-num {
    display: inline-grid;
    place-items: center;
    flex-shrink: 0;
    width: 30px;
    height: 30px;
    border-radius: 999px;
    background: var(--mint);
    color: #06231a;
    font-size: 15px;
}

.options {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.option {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 16px;
    border: 1px solid var(--line);
    border-radius: 16px;
    cursor: pointer;
}

.option.is-active {
    border: 2px solid var(--mint);
    background: #f0fbf6;
    padding: 15px;
}

.option--static {
    background: #f7faf9;
    cursor: default;
}

.option strong {
    display: block;
    font-size: 16px;
}

.option-hint {
    color: var(--soft);
    font-size: 13px;
}

.option input,
.saved-card input,
.check input {
    flex-shrink: 0;
    color: var(--brand-dark);
    border-color: var(--line-strong);
    width: 20px;
    height: 20px;
    margin: 2px 0 0;
    accent-color: var(--brand-dark);
}

.option input:focus,
.saved-card input:focus,
.check input:focus {
    --tw-ring-color: rgba(15, 122, 90, 0.35);
}

.saved-cards {
    display: grid;
    gap: 10px;
}

.saved-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border: 1px solid var(--line);
    border-radius: 16px;
    cursor: pointer;
}

.saved-card input {
    margin: 0;
}

.saved-card.is-active {
    border: 2px solid var(--mint);
    background: #f0fbf6;
    padding: 13px 15px;
}

.saved-card-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.saved-card-text strong {
    font-size: 16px;
}

.saved-card-text span {
    color: var(--soft);
    font-size: 14px;
    font-variant-numeric: tabular-nums;
}

.brand-badge {
    display: inline-grid;
    place-items: center;
    flex-shrink: 0;
    width: 64px;
    height: 42px;
    border-radius: 8px;
    background: var(--ink);
    color: #ffffff;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.06em;
}

.brand-badge--visa {
    background: #1a3a8f;
}

.brand-badge--mastercard {
    background: #2b2b2b;
}

.brand-badge--american_express {
    background: #1f6fb2;
}

.brand-badge--ghost {
    border: 1.5px dashed var(--line-strong);
    background: transparent;
    color: var(--soft);
    font-size: 18px;
}

.brand-badge--inline {
    position: absolute;
    top: 50%;
    right: 8px;
    width: 56px;
    height: 30px;
    font-size: 11px;
    transform: translateY(-50%);
    pointer-events: none;
}

.card-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.field--full {
    grid-column: 1 / -1;
}

.field label,
.coupon-label {
    color: var(--ink);
    font-size: 13px;
    font-weight: 600;
}

.input-wrap {
    position: relative;
}

.input-wrap input {
    width: 100%;
    padding-right: 76px;
}

.field input {
    box-sizing: border-box;
    height: 48px;
    padding: 0 12px;
    border: 1px solid var(--line-strong);
    border-radius: 10px;
    background: #ffffff;
    color: var(--ink);
    font-size: 16px;
    font-variant-numeric: tabular-nums;
}

.field input::placeholder {
    color: #7a8a85;
}

.field input:focus {
    outline: none;
    border-color: var(--brand-dark);
    box-shadow: 0 0 0 3px rgba(15, 122, 90, 0.18);
}

.field.has-error input {
    border-color: var(--danger);
}

.field-error {
    color: var(--danger);
    font-size: 13px;
}

.plans {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.plan {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding: 0 16px;
    border: 1px solid var(--line-strong);
    border-radius: 999px;
    background: #ffffff;
    color: var(--ink);
    font-size: 14px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    cursor: pointer;
}

.plan input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}

.plan.is-active {
    border-color: var(--panel);
    background: var(--panel);
    color: #ffffff;
    font-weight: 700;
}

.plan:has(input:focus-visible),
.option:has(input:focus-visible),
.saved-card:has(input:focus-visible) {
    outline: 2px solid var(--brand-dark);
    outline-offset: 2px;
}

.transfer-steps {
    display: grid;
    gap: 12px;
    margin: 0;
    padding: 0;
    list-style: none;
    color: var(--ink-2);
    font-size: 14px;
    line-height: 1.5;
}

.transfer-steps li {
    display: flex;
    gap: 12px;
    align-items: flex-start;
}

.transfer-steps span {
    display: inline-grid;
    place-items: center;
    flex-shrink: 0;
    width: 24px;
    height: 24px;
    border-radius: 999px;
    background: #f0fbf6;
    color: var(--brand-dark);
    font-size: 12px;
    font-weight: 800;
}

.whatsapp-field {
    max-width: 280px;
}

.stripe-switch {
    align-self: center;
    padding: 10px 18px;
    border: 1.5px solid #635bff;
    border-radius: 999px;
    background: #fff;
    color: #4f46e5;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
}

.stripe-switch:hover {
    background: #f4f3ff;
}

.stripe-switch:focus-visible {
    outline: 2px solid #4f46e5;
    outline-offset: 2px;
}

.coupon {
    display: flex;
    gap: 8px;
}

.coupon-field {
    flex: 1;
    min-width: 0;
}

.coupon-field input {
    text-transform: uppercase;
}

.coupon-field input:disabled {
    background: #f0fbf6;
    color: var(--brand-dark);
    font-weight: 700;
}

.coupon-btn {
    align-self: flex-end;
    height: 48px;
    padding: 0 18px;
    border: 1px solid var(--panel);
    border-radius: 10px;
    background: #ffffff;
    color: var(--panel);
    font-weight: 700;
    cursor: pointer;
}

.coupon-btn:disabled {
    border-color: var(--line-strong);
    color: #7a8a85;
    cursor: not-allowed;
}

.coupon-ok {
    margin-top: 6px;
    color: var(--brand-dark);
    font-size: 14px;
}

.defender {
    border-style: dashed;
}

.defender.is-active {
    border-style: solid;
}

.check {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    color: var(--ink-2);
    font-size: 14px;
    cursor: pointer;
}

.check input {
    margin: 0;
}

.check a {
    text-decoration: underline;
}

.pay-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    height: 58px;
    border: 0;
    border-radius: 16px;
    background: var(--pay);
    color: var(--pay-ink);
    font-size: 18px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    cursor: pointer;
    transition:
        background var(--transition-fast),
        transform var(--transition-fast);
}

.pay-btn:not(:disabled):hover {
    background: #16a34a;
}

.pay-btn:not(:disabled):active {
    transform: scale(0.99);
}

.pay-btn:disabled {
    background: #e4ebe8;
    color: #6b7b76;
    cursor: not-allowed;
}

.pay-reason,
.secure-note {
    color: var(--soft);
    font-size: 13px;
    text-align: center;
}

.pay-alert {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: start;
    gap: 10px;
    padding: 12px 8px 12px 14px;
    border: 1px solid #fda29b;
    border-left: 4px solid var(--danger);
    border-radius: 12px;
    background: #fef3f2;
    color: var(--danger);
    animation: pay-alert-shake 0.45s ease 0.15s 1;
}

.pay-alert-icon {
    margin-top: 1px;
}

.pay-alert-text {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.pay-alert-close {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    margin: -6px 0;
    border-radius: 8px;
    color: var(--danger);
}

.pay-alert-close:hover,
.pay-alert-close:focus-visible {
    background: #fee4e2;
    outline: none;
}

.pay-alert-enter-active,
.pay-alert-leave-active,
.pop-enter-active,
.pop-leave-active {
    transition:
        opacity var(--transition-fast),
        transform var(--transition-fast);
}

.pay-alert-enter-from,
.pay-alert-leave-to {
    opacity: 0;
    transform: translateY(8px);
}

.pop-enter-from,
.pop-leave-to {
    opacity: 0;
    transform: translateY(-50%) scale(0.8);
}

@keyframes pay-alert-shake {
    20%,
    60% {
        transform: translateX(-5px);
    }
    40%,
    80% {
        transform: translateX(5px);
    }
}

.spinner {
    width: 18px;
    height: 18px;
    border: 2.5px solid currentColor;
    border-right-color: transparent;
    border-radius: 999px;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.pay-btn:focus-visible,
.coupon-btn:focus-visible,
.back-link:focus-visible,
.check a:focus-visible,
.option-hint a:focus-visible {
    outline: 2px solid var(--brand-dark);
    outline-offset: 2px;
}

@media (max-width: 640px) {
    .progress-inner,
    .pay-page {
        padding-inline: 16px;
    }

    .pay-page {
        padding-top: 20px;
        gap: 16px;
    }

    .hold-pill-label {
        display: none;
    }

    .options {
        grid-template-columns: 1fr;
    }

    .whatsapp-field {
        max-width: none;
    }

    .panel-event {
        font-size: 24px;
    }

    .breakdown-total dd {
        font-size: 30px;
    }

    .seat-chips {
        flex-direction: column;
        gap: 0;
        border-radius: 14px;
        background: #ffffff;
        overflow: hidden;
    }

    .seat-chip {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        grid-template-areas:
            "label price"
            "kicker price";
        align-items: center;
        column-gap: 12px;
        min-width: 0;
        padding: 12px 16px;
        border-radius: 0;
    }

    .seat-chip + .seat-chip {
        border-top: 1px solid var(--line);
    }

    .seat-chip-label {
        grid-area: label;
        font-size: 17px;
    }

    .seat-chip-kicker {
        grid-area: kicker;
    }

    .seat-chip-price {
        grid-area: price;
        color: var(--ink);
        font-size: 15px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        text-align: right;
    }
}

@media (prefers-reduced-motion: reduce) {
    .pay-alert {
        animation: none;
    }

    .pay-btn,
    .pop-enter-active,
    .pop-leave-active,
    .pay-alert-enter-active,
    .pay-alert-leave-active {
        transition: none;
    }

    .spinner {
        animation-duration: 2s;
    }
}
</style>
