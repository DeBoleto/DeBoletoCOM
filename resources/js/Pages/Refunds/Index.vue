<template>
    <SeoHead />

    <div class="page-layout">
        <SiteHeader @open-login="openLogin" @open-register="openRegister" />

        <main id="main-content" class="container refunds">
            <header class="refunds-head">
                <h1 class="refunds-title">Reembolsos</h1>
                <p class="refunds-lead">Si el evento de tus boletos se canceló, pide aquí el reembolso o revisa cómo va tu solicitud.</p>
            </header>

            <div class="tabs" role="tablist" aria-label="Reembolsos">
                <button
                    id="tab-request"
                    type="button"
                    role="tab"
                    class="tab"
                    :class="{ 'is-active': activeTab === 'request' }"
                    :aria-selected="activeTab === 'request'"
                    aria-controls="panel-request"
                    @click="activeTab = 'request'"
                >
                    Solicitar reembolso
                </button>
                <button
                    id="tab-track"
                    type="button"
                    role="tab"
                    class="tab"
                    :class="{ 'is-active': activeTab === 'track' }"
                    :aria-selected="activeTab === 'track'"
                    aria-controls="panel-track"
                    @click="activeTab = 'track'"
                >
                    Consultar solicitud
                </button>
            </div>

            <p v-if="flashError" class="notice notice--error" role="alert">{{ flashError }}</p>

            <section v-show="activeTab === 'request'" id="panel-request" role="tabpanel" aria-labelledby="tab-request">
                <div v-if="submitted" class="card done">
                    <span class="done-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                    </span>
                    <h2 class="done-title">Recibimos tu solicitud</h2>
                    <p class="done-text">
                        Revisaremos tus datos y haremos el depósito en un plazo de hasta {{ businessDays }} días hábiles. Te avisaremos a
                        <strong>{{ submitted.email }}</strong>.
                    </p>
                    <dl class="done-facts">
                        <div>
                            <dt>Folio de compra</dt>
                            <dd>{{ submitted.folio }}</dd>
                        </div>
                        <div>
                            <dt>Número de solicitud</dt>
                            <dd>{{ submitted.request }}</dd>
                        </div>
                    </dl>
                    <button type="button" class="btn btn--ghost" @click="activeTab = 'track'">Consultar mi solicitud</button>
                </div>

                <template v-else>
                    <ol class="steps" aria-label="Pasos">
                        <li class="step" :class="{ 'is-current': !purchase, 'is-done': purchase }">
                            <span class="step-dot" aria-hidden="true">
                                <svg v-if="purchase" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                                <template v-else>1</template>
                            </span>
                            Valida tu compra
                        </li>
                        <li class="step" :class="{ 'is-current': purchase }">
                            <span class="step-dot" aria-hidden="true">2</span>
                            Datos para el depósito
                        </li>
                    </ol>

                    <form v-if="!purchase" class="card" novalidate @submit.prevent="checkPurchase">
                        <h2 class="card-title">¿Qué compra quieres reembolsar?</h2>
                        <p class="card-hint">El folio está en tu correo de confirmación y en tus boletos.</p>

                        <div class="grid-2">
                            <div class="field" :class="{ 'has-error': lookup.errors.folio }">
                                <label for="folio">Folio de compra</label>
                                <input id="folio" v-model="lookup.folio" type="text" inputmode="numeric" autocomplete="off" placeholder="Ej. 548210" @input="lookup.folio = digitsOnly(lookup.folio, 11)" />
                                <p v-if="lookup.errors.folio" class="field-error">{{ lookup.errors.folio }}</p>
                            </div>
                            <div class="field" :class="{ 'has-error': lookup.errors.correo }">
                                <label for="lookup-email">Correo</label>
                                <input id="lookup-email" v-model="lookup.correo" type="email" autocomplete="email" placeholder="tu@correo.com" />
                                <p v-if="lookup.errors.correo" class="field-error">{{ lookup.errors.correo }}</p>
                                <p v-else class="field-hint">Si compraste en línea, usa el correo de tu cuenta.</p>
                            </div>
                        </div>

                        <button type="submit" class="btn btn--primary" :disabled="lookup.processing || !lookup.folio || !lookup.correo">
                            {{ lookup.processing ? "Validando…" : "Validar compra" }}
                        </button>
                    </form>

                    <template v-else>
                        <article class="card purchase">
                            <div class="purchase-head">
                                <div>
                                    <p class="purchase-folio">Compra {{ purchase.id }} · {{ purchase.payment }}</p>
                                    <h2 class="purchase-event">{{ purchase.event }}</h2>
                                    <p class="purchase-meta">{{ [purchase.venue, purchase.date].filter(Boolean).join(" — ") }}</p>
                                </div>
                                <button type="button" class="link-btn" @click="resetLookup()">Cambiar folio</button>
                            </div>
                            <ul class="tickets">
                                <li v-for="(ticket, index) in purchase.tickets" :key="index">
                                    <span>{{ ticket.zone }} <small>{{ ticket.seat }}</small></span>
                                    <span class="tabular">{{ ticket.price > 0 ? money(ticket.price) : "Cortesía" }}</span>
                                </li>
                            </ul>
                            <div class="purchase-total">
                                <span>A reembolsar</span>
                                <strong class="tabular">{{ money(purchase.refundable) }}</strong>
                            </div>
                            <p class="purchase-note">Se reembolsa el precio de los boletos. Los cargos por servicio no son reembolsables.</p>
                        </article>

                        <form class="card" novalidate @submit.prevent="submitRequest">
                            <h2 class="card-title">Tarjeta de débito para el depósito</h2>
                            <p class="card-hint">Depositamos a tarjetas de débito de bancos en México. Revisa los datos: si no coinciden, el depósito se rechaza.</p>

                            <div class="grid-2">
                                <div class="field field--full" :class="{ 'has-error': fieldError('titular') }">
                                    <label for="holder">Nombre del titular</label>
                                    <input id="holder" v-model="form.titular" type="text" autocomplete="cc-name" placeholder="Como aparece en la tarjeta" @blur="touch('titular')" />
                                    <p v-if="fieldError('titular')" class="field-error">{{ fieldError("titular") }}</p>
                                </div>

                                <div class="field" :class="{ 'has-error': fieldError('tarjeta') }">
                                    <label for="card">Número de tarjeta</label>
                                    <input
                                        id="card"
                                        :value="cardDisplay"
                                        type="text"
                                        inputmode="numeric"
                                        autocomplete="cc-number"
                                        placeholder="0000 0000 0000 0000"
                                        @input="form.tarjeta = digitsOnly($event.target.value, 16)"
                                        @blur="touch('tarjeta')"
                                    />
                                    <p v-if="fieldError('tarjeta')" class="field-error">{{ fieldError("tarjeta") }}</p>
                                </div>

                                <div class="field" :class="{ 'has-error': fieldError('banco') }">
                                    <label for="bank">Banco</label>
                                    <select id="bank" v-model="form.banco" @blur="touch('banco')">
                                        <option value="" disabled>Elige tu banco</option>
                                        <option v-for="bank in banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                                    </select>
                                    <p v-if="fieldError('banco')" class="field-error">{{ fieldError("banco") }}</p>
                                </div>

                                <div v-if="form.banco === otherBank" class="field" :class="{ 'has-error': fieldError('otro_banco') }">
                                    <label for="other-bank">Nombre del banco</label>
                                    <input id="other-bank" v-model="form.otro_banco" type="text" @blur="touch('otro_banco')" />
                                    <p v-if="fieldError('otro_banco')" class="field-error">{{ fieldError("otro_banco") }}</p>
                                </div>

                                <div class="field" :class="{ 'has-error': fieldError('cuenta') }">
                                    <label for="account">Número de cuenta <span class="optional">(opcional)</span></label>
                                    <input id="account" v-model="form.cuenta" type="text" inputmode="numeric" placeholder="10 u 11 dígitos" @input="form.cuenta = digitsOnly(form.cuenta, 11)" @blur="touch('cuenta')" />
                                    <p v-if="fieldError('cuenta')" class="field-error">{{ fieldError("cuenta") }}</p>
                                </div>
                            </div>

                            <h2 class="card-title card-title--split">Contacto</h2>
                            <div class="grid-2">
                                <div class="field" :class="{ 'has-error': fieldError('correo') }">
                                    <label for="email">Correo</label>
                                    <input id="email" v-model="form.correo" type="email" autocomplete="email" @blur="touch('correo')" />
                                    <p v-if="fieldError('correo')" class="field-error">{{ fieldError("correo") }}</p>
                                </div>
                                <div class="field" :class="{ 'has-error': fieldError('telefono') }">
                                    <label for="phone">Teléfono</label>
                                    <input id="phone" v-model="form.telefono" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="10 dígitos" @input="form.telefono = digitsOnly(form.telefono, 10)" @blur="touch('telefono')" />
                                    <p v-if="fieldError('telefono')" class="field-error">{{ fieldError("telefono") }}</p>
                                </div>
                            </div>

                            <h2 class="card-title card-title--split">Documentos</h2>
                            <p class="card-hint">PDF, JPG o PNG de hasta 10 MB. Una foto con el celular funciona si se lee bien.</p>
                            <div class="uploads">
                                <label class="upload" :class="{ 'has-file': form.ine, 'has-error': fieldError('ine') }">
                                    <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="visually-hidden" @change="pickFile('ine', $event)" />
                                    <span class="upload-icon" aria-hidden="true">
                                        <svg v-if="form.ine" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                                        <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2" /><circle cx="9" cy="11" r="2" /><path d="M14 10h4M14 14h4M6 16c.5-1.5 1.7-2 3-2s2.5.5 3 2" /></svg>
                                    </span>
                                    <span class="upload-text">
                                        <strong>Identificación oficial (INE)</strong>
                                        <small>{{ form.ine ? form.ine.name : "Del titular de la tarjeta, por ambos lados" }}</small>
                                    </span>
                                    <span class="upload-action">{{ form.ine ? "Cambiar" : "Subir" }}</span>
                                </label>
                                <p v-if="fieldError('ine')" class="field-error">{{ fieldError("ine") }}</p>

                                <template v-if="purchase.boxOffice">
                                    <label class="upload" :class="{ 'has-file': form.boletos, 'has-error': fieldError('boletos') }">
                                        <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="visually-hidden" @change="pickFile('boletos', $event)" />
                                        <span class="upload-icon" aria-hidden="true">
                                            <svg v-if="form.boletos" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
                                            <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z" /><path d="M13 6v12" stroke-dasharray="2 2" /></svg>
                                        </span>
                                        <span class="upload-text">
                                            <strong>Tus boletos impresos</strong>
                                            <small>{{ form.boletos ? form.boletos.name : "Compraste en taquilla: sube una foto donde se vean todos" }}</small>
                                        </span>
                                        <span class="upload-action">{{ form.boletos ? "Cambiar" : "Subir" }}</span>
                                    </label>
                                    <p v-if="fieldError('boletos')" class="field-error">{{ fieldError("boletos") }}</p>
                                </template>
                            </div>

                            <label class="confirm">
                                <input v-model="form.acepto" type="checkbox" />
                                <span>Confirmo que los datos son correctos y que la tarjeta está a nombre del titular de la identificación.</span>
                            </label>
                            <p v-if="fieldError('acepto')" class="field-error">{{ fieldError("acepto") }}</p>

                            <p v-if="form.errors.folio" class="notice notice--error" role="alert">{{ form.errors.folio }}</p>

                            <button type="submit" class="btn btn--primary" :disabled="form.processing">
                                {{ form.processing ? "Enviando…" : `Solicitar reembolso de ${money(purchase.refundable)}` }}
                            </button>
                            <p v-if="submitBlocked" class="field-error submit-hint">{{ submitBlocked }}</p>
                        </form>
                    </template>
                </template>
            </section>

            <section v-show="activeTab === 'track'" id="panel-track" role="tabpanel" aria-labelledby="tab-track">
                <article v-if="tracked" class="card status">
                    <div class="purchase-head">
                        <div>
                            <p class="purchase-folio">Compra {{ tracked.id }} · Solicitud {{ tracked.request.id }}</p>
                            <h2 class="purchase-event">{{ tracked.event }}</h2>
                            <p class="purchase-meta">{{ [tracked.venue, tracked.date].filter(Boolean).join(" — ") }}</p>
                        </div>
                        <button type="button" class="link-btn" @click="resetLookup(true)">Consultar otra</button>
                    </div>

                    <ol class="timeline">
                        <li class="is-done">
                            <span class="timeline-dot" aria-hidden="true" />
                            <div>
                                <strong>Solicitud recibida</strong>
                                <small v-if="tracked.request.requestedAt">{{ tracked.request.requestedAt }}</small>
                            </div>
                        </li>
                        <li :class="tracked.request.refunded ? 'is-done' : 'is-current'">
                            <span class="timeline-dot" aria-hidden="true" />
                            <div>
                                <strong>{{ tracked.request.refunded ? "Reembolso depositado" : "Revisando datos y preparando el depósito" }}</strong>
                                <small v-if="!tracked.request.refunded">Puede tomar hasta {{ businessDays }} días hábiles.</small>
                                <small v-else>Algunos bancos tardan unos días en reflejarlo en tu saldo.</small>
                            </div>
                        </li>
                    </ol>

                    <div class="purchase-total">
                        <span>{{ tracked.request.refunded ? "Reembolsado" : "A reembolsar" }}</span>
                        <strong class="tabular">{{ money(tracked.refundable) }}</strong>
                    </div>

                    <a v-if="tracked.request.hasReceipt" :href="route('refunds.receipt')" class="btn btn--ghost">Descargar comprobante</a>
                </article>

                <form v-else class="card" novalidate @submit.prevent="trackRequest">
                    <h2 class="card-title">Consulta tu solicitud</h2>
                    <p class="card-hint">Usa el folio de tu compra y el correo que registraste en la solicitud.</p>
                    <div class="grid-2">
                        <div class="field" :class="{ 'has-error': trackForm.errors.folio }">
                            <label for="track-folio">Folio de compra</label>
                            <input id="track-folio" v-model="trackForm.folio" type="text" inputmode="numeric" autocomplete="off" @input="trackForm.folio = digitsOnly(trackForm.folio, 11)" />
                            <p v-if="trackForm.errors.folio" class="field-error">{{ trackForm.errors.folio }}</p>
                        </div>
                        <div class="field" :class="{ 'has-error': trackForm.errors.correo }">
                            <label for="track-email">Correo</label>
                            <input id="track-email" v-model="trackForm.correo" type="email" autocomplete="email" />
                            <p v-if="trackForm.errors.correo" class="field-error">{{ trackForm.errors.correo }}</p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn--primary" :disabled="trackForm.processing || !trackForm.folio || !trackForm.correo">
                        {{ trackForm.processing ? "Buscando…" : "Consultar" }}
                    </button>
                </form>
            </section>

            <section class="faq" aria-labelledby="faq-title">
                <h2 id="faq-title" class="faq-title">Preguntas frecuentes</h2>
                <details v-for="item in faq" :key="item.q" class="faq-item">
                    <summary>{{ item.q }}</summary>
                    <p v-for="answer in item.a" :key="answer">{{ answer }}</p>
                </details>
            </section>
        </main>

        <SiteFooter />
        <MobileBottomNav @open-login="openLogin" />

        <PhoneLoginModal
            :show="showPhoneLoginModal"
            @close="showPhoneLoginModal = false"
            @switch-to-login="switchTo('login')"
            @switch-to-register="switchTo('register')"
            @code-sent="handleCodeSent"
        />
        <VerifyCodeModal
            :show="showVerifyCodeModal"
            :lada="verifyLada"
            :telefono="verifyTelefono"
            :canal="verifyCanal"
            @close="showVerifyCodeModal = false"
            @verified="showVerifyCodeModal = false"
            @resend="switchTo('phone')"
            @switch-to-login="switchTo('login')"
            @switch-to-register="switchTo('register')"
        />
        <LoginModal :show="showLoginModal" @close="showLoginModal = false" @switch-to-register="switchTo('register')" />
        <RegisterModal :show="showRegisterModal" @close="showRegisterModal = false" @switch-to-login="switchTo('login')" />
    </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import SeoHead from "@/components/SeoHead.vue";
