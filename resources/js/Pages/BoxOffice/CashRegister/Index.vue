<template>
    <BackOfficeLayout title="Mis cortes de caja">
        <template #actions>
            <Link
                :href="route(hasOpenRegister ? 'boxoffice.cash.show' : 'boxoffice.cash.open')"
                class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-semibold hover:border-bo-slate"
            >
                <BoIcon name="cash" :size="16" />
                {{ hasOpenRegister ? "Ir a mi caja" : "Abrir caja" }}
            </Link>
        </template>

        <div class="mx-auto flex max-w-5xl flex-col gap-4">
            <p class="text-sm text-bo-slate">Los montos de cada corte aparecen cuando un supervisor le da el visto bueno.</p>

            <EmptyState v-if="cuts.data.length === 0" title="Sin cortes" text="Todavía no has cerrado ninguna caja." />

            <section v-else class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card" aria-label="Cortes de caja">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="border-b border-bo-line text-bo-slate">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Caja</th>
                            <th scope="col" class="px-5 py-3 font-medium">Apertura</th>
                            <th scope="col" class="px-5 py-3 font-medium">Cierre</th>
                            <th scope="col" class="px-5 py-3 font-medium">Revisión</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Registraste</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Esperado</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bo-line">
                        <tr v-for="cut in cuts.data" :key="cut.id" class="hover:bg-bo-paper">
                            <td class="px-5 py-3 font-medium">
                                <Link :href="route('boxoffice.cash.closed', cut.id)" class="hover:underline">{{ cut.name || `#${cut.id}` }}</Link>
                            </td>
                            <td class="tabular px-5 py-3 whitespace-nowrap">{{ cut.openedAt }}</td>
                            <td class="tabular px-5 py-3 whitespace-nowrap">{{ cut.closedAt }}</td>
                            <td class="px-5 py-3">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="reviewClass(cut.review.status)">{{ cut.review.label }}</span>
                            </td>
                            <td class="tabular px-5 py-3 text-right">{{ money(cut.countedCash) }}</td>
                            <td class="tabular px-5 py-3 text-right">{{ cut.result ? money(cut.result.expectedCash) : "—" }}</td>
                            <td class="tabular px-5 py-3 text-right font-semibold" :class="cut.result ? differenceClass(cut.result.difference) : 'text-bo-slate'">
                                {{ cut.result ? signedMoney(cut.result.difference) : "—" }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <Pagination :page="cuts" />
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { Link } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import EmptyState from "@/components/BoxOffice/EmptyState.vue";
import Pagination from "@/components/BoxOffice/Pagination.vue";
import { money } from "@/components/BoxOffice/format.js";

defineProps({
    cuts: { type: Object, required: true },
    hasOpenRegister: { type: Boolean, default: false },
});

function reviewClass(status) {
    return ["bg-bo-paper text-bo-pending", "bg-bo-green-soft text-bo-green-dark", "bg-bo-sold-soft text-bo-sold"][status ?? 0];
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
