<template>
    <BackOfficeLayout :title="`Corte de caja #${cut.id}`">
        <template #actions>
            <Link :href="route('admin.cash-cuts.index')" class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-semibold hover:border-bo-slate">
                Todos los cortes
            </Link>
        </template>

        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <section class="grid gap-4 rounded-xl border border-bo-line bg-bo-card p-5 sm:grid-cols-2 lg:grid-cols-4" aria-label="Datos de la caja">
                <div>
                    <p class="text-sm text-bo-slate">Caja</p>
                    <p class="font-semibold">{{ cut.name || `Caja ${cut.id}` }}</p>
                    <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="badgeClass">{{ cut.review.label }}</span>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">Cajero</p>
                    <p class="font-semibold">{{ cut.cashier?.name }}</p>
                    <p class="text-sm text-bo-slate">{{ cut.cashier?.email }}</p>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">Apertura</p>
                    <p class="tabular font-semibold">{{ cut.openedAt }}</p>
                    <p class="tabular text-sm text-bo-slate">Fondo {{ money(cut.opening) }}</p>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">Cierre</p>
                    <p class="tabular font-semibold">{{ cut.closedAt ?? "La caja sigue abierta" }}</p>
                </div>
                <p v-if="cut.openingComment" class="text-sm text-bo-slate sm:col-span-2 lg:col-span-4">Comentario de apertura: {{ cut.openingComment }}</p>
            </section>

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Totales">
                <div v-for="card in cards" :key="card.label" class="rounded-xl border bg-bo-card p-4" :class="card.strong ? 'border-bo-green' : 'border-bo-line'">
                    <p class="text-sm text-bo-slate">{{ card.label }}</p>
                    <p class="tabular mt-1 text-2xl font-semibold">{{ money(card.value) }}</p>
                </div>
            </section>

            <section v-if="!cut.open" class="grid gap-3 rounded-xl border border-bo-line bg-bo-card p-5 sm:grid-cols-3" aria-label="Resultado del cierre">
                <div>
                    <p class="text-sm text-bo-slate">Efectivo esperado</p>
                    <p class="tabular text-xl font-semibold">{{ money(cut.expectedCash) }}</p>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">Efectivo contado por el cajero</p>
                    <p class="tabular text-xl font-semibold">{{ money(cut.counted) }}</p>
                </div>
                <div>
                    <p class="text-sm text-bo-slate">Diferencia</p>
                    <p class="tabular text-xl font-semibold" :class="differenceClass(cut.difference)">{{ signedMoney(cut.difference) }}</p>
                </div>
                <p v-if="cut.closingComment" class="text-sm text-bo-slate sm:col-span-3">Comentario del cajero: {{ cut.closingComment }}</p>
            </section>

            <section class="rounded-xl border border-bo-line bg-bo-card p-5" aria-labelledby="review-title">
                <h2 id="review-title" class="text-lg font-semibold">Revisión</h2>

                <p v-if="cut.open" class="mt-1 text-sm text-bo-slate">La caja sigue abierta. Podrás revisarla cuando el cajero la cierre.</p>
                <template v-else>
                    <div v-if="cut.review.by" class="mt-3 rounded-lg border px-4 py-3 text-sm" :class="boxClass">
                        <p class="font-semibold">{{ cut.review.label }}</p>
                        <p class="text-bo-slate">{{ cut.review.by }} · {{ cut.review.at }}</p>
                        <p v-if="cut.review.observation" class="mt-1">{{ cut.review.observation }}</p>
                        <div v-if="cut.review.answer" class="mt-3 border-t border-bo-line pt-3">
                            <p class="font-semibold">Respuesta del cajero</p>
                            <p class="text-bo-slate">{{ cut.review.answeredAt }}</p>
                            <p class="mt-1 whitespace-pre-line">{{ cut.review.answer }}</p>
                        </div>
                    </div>
                    <p v-else class="mt-1 text-sm text-bo-slate">Este corte todavía no tiene revisión.</p>

                    <p v-if="cut.ownCut" class="mt-4 text-sm text-bo-pending">Es tu propio corte; lo debe revisar otra persona.</p>

                    <form v-else-if="cut.canReview" class="mt-4 flex flex-col gap-3" @submit.prevent>
                        <label class="flex flex-col gap-1.5 text-sm font-semibold">
                            {{ cut.review.status === 0 ? "Comentario u observación" : "Nuevo comentario u observación" }}
                            <span class="font-normal text-bo-slate">Opcional para el visto bueno; obligatorio para aplicar una observación.</span>
                            <textarea
                                v-model="text"
                                rows="3"
                                maxlength="1000"
                                class="rounded-lg border-bo-line text-sm font-normal focus:border-bo-green focus:ring-bo-green"
                                :aria-invalid="!!errors.observacion"
                            />
                            <span v-if="errors.observacion" class="text-xs font-normal text-bo-sold" role="alert">{{ errors.observacion }}</span>
                            <span v-else-if="errors.comentario" class="text-xs font-normal text-bo-sold" role="alert">{{ errors.comentario }}</span>
                        </label>
                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button
                                type="button"
                                class="rounded-lg border border-bo-sold px-4 py-2.5 font-semibold text-bo-sold hover:bg-bo-sold-soft disabled:opacity-50"
                                :disabled="busy || !text.trim()"
                                @click="submit('admin.cash-cuts.observe', { observacion: text })"
                            >
                                Aplicar observación
                            </button>
                            <button
                                type="button"
                                class="rounded-lg bg-bo-green px-5 py-2.5 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50"
                                :disabled="busy"
                                @click="submit('admin.cash-cuts.approve', { comentario: text })"
                            >
                                Dar visto bueno
                            </button>
                        </div>
                    </form>
                </template>
            </section>

            <section class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card" aria-labelledby="purchases-title">
                <div class="flex items-center justify-between border-b border-bo-line px-5 py-3">
                    <h2 id="purchases-title" class="font-semibold">Compras de la caja</h2>
                    <p class="tabular text-sm text-bo-slate">{{ totals.purchases }} compras, {{ totals.tickets }} boletos</p>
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
                            <td class="tabular px-5 py-3 text-right">{{ purchase.tickets }}</td>
                            <td class="tabular px-5 py-3 text-right font-semibold">{{ money(purchase.total) }}</td>
                        </tr>
                        <tr v-if="!purchases.length">
                            <td colspan="6" class="px-5 py-8 text-center text-bo-slate">Esta caja no tiene ventas.</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed, ref } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    cut: { type: Object, required: true },
    purchases: { type: Array, required: true },
    totals: { type: Object, required: true },
});