import SiteHeader from "@/components/SiteHeader.vue";
import SiteFooter from "@/components/SiteFooter.vue";
import MobileBottomNav from "@/components/MobileBottomNav.vue";
import PhoneLoginModal from "@/components/PhoneLoginModal.vue";
import VerifyCodeModal from "@/components/VerifyCodeModal.vue";
import LoginModal from "@/components/LoginModal.vue";
import RegisterModal from "@/components/RegisterModal.vue";

const props = defineProps({
    tab: { type: String, default: "request" },
    banks: { type: Array, required: true },
    otherBank: { type: Number, required: true },
    businessDays: { type: Number, default: 10 },
    purchase: { type: Object, default: null },
    tracked: { type: Object, default: null },
    submitted: { type: Object, default: null },
});

const MAX_FILE_BYTES = 10 * 1024 * 1024;
const FILE_TYPES = ["application/pdf", "image/jpeg", "image/png"];

const page = usePage();
const flashError = computed(() => page.props.flash?.error || "");
const activeTab = ref(props.tab);
watch(() => props.tab, (value) => (activeTab.value = value));

const lookup = useForm({ folio: "", correo: "" });
const trackForm = useForm({ folio: "", correo: "" });

const form = useForm({
    titular: "",
    banco: "",
    otro_banco: "",
    tarjeta: "",
    cuenta: "",
    correo: props.purchase?.email ?? "",
    telefono: "",
    ine: null,
    boletos: null,
    acepto: false,
});

