<template>
    <BackOfficeLayout :title="register.open ? 'Cerrar caja' : 'Corte de caja'">
        <template #actions>
            <Link
                :href="route('boxoffice.cash.cuts')"
                class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-semibold hover:border-bo-slate print:hidden"
            >
                Mis cortes
            </Link>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-semibold hover:border-bo-slate print:hidden"
                @click="print"
            >
                <BoIcon name="printer" :size="16" />
                Imprimir
            </button>
        </template>

        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <section class="grid gap-4 rounded-xl border border-bo-line bg-bo-card p-5 sm:grid-cols-2 lg:grid-cols-4" aria-label="Datos de la caja">
                <div>
                    <p class="text-xs font-semibold tracking-wide text-bo-slate uppercase">Caja</p>
                    <p class="font-semibold">{{ register.name || `#${register.id}` }}</p>
                    <span
                        class="mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                        :class="register.open ? 'bg-bo-green-soft text-bo-green-dark' : 'bg-bo-line text-bo-slate'"
                    >
                        {{ register.open ? "Abierta" : "Cerrada" }}
                    </span>
                </div>
                <div>
                    <p class="text-xs font-semibold tracking-wide text-bo-slate uppercase">Cajero</p>
                    <p class="font-semibold">{{ register.cashier?.name }}</p>
                    <p class="text-sm text-bo-slate">{{ register.cashier?.email }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold tracking-wide text-bo-slate uppercase">Apertura</p>
                    <p class="tabular font-semibold">{{ register.openedAt }}</p>
                    <p class="tabular text-sm text-bo-slate">Fondo {{ money(register.openingAmount) }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold tracking-wide text-bo-slate uppercase">Cierre</p>
                    <template v-if="register.open">
                        <p class="text-sm text-bo-pending">Pendiente</p>
                    </template>
                    <template v-else>
                        <p class="tabular font-semibold">{{ register.closedAt }}</p>
                        <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="reviewClass">{{ register.review.label }}</span>
                    </template>
                </div>
            </section>

            <section v-if="reveal" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Totales">
                <div v-for="card in cards" :key="card.label" class="rounded-xl border bg-bo-card p-4" :class="card.strong ? 'border-bo-green' : 'border-bo-line'">
                    <p class="text-sm text-bo-slate">{{ card.label }}</p>
                    <p class="tabular mt-1 text-2xl font-semibold">{{ money(card.value) }}</p>
                    <p v-if="card.hint" class="text-xs text-bo-slate">{{ card.hint }}</p>
                </div>
            </section>

            <section v-if="reveal" class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card" aria-labelledby="purchases-title">
                <div class="flex items-center justify-between border-b border-bo-line px-5 py-3">
                    <h2 id="purchases-title" class="font-semibold">Compras de la caja</h2>
                    <p class="tabular text-sm text-bo-slate">{{ totals.purchases }} compras · {{ totals.tickets }} boletos</p>
                </div>
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="border-b border-bo-line text-bo-slate">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Folio</th>
                            <th scope="col" class="px-5 py-3 font-medium">Hora</th>
                            <th scope="col" class="px-5 py-3 font-medium">Evento</th>
                            <th scope="col" class="px-5 py-3 font-medium">Forma de pago</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Boletos</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bo-line">
                        <tr v-for="purchase in purchases" :key="purchase.id">
                            <td class="tabular px-5 py-3 font-medium">{{ purchase.id }}</td>
                            <td class="tabular px-5 py-3 whitespace-nowrap">{{ purchase.date }}</td>
                            <td class="px-5 py-3">{{ purchase.event }}</td>
                            <td class="px-5 py-3">{{ purchase.typeLabel }}</td>
                            <td class="tabular px-5 py-3 text-right">
                                {{ purchase.tickets }}
                                <span v-if="purchase.courtesies" class="text-xs text-bo-slate">({{ purchase.courtesies }} cortesía{{ purchase.courtesies === 1 ? "" : "s" }})</span>
                            </td>
                            <td class="tabular px-5 py-3 text-right font-semibold">{{ money(purchase.total) }}</td>
                        </tr>
                        <tr v-if="!purchases.length">
                            <td colspan="6" class="px-5 py-8 text-center text-bo-slate">Todavía no hay ventas en esta caja.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="purchases.length" class="border-t border-bo-line font-semibold">
                        <tr>
                            <td colspan="4" class="px-5 py-3">Total vendido</td>
                            <td class="tabular px-5 py-3 text-right">{{ totals.tickets }}</td>
                            <td class="tabular px-5 py-3 text-right">{{ money(totals.sales) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            <section v-if="!register.open" class="grid gap-3 rounded-xl border border-bo-line bg-bo-card p-5 sm:grid-cols-3" aria-label="Resultado del cierre">
                <div v-if="reveal">
                    <p class="text-sm text-bo-slate">Efectivo esperado</p>
                    <p class="tabular text-xl font-semibold">{{ money(totals.expectedCash) }}</p>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">{{ reveal ? "Efectivo contado" : "Efectivo que registraste" }}</p>
                    <p class="tabular text-xl font-semibold">{{ money(register.countedCash) }}</p>
                </div>
                <div v-if="reveal">
                    <p class="text-sm text-bo-slate">Diferencia</p>
                    <p class="tabular text-xl font-semibold" :class="differenceClass(register.difference)">{{ signedMoney(register.difference) }}</p>
                </div>
                <p v-else class="self-center text-sm text-bo-slate sm:col-span-2">
                    Verás cuánto debía haber en caja y la diferencia cuando un supervisor dé el visto bueno a tu corte.
                </p>
                <p v-if="register.closingComment" class="text-sm text-bo-slate sm:col-span-3">Comentario: {{ register.closingComment }}</p>
                <div class="rounded-lg border px-4 py-3 text-sm sm:col-span-3" :class="reviewBoxClass">
                    <p class="font-semibold">{{ register.review.label }}</p>
                    <p v-if="register.review.by" class="text-bo-slate">{{ register.review.by.name }} · {{ register.review.at }}</p>
                    <p v-else class="text-bo-slate">Un administrador revisará este corte.</p>
                    <p v-if="register.review.observation" class="mt-1">{{ register.review.observation }}</p>
                    <div v-if="register.review.answer" class="mt-3 border-t border-bo-line pt-3">
                        <p class="font-semibold">Tu respuesta</p>
                        <p class="text-bo-slate">{{ register.review.answeredAt }}</p>
                        <p class="mt-1 whitespace-pre-line">{{ register.review.answer }}</p>
                    </div>
                </div>

                <form v-if="register.review.canAnswer" class="flex flex-col gap-3 sm:col-span-3 print:hidden" @submit.prevent="answer">
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Tu respuesta
                        <span class="font-normal text-bo-slate">Explica cómo atendiste la observación. Al enviarla, tu corte se revisa de nuevo.</span>
                        <textarea
                            v-model="answerForm.respuesta"
                            rows="3"
                            maxlength="1000"
                            required
                            class="rounded-lg border-bo-line text-sm font-normal focus:border-bo-green focus:ring-bo-green"
                            :aria-invalid="!!answerForm.errors.respuesta"
                        />
                        <span v-if="answerForm.errors.respuesta" class="text-xs font-normal text-bo-sold" role="alert">{{ answerForm.errors.respuesta }}</span>
                    </label>
                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="rounded-lg bg-bo-ink px-5 py-2.5 font-semibold text-white hover:bg-bo-ink-2 disabled:opacity-50"
                            :disabled="answerForm.processing || answerForm.respuesta.trim().length < 3"
                        >
                            {{ answerForm.processing ? "Enviando…" : "Marcar como atendida" }}
                        </button>
                    </div>
                </form>
            </section>

            <form v-else class="flex flex-col gap-5 rounded-xl border border-bo-line bg-bo-card p-5 print:hidden" @submit.prevent="close">
                <div>
                    <h2 class="text-lg font-semibold">Cierre de caja</h2>
                    <p class="text-sm text-bo-slate">
                        Cuenta todo el efectivo físico de la caja, incluido el fondo inicial, y registra el total. Un supervisor revisa el corte; cuando le dé el visto bueno
                        podrás ver el resultado en Mis cortes.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Efectivo en caja
                        <span class="relative">
                            <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-bo-slate">$</span>
                            <input
                                v-model="form.efectivo_contado"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                                required
                                class="tabular w-full rounded-lg border-bo-line py-2.5 pl-7 text-base font-normal focus:border-bo-green focus:ring-bo-green"
                                :aria-invalid="!!form.errors.efectivo_contado"
                            />
                        </span>
                        <span v-if="form.errors.efectivo_contado" class="text-xs font-normal text-bo-sold" role="alert">{{ form.errors.efectivo_contado }}</span>
                    </label>
                </div>

                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Comentario <span class="font-normal text-bo-slate">(opcional)</span>
                    <textarea v-model="form.comentario" rows="2" maxlength="500" class="rounded-lg border-bo-line text-sm font-normal focus:border-bo-green focus:ring-bo-green" />
                </label>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                    <Link :href="route('boxoffice.tickets.index')" class="rounded-lg border border-bo-line px-4 py-2.5 text-center font-semibold hover:border-bo-slate">
                        Seguir vendiendo
                    </Link>
                    <button
                        type="submit"
                        class="rounded-lg bg-bo-ink px-5 py-2.5 font-semibold text-white hover:bg-bo-ink-2 disabled:opacity-50"
                        :disabled="form.processing || form.efectivo_contado === ''"
                    >
                        {{ form.processing ? "Cerrando…" : "Cerrar caja" }}
                    </button>
                </div>
            </form>

            <div v-if="!register.open" class="flex justify-end print:hidden">
                <Link :href="route('boxoffice.cash.open')" class="rounded-lg bg-bo-green px-5 py-2.5 font-semibold text-white hover:bg-bo-green-dark">
                    Abrir nueva caja
                </Link>
            </div>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    register: { type: Object, required: true },
    purchases: { type: Array, default: () => [] },
    totals: { type: Object, required: true },
    reveal: { type: Boolean, default: false },
});

const form = useForm({ efectivo_contado: "", comentario: "" });
const answerForm = useForm({ respuesta: "" });

function answer() {
    answerForm.post(route("boxoffice.cash.respond", props.register.id), { preserveScroll: true, onSuccess: () => answerForm.reset() });
}

const reviewClass = computed(() => ["bg-bo-paper text-bo-pending", "bg-bo-green-soft text-bo-green-dark", "bg-bo-sold-soft text-bo-sold"][props.register.review?.status ?? 0]);
const reviewBoxClass = computed(() => ["border-bo-line bg-bo-paper", "border-bo-green bg-bo-green-soft", "border-bo-sold bg-bo-sold-soft"][props.register.review?.status ?? 0]);

const cards = computed(() => [
    { label: "Efectivo", value: props.totals.cash },
    { label: "Terminal", value: props.totals.terminal },
    { label: "Transferencia", value: props.totals.transfer },
    { label: "Efectivo esperado en caja", value: props.totals.expectedCash, hint: "Fondo inicial + ventas en efectivo", strong: true },
]);

function signedMoney(value) {
    const amount = Number(value ?? 0);
    return `${amount > 0 ? "+" : amount < 0 ? "−" : ""}${money(Math.abs(amount))}`;
}

function differenceClass(value) {
    const amount = Number(value ?? 0);
    return amount === 0 ? "text-bo-green-dark" : amount < 0 ? "text-bo-sold" : "text-bo-pending";
}

function close() {
    if (!window.confirm(`¿Cerrar la caja con ${money(Number(form.efectivo_contado))} en efectivo? Ya no podrás vender con ella.`)) return;
    form.post(route("boxoffice.cash.close"), { preserveScroll: true });
}

function print() {
    window.print();
}
</script>