const page = usePage();
const errors = computed(() => page.props.errors ?? {});
const text = ref("");
const busy = ref(false);

const cards = computed(() => [
    { label: "Efectivo", value: props.cut.cash },
    { label: "Terminal", value: props.cut.terminal },
    { label: "Transferencia", value: props.cut.transfer },
    { label: "Total vendido", value: props.cut.sales, strong: true },
]);

const tones = [
    ["bg-bo-paper text-bo-pending", "border-bo-line bg-bo-paper"],
    ["bg-bo-green-soft text-bo-green-dark", "border-bo-green bg-bo-green-soft"],
    ["bg-bo-sold-soft text-bo-sold", "border-bo-sold bg-bo-sold-soft"],
];
const badgeClass = computed(() => (props.cut.open ? "bg-bo-paper text-bo-slate" : tones[props.cut.review.status]?.[0]));
const boxClass = computed(() => tones[props.cut.review.status]?.[1]);

function submit(name, data) {
    busy.value = true;
    router.post(route(name, props.cut.id), data, {
        preserveScroll: true,
        onSuccess: () => (text.value = ""),
        onFinish: () => (busy.value = false),
    });
}

function signedMoney(value) {
    const amount = Number(value ?? 0);
    return `${amount > 0 ? "+" : amount < 0 ? "−" : ""}${money(Math.abs(amount))}`;
}

function differenceClass(value) {
    const amount = Number(value ?? 0);
    return amount === 0 ? "text-bo-green-dark" : amount < 0 ? "text-bo-sold" : "text-bo-pending";
}
</script>