watch(
    () => props.purchase?.email,
    (email) => {
        if (email && !form.correo) form.correo = email;
    },
);

const touched = reactive({});
const submitAttempted = ref(false);
const fileErrors = reactive({ ine: "", boletos: "" });

const money = (value) => new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" }).format(value ?? 0);
const digitsOnly = (value, max) => String(value ?? "").replace(/\D+/g, "").slice(0, max);
const cardDisplay = computed(() => form.tarjeta.replace(/(\d{4})(?=\d)/g, "$1 "));

function luhn(number) {
    let sum = 0;
    [...number].reverse().forEach((char, index) => {
        let digit = Number(char) * (index % 2 ? 2 : 1);
        sum += digit > 9 ? digit - 9 : digit;
    });
    return sum % 10 === 0;
}

const clientErrors = computed(() => {
    const errors = {};
    const holder = form.titular.trim();
    if (!holder) errors.titular = "Escribe el nombre del titular de la tarjeta.";
    else if (holder.length < 5 || !holder.includes(" ")) errors.titular = "Escribe el nombre completo del titular.";
    else if (!/^[\p{L}\s.'-]+$/u.test(holder)) errors.titular = "El nombre del titular solo puede tener letras y espacios.";

    if (form.tarjeta.length !== 16) errors.tarjeta = "Escribe los 16 dígitos de tu tarjeta de débito.";
    else if (!luhn(form.tarjeta)) errors.tarjeta = "El número de tarjeta no es válido. Revisa los 16 dígitos.";

    if (!form.banco) errors.banco = "Elige el banco de la tarjeta.";
    if (form.banco === props.otherBank && !form.otro_banco.trim()) errors.otro_banco = "Escribe el nombre de tu banco.";
    if (form.cuenta && (form.cuenta.length < 10 || form.cuenta.length > 11)) errors.cuenta = "El número de cuenta debe tener 10 u 11 dígitos.";
    if (!/^\S+@\S+\.\S+$/.test(form.correo.trim())) errors.correo = "Escribe un correo válido.";
    if (form.telefono.length !== 10) errors.telefono = "El teléfono debe tener 10 dígitos.";

    if (fileErrors.ine) errors.ine = fileErrors.ine;
    else if (!form.ine) errors.ine = "Sube tu identificación oficial (INE).";
    if (props.purchase?.boxOffice) {
        if (fileErrors.boletos) errors.boletos = fileErrors.boletos;
        else if (!form.boletos) errors.boletos = "Sube una foto o PDF de tus boletos impresos.";
    }
    if (!form.acepto) errors.acepto = "Confirma que los datos son correctos.";
    return errors;
});

function touch(field) {
    touched[field] = true;
}

function fieldError(field) {
    if (form.errors[field]) return form.errors[field];
    if (!submitAttempted.value && !touched[field]) return "";
    return clientErrors.value[field] || "";
}

const submitBlocked = computed(() => {
    if (!submitAttempted.value) return "";
    const count = Object.keys(clientErrors.value).length;
    return count ? `Revisa ${count === 1 ? "el campo marcado" : `los ${count} campos marcados`} para continuar.` : "";
});

function pickFile(field, event) {
    const file = event.target.files?.[0] ?? null;
    event.target.value = "";
    touched[field] = true;
    form.clearErrors(field);
    if (!file) return;

    if (!FILE_TYPES.includes(file.type)) {
        fileErrors[field] = "El archivo debe ser PDF, JPG o PNG.";
        form[field] = null;
        return;
    }
    if (file.size > MAX_FILE_BYTES) {
        fileErrors[field] = "El archivo pesa más de 10 MB.";
        form[field] = null;
        return;
    }
    fileErrors[field] = "";
    form[field] = file;
}

watch(
    () => form.data(),
    () => {
        Object.keys(form.errors).forEach((field) => {
            if (!clientErrors.value[field] && field !== "folio") form.clearErrors(field);
        });
    },
    { deep: true },
);

function checkPurchase() {
    lookup.post(route("refunds.check"), { preserveScroll: true });
}

function trackRequest() {
    trackForm.post(route("refunds.track"), { preserveScroll: true });
}

function resetLookup(track = false) {
    router.post(route("refunds.reset"), track ? { consultar: 1 } : {}, { preserveScroll: true });
}

function submitRequest() {
    submitAttempted.value = true;
    if (Object.keys(clientErrors.value).length) {
        const first = document.querySelector(".refunds .has-error input, .refunds .has-error select, .refunds .upload.has-error");
        first?.scrollIntoView({ behavior: "smooth", block: "center" });
        return;
    }
    form.post(route("refunds.store"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            submitAttempted.value = false;
            window.scrollTo({ top: 0, behavior: "smooth" });
        },
    });
}

const faq = [
    {
        q: "¿Cuándo puedo pedir el reembolso de un boleto?",
        a: [
            "Solo cuando el evento se canceló, dentro del plazo que indique el comunicado de cancelación. Fuera de ese plazo ya no se puede registrar la solicitud.",
            "Si el evento se pospuso, tus boletos siguen siendo válidos para la nueva fecha y no aplica el reembolso.",
        ],
    },
    {
        q: "¿Cuánto tarda el reembolso?",
        a: [`Hasta ${props.businessDays} días hábiles desde que recibimos tus datos completos y correctos.`, "Puedes revisar el avance en Consultar solicitud con tu folio de compra."],
    },
    {
        q: "Aparece como reembolsado, pero no lo veo en mi cuenta",
        a: ["Algunos bancos tardan varios días en reflejar el depósito, y otros lo muestran hasta el siguiente corte. Si tienes dudas, llama a tu banco con el comprobante que te compartimos."],
    },
    {
        q: "¿Por qué recibí menos de lo que pagué?",
        a: ["Se reembolsa el precio de los boletos. Los cargos por servicio no son reembolsables, como indican los Términos y condiciones de compra."],
    },
    {
        q: "¿A qué tarjetas depositan?",
        a: ["Solo a tarjetas de débito de bancos en México, como BBVA, Banamex, Santander, Scotiabank y HSBC. La tarjeta debe estar a nombre de la persona de la identificación."],
    },
];

const showPhoneLoginModal = ref(false);
const showVerifyCodeModal = ref(false);
const showLoginModal = ref(false);
const showRegisterModal = ref(false);
const verifyLada = ref("52");
const verifyTelefono = ref("");
const verifyCanal = ref("whatsapp");

function switchTo(modal) {
    showPhoneLoginModal.value = modal === "phone";
    showVerifyCodeModal.value = modal === "verify";
    showLoginModal.value = modal === "login";
    showRegisterModal.value = modal === "register";
}

const openLogin = () => switchTo("phone");
const openRegister = () => switchTo("register");

function handleCodeSent(data) {
    verifyLada.value = data.lada;
    verifyTelefono.value = data.telefono;
    verifyCanal.value = data.canal;
    switchTo("verify");
}
</script>

<style scoped>
.page-layout {
    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

.refunds {
    flex: 1;
    width: 100%;
    max-width: 760px;
    padding-block: var(--space-8) var(--space-16);
}

.refunds-head {
    margin-bottom: var(--space-6);
}

.refunds-title {
    font-size: var(--text-3xl);
    font-weight: 800;
    letter-spacing: -0.02em;
}

.refunds-lead {
    margin-top: 6px;
    color: var(--color-text-secondary);
    font-size: var(--text-base);
    line-height: 1.5;
    max-width: 56ch;
}

.tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 4px;
    padding: 4px;
    margin-bottom: var(--space-5);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-full);
    background: var(--color-surface-1);
}

