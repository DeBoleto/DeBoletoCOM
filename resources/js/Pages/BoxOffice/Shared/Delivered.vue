<template>
    <BackOfficeLayout :title="`${title} — ${event.name}`">
        <div class="mx-auto max-w-3xl">
            <div class="bo-stub border border-bo-line" :style="{ '--stub-cut': 'calc(100% - 88px)' }">
                <div class="p-8 text-center">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-bo-green-soft text-bo-green-dark">
                        <BoIcon name="check" :size="26" />
                    </span>
                    <h2 class="mt-4 text-2xl font-semibold">{{ title }}</h2>
                    <p class="mt-1 text-bo-slate">{{ event.name }}: {{ tickets }} {{ tickets === 1 ? "boleto" : "boletos" }}</p>
                </div>
                <div class="bo-perforation" />
                <div class="flex items-center justify-between px-8 py-5">
                    <span class="text-sm text-bo-slate">Folio de compra</span>
                    <span class="tabular text-2xl font-semibold tracking-wide">{{ purchaseId }}</span>
                </div>
            </div>

            <div class="mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-bo-line bg-bo-card p-5">
                <label v-if="Object.keys(formats).length" class="mr-auto text-sm font-medium">
                    <span class="mb-1.5 block">Formato de impresión</span>
                    <select v-model="format" class="rounded-lg border-bo-line py-2 pr-9 text-sm focus:border-bo-green focus:ring-bo-green">
                        <option v-for="(label, id) in formats" :key="id" :value="Number(id)">{{ label }}</option>
                    </select>
                </label>
                <a
                    :href="printUrl"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg bg-bo-ink px-4 py-2.5 font-semibold text-white hover:bg-bo-ink-2"
                    @click="delivered.add('print')"
                >
                    <BoIcon name="printer" :size="18" />
                    Imprimir boletos
                </a>
            </div>

            <section v-if="digitalRoute || zipRoute || whatsappRoute" class="mt-3 grid gap-3 sm:grid-cols-3" aria-label="Entrega digital">
                <a
                    v-if="digitalRoute"
                    :href="route(digitalRoute, event.id)"
                    class="flex flex-col items-start gap-2 rounded-xl border border-bo-line bg-bo-card p-4 hover:border-bo-green"
                    @click="delivered.add('digital')"
                >
                    <BoIcon name="download" />
                    <span class="font-semibold">PDF digital</span>
                    <span class="text-sm text-bo-slate">Todos los boletos en un solo archivo.</span>
                </a>
                <a
                    v-if="zipRoute"
                    :href="route(zipRoute, event.id)"
                    class="flex flex-col items-start gap-2 rounded-xl border border-bo-line bg-bo-card p-4 hover:border-bo-green"
                    @click="delivered.add('zip')"
                >
                    <BoIcon name="file" />
                    <span class="font-semibold">ZIP con un PDF por boleto</span>
                    <span class="text-sm text-bo-slate">Para repartir cada cortesía por separado.</span>
                </a>
                <form v-if="whatsappRoute" class="flex flex-col gap-2 rounded-xl border border-bo-line bg-bo-card p-4" @submit.prevent="sendWhatsApp">
                    <label for="phone" class="flex items-center gap-2 font-semibold">
                        <BoIcon name="phone" />
                        Enviar por WhatsApp
                    </label>
                    <input
                        id="phone"
                        v-model="phone"
                        v-digits
                        type="tel"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="10"
                        placeholder="10 dígitos"
                        class="tabular rounded-lg border-bo-line py-2 text-sm focus:border-bo-green focus:ring-bo-green"
                        :aria-invalid="!!whatsapp.error"
                    />
                    <p class="text-xs text-bo-slate">Le llega el enlace a sus boletos digitales, como en las compras en línea.</p>
                    <p v-if="whatsapp.error" class="text-sm text-bo-sold" role="alert">{{ whatsapp.error }}</p>
                    <p v-if="whatsapp.sent" class="text-sm text-bo-green-dark" role="status">Enviado a {{ whatsapp.sent }}.</p>
                    <button
                        type="submit"
                        class="rounded-lg bg-bo-ink px-3 py-2 text-sm font-semibold text-white hover:bg-bo-ink-2 disabled:opacity-50"
                        :disabled="whatsapp.sending || phoneDigits.length !== 10"
                    >
                        {{ whatsapp.sending ? "Enviando…" : "Enviar" }}
                    </button>
                </form>
            </section>

            <div class="mt-8 flex items-center justify-between border-t border-bo-line pt-6">
                <p class="text-sm" :class="delivered.size ? 'text-bo-slate' : 'text-bo-pending'">
                    {{ delivered.size ? "Boletos entregados." : digitalRoute || zipRoute || whatsappRoute ? "Entrega los boletos antes de finalizar." : "Imprime los boletos antes de finalizar." }}
                </p>
                <Link
                    :href="route(finishRoute, event.id)"
                    method="post"
                    as="button"
                    class="rounded-lg bg-bo-green px-5 py-2.5 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50"
                    :disabled="!delivered.size"
                >
                    Finalizar
                </Link>
            </div>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed, reactive, ref } from "vue";
import { Link } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";

const props = defineProps({
    title: { type: String, required: true },
    event: { type: Object, required: true },
    purchaseId: { type: Number, required: true },
    tickets: { type: Number, required: true },
    printRoute: { type: String, required: true },
    finishRoute: { type: String, required: true },
    formats: { type: Object, default: () => ({}) },
    defaultFormat: { type: Number, default: null },
    digitalRoute: { type: String, default: null },
    zipRoute: { type: String, default: null },
    whatsappRoute: { type: String, default: null },
});

const delivered = reactive(new Set());
const format = ref(props.defaultFormat && props.formats[props.defaultFormat] ? props.defaultFormat : Number(Object.keys(props.formats)[0]) || null);
const phone = ref("");
const whatsapp = reactive({ sending: false, error: "", sent: "" });

const printUrl = computed(() => route(props.printRoute, format.value ? { evento: props.event.id, formato: format.value } : { evento: props.event.id }));
const phoneDigits = computed(() => phone.value.replace(/\D/g, ""));

function csrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : "";
}

async function sendWhatsApp() {
    whatsapp.sending = true;
    whatsapp.error = "";
    whatsapp.sent = "";

    try {
        const response = await fetch(route(props.whatsappRoute, props.event.id), {
            method: "POST",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({ telefono: phoneDigits.value }),
        });
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            whatsapp.error = data.errors?.telefono?.[0] ?? data.message ?? "No se pudo enviar el mensaje.";
            return;
        }

        whatsapp.sent = phoneDigits.value;
        delivered.add("whatsapp");
    } catch {
        whatsapp.error = "Sin conexión con el servidor. Intenta de nuevo.";
    } finally {
        whatsapp.sending = false;
    }
}
</script>