.tab {
    min-height: 44px;
    border-radius: var(--radius-full);
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    font-weight: 700;
    transition:
        background var(--transition-fast),
        color var(--transition-fast);
}

.tab.is-active {
    background: var(--color-brand);
    color: #06291d;
}

.tab:focus-visible,
.link-btn:focus-visible,
.btn:focus-visible,
.upload:has(input:focus-visible),
.faq-item summary:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

.steps {
    display: flex;
    gap: var(--space-5);
    margin-bottom: var(--space-4);
    list-style: none;
    padding: 0;
}

.step {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--color-text-muted);
    font-size: var(--text-sm);
    font-weight: 600;
}

.step-dot {
    display: inline-grid;
    place-items: center;
    width: 24px;
    height: 24px;
    border: 2px solid var(--color-border-strong);
    border-radius: 50%;
    font-size: 12px;
    font-weight: 800;
}

.step.is-current {
    color: var(--color-text-primary);
}

.step.is-current .step-dot {
    border-color: var(--color-brand);
    color: var(--color-brand);
}

.step.is-done {
    color: var(--color-text-secondary);
}

.step.is-done .step-dot {
    border-color: var(--color-brand);
    background: var(--color-brand);
    color: #06291d;
}

.card {
    display: grid;
    gap: var(--space-4);
    padding: clamp(20px, 4vw, 32px);
    margin-bottom: var(--space-4);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-lg);
    background: var(--color-surface-1);
}

.card-title {
    font-size: var(--text-lg);
    font-weight: 800;
}

.card-title--split {
    margin-top: var(--space-2);
    padding-top: var(--space-4);
    border-top: 1px solid var(--color-border);
}

.card-hint {
    margin-top: calc(var(--space-3) * -1);
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    line-height: 1.5;
}

.grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.field {
    display: grid;
    gap: 6px;
    align-content: start;
}

.field--full {
    grid-column: 1 / -1;
}

.field label {
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    font-weight: 600;
}

.optional {
    color: var(--color-text-muted);
    font-weight: 500;
}

.field input,
.field select {
    width: 100%;
    min-height: 50px;
    padding-inline: 14px;
    border: 1.5px solid var(--color-border-strong);
    border-radius: var(--radius-md);
    background: var(--color-surface-2);
    color: var(--color-text-primary);
    font-size: 16px;
    font-variant-numeric: tabular-nums;
    transition:
        border-color var(--transition-fast),
        box-shadow var(--transition-fast);
}

.field input:focus,
.field select:focus {
    outline: none;
    border-color: var(--color-brand);
    box-shadow: 0 0 0 3px rgba(78, 203, 160, 0.18);
}

.field.has-error input,
.field.has-error select {
    border-color: var(--color-danger);
}

.field-hint {
    color: var(--color-text-muted);
    font-size: var(--text-xs);
}

.field-error {
    color: #fca5a5;
    font-size: var(--text-sm);
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 52px;
    padding: 0 24px;
    border-radius: var(--radius-md);
    font-size: var(--text-base);
    font-weight: 800;
    transition:
        background var(--transition-fast),
        opacity var(--transition-fast);
}

.btn--primary {
    background: var(--color-accent);
    color: #052e16;
}

.btn--primary:hover:not(:disabled) {
    background: var(--color-accent-hover);
}

.btn--primary:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.btn--ghost {
    justify-self: start;
    border: 1.5px solid var(--color-border-strong);
    color: var(--color-text-primary);
}

.btn--ghost:hover {
    border-color: var(--color-brand);
}

.link-btn {
    flex-shrink: 0;
    color: var(--color-brand);
    font-size: var(--text-sm);
    font-weight: 700;
}

.notice {
    padding: 14px 16px;
    margin-bottom: var(--space-4);
    border-radius: var(--radius-md);
    font-size: var(--text-sm);
    font-weight: 600;
}

.card .notice {
    margin-bottom: 0;
}

.notice--error {
    border: 1px solid rgba(239, 68, 68, 0.4);
    background: rgba(239, 68, 68, 0.1);
    color: #fca5a5;
}

.purchase {
    gap: var(--space-3);
}

.purchase-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-4);
}

.purchase-folio {
    color: var(--color-brand);
    font-size: var(--text-xs);
    font-weight: 700;
}

.purchase-event {
    margin-top: 4px;
    font-size: var(--text-xl);
    font-weight: 800;
    line-height: 1.2;
}

.purchase-meta {
    margin-top: 4px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
}

.tickets {
    display: grid;
    padding: 0;
    list-style: none;
    border-top: 1px dashed var(--color-border-strong);
}

.tickets li {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--color-border);
    font-size: var(--text-sm);
    font-weight: 600;
}

.tickets small {
    margin-left: 6px;
    color: var(--color-text-secondary);
    font-weight: 500;
}

.purchase-total {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
}

.purchase-total span {
    color: var(--color-text-secondary);
    font-weight: 600;
}

.purchase-total strong {
    font-size: var(--text-2xl);
    font-weight: 800;
}

.purchase-note {
    color: var(--color-text-muted);
    font-size: var(--text-xs);
}

.tabular {
    font-variant-numeric: tabular-nums;
}

.uploads {
    display: grid;
    gap: 10px;
}

.upload {
    display: grid;
    grid-template-columns: auto 1fr auto;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border: 1.5px dashed var(--color-border-strong);
    border-radius: var(--radius-md);
    background: var(--color-surface-2);
    cursor: pointer;
    transition:
        border-color var(--transition-fast),
        background var(--transition-fast);
}

.upload:hover {
    border-color: var(--color-brand);
}

.upload.has-file {
    border-style: solid;
    border-color: var(--color-brand);
    background: var(--color-brand-dim);
}

.upload.has-error {
    border-color: var(--color-danger);
}

.upload-icon {
    display: inline-grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: var(--radius-md);
    background: var(--color-surface-3);
    color: var(--color-text-secondary);
}

.upload.has-file .upload-icon {
    background: var(--color-brand);
    color: #06291d;
}

.upload-text {
    display: grid;
    gap: 2px;
    min-width: 0;
}

.upload-text small {
    overflow: hidden;
    color: var(--color-text-secondary);
    font-size: var(--text-xs);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.upload-action {
    color: var(--color-brand);
    font-size: var(--text-sm);
    font-weight: 700;
}

.confirm {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    line-height: 1.5;
    cursor: pointer;
}

.confirm input {
    flex-shrink: 0;
    width: 20px;
    height: 20px;
    margin-top: 1px;
    accent-color: var(--color-brand);
}

.submit-hint {
    text-align: center;
}

.done {
    justify-items: center;
    text-align: center;
}

.done-icon {
    display: grid;
    place-items: center;
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: var(--color-brand);
    color: #06291d;
}

.done-title {
    font-size: var(--text-2xl);
    font-weight: 800;
}

.done-text {
    max-width: 48ch;
    color: var(--color-text-secondary);
    line-height: 1.6;
}

.done-text strong {
    color: var(--color-text-primary);
}

.done-facts {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: var(--space-4);
}

.done-facts div {
    min-width: 150px;
    padding: 12px 16px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    background: var(--color-surface-2);
}

.done-facts dt {
    color: var(--color-text-secondary);
    font-size: var(--text-xs);
}

.done-facts dd {
    font-size: var(--text-xl);
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.done .btn--ghost {
    justify-self: center;
}

.timeline {
    display: grid;
    gap: 0;
    padding: 0;
    list-style: none;
}

.timeline li {
    position: relative;
    display: flex;
    gap: 14px;
    padding-bottom: 18px;
}

.timeline li:last-child {
    padding-bottom: 0;
}

.timeline li:not(:last-child)::before {
    position: absolute;
    top: 18px;
    bottom: 0;
    left: 8px;
    width: 2px;
    background: var(--color-border-strong);
    content: "";
}

.timeline li.is-done:not(:last-child)::before {
    background: var(--color-brand);
}

.timeline-dot {
    flex-shrink: 0;
    width: 18px;
    height: 18px;
    margin-top: 2px;
    border: 2px solid var(--color-border-strong);
    border-radius: 50%;
    background: var(--color-surface-1);
}

.timeline li.is-done .timeline-dot {
    border-color: var(--color-brand);
    background: var(--color-brand);
}

.timeline li.is-current .timeline-dot {
    border-color: var(--color-brand);
    box-shadow: 0 0 0 4px rgba(78, 203, 160, 0.2);
}

.timeline div {
    display: grid;
    gap: 2px;
}

.timeline strong {
    font-size: var(--text-sm);
}

.timeline small {
    color: var(--color-text-secondary);
    font-size: var(--text-xs);
}

.faq {
    margin-top: var(--space-10);
}

.faq-title {
    margin-bottom: var(--space-4);
    font-size: var(--text-xl);
    font-weight: 800;
}

.faq-item {
    border-bottom: 1px solid var(--color-border);
}

.faq-item summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 0;
    font-weight: 700;
    cursor: pointer;
    list-style: none;
}

.faq-item summary::-webkit-details-marker {
    display: none;
}

.faq-item summary::after {
    flex-shrink: 0;
    color: var(--color-brand);
    font-size: 20px;
    font-weight: 400;
    content: "+";
}

.faq-item[open] summary::after {
    content: "−";
}

.faq-item p {
    padding-bottom: 14px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    line-height: 1.6;
}

.visually-hidden {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}

@media (max-width: 600px) {
    .grid-2 {
        grid-template-columns: 1fr;
    }

    .purchase-head {
        flex-direction: column;
        gap: var(--space-2);
    }

    .steps {
        flex-direction: column;
        gap: 8px;
    }

    .btn {
        width: 100%;
    }

    .btn--ghost {
        justify-self: stretch;
    }
}

@media (prefers-reduced-motion: reduce) {
    .tab,
    .upload,
    .btn,
    .field input,
    .field select {
        transition: none;
    }
}
</style>
