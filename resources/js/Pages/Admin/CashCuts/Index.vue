<template>
    <BackOfficeLayout title="Cortes de caja">
        <form class="mb-5 flex flex-wrap items-end gap-3 rounded-xl border border-bo-line bg-bo-card p-3" @submit.prevent="apply">
            <div class="flex rounded-lg border border-bo-line p-0.5 text-sm" role="radiogroup" aria-label="Periodo">
                <button
                    v-for="option in modes"
                    :key="option.value"
                    type="button"
                    role="radio"
                    :aria-checked="mode === option.value"
                    class="rounded-md px-3 py-1.5 font-medium"
                    :class="mode === option.value ? 'bg-bo-green text-white' : 'text-bo-slate hover:text-bo-ink'"
                    @click="mode = option.value"
                >
                    {{ option.label }}
                </button>
            </div>
            <label class="text-xs text-bo-slate">
                Filtrar por
                <select v-model="dateFilter" class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green">
                    <option value="cierre">Fecha de cierre</option>
                    <option value="apertura">Fecha de apertura</option>
                </select>
            </label>
            <label class="text-xs text-bo-slate">
                {{ mode === "day" ? "Día" : "Desde" }}
                <input v-model="from" type="date" :max="filters.hoy" required class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green" />
            </label>
            <label v-if="mode === 'range'" class="text-xs text-bo-slate">
                Hasta
                <input v-model="to" type="date" :min="from" :max="filters.hoy" required class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green" />
            </label>
            <label class="text-xs text-bo-slate">
                Cajero
                <select v-model="cashier" class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green">
                    <option :value="null">Todos</option>
                    <option v-for="person in cashiers" :key="person.id" :value="person.id">{{ person.name }}</option>
                </select>
            </label>
            <label class="text-xs text-bo-slate">
                Estado
                <select v-model="status" class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green">
                    <option :value="null">Todos</option>
                    <option value="pendiente">Pendiente de revisión</option>
                    <option value="visto-bueno">Visto bueno</option>
                    <option value="observacion">Con observación</option>
                    <option v-if="dateFilter === 'apertura'" value="abierta">Caja abierta</option>
                </select>
            </label>
            <button type="submit" class="rounded-lg bg-bo-ink px-4 py-2 text-sm font-semibold text-white hover:bg-bo-ink-2">Ver cortes</button>
            <button v-if="!isToday" type="button" class="rounded-lg px-3 py-2 text-sm font-medium text-bo-slate hover:text-bo-ink" @click="goToday">Hoy</button>
        </form>

        <section class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6" aria-label="Totales del periodo">
            <div v-for="card in cards" :key="card.label" class="rounded-xl border border-bo-line bg-bo-card p-4">
                <p class="text-sm text-bo-slate">{{ card.label }}</p>
                <p class="tabular mt-1 text-xl font-semibold" :class="card.tone">{{ card.value }}</p>
            </div>
        </section>

        <EmptyState
            v-if="cuts.length === 0"
            title="Sin cortes"
            :text="filters.fecha === 'apertura' ? 'No hay cajas abiertas en este periodo con esos filtros.' : 'No hay cajas cerradas en este periodo con esos filtros.'"
        />

        <div v-else class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card">
            <table class="w-full min-w-[1080px] text-left text-sm">
                <thead class="border-b border-bo-line text-bo-slate">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Caja</th>
                        <th scope="col" class="px-4 py-3 font-medium">Cajero</th>
                        <th scope="col" class="px-4 py-3 font-medium">Apertura / cierre</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Efectivo</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Terminal</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Transferencia</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Esperado</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Contado</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Diferencia</th>
                        <th scope="col" class="px-4 py-3 font-medium">Revisión</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bo-line">
                    <tr v-for="cut in cuts" :key="cut.id">
                        <td class="px-4 py-3">
                            <p class="font-medium">{{ cut.name || `Caja ${cut.id}` }}</p>
                            <p class="tabular text-xs text-bo-slate">Corte #{{ cut.id }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <p class="font-medium">{{ cut.cashier?.name }}</p>
                            <p class="text-xs text-bo-slate">{{ cut.cashier?.email }}</p>
                        </td>
                        <td class="tabular px-4 py-3 whitespace-nowrap">
                            <p>{{ cut.openedAt }}</p>
                            <p class="text-xs text-bo-slate">{{ cut.closedAt ?? "Sin cerrar" }}</p>
                        </td>
                        <td class="tabular px-4 py-3 text-right">{{ money(cut.cash) }}</td>
                        <td class="tabular px-4 py-3 text-right">{{ money(cut.terminal) }}</td>
                        <td class="tabular px-4 py-3 text-right">{{ money(cut.transfer) }}</td>
                        <td class="tabular px-4 py-3 text-right">{{ money(cut.expectedCash) }}</td>
                        <td class="tabular px-4 py-3 text-right">{{ cut.open ? "—" : money(cut.counted) }}</td>
                        <td class="tabular px-4 py-3 text-right font-semibold" :class="differenceClass(cut.difference)">{{ cut.open ? "—" : signedMoney(cut.difference) }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap" :class="badgeClass(cut)">{{ cut.review.label }}</span>
                            <p v-if="cut.review.observation" class="mt-1 max-w-56 truncate text-xs text-bo-slate" :title="cut.review.observation">{{ cut.review.observation }}</p>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <Link :href="route('admin.cash-cuts.show', cut.id)" class="inline-flex rounded-lg border border-bo-line px-3 py-1.5 text-sm font-semibold whitespace-nowrap hover:border-bo-slate">
                                {{ !cut.open && cut.review.status === 0 ? "Revisar" : "Ver corte" }}
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { Link, router } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import EmptyState from "@/components/BoxOffice/EmptyState.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    cuts: { type: Array, required: true },
    summary: { type: Object, required: true },
    cashiers: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const modes = [
    { value: "day", label: "Un día" },
    { value: "range", label: "Rango de fechas" },
];
const mode = ref(props.filters.desde === props.filters.hasta ? "day" : "range");
const from = ref(props.filters.desde);
const to = ref(props.filters.hasta);
const cashier = ref(props.filters.cajero);
const status = ref(props.filters.estado);
const dateFilter = ref(props.filters.fecha);

watch(dateFilter, (value) => {
    if (value === "cierre" && status.value === "abierta") status.value = null;
});

const isToday = computed(() => props.filters.desde === props.filters.hoy && props.filters.hasta === props.filters.hoy);

const cards = computed(() => [
    { label: "Cortes", value: `${props.summary.cuts}${props.summary.open ? ` (${props.summary.open} abiertas)` : ""}` },
    { label: "Por revisar", value: props.summary.pending, tone: props.summary.pending ? "text-bo-pending" : "" },
    { label: "Ventas", value: money(props.summary.sales) },
    { label: "Efectivo", value: money(props.summary.cash) },
    { label: "Terminal y transferencia", value: money(props.summary.terminal + props.summary.transfer) },
    { label: "Diferencias", value: signedMoney(props.summary.difference), tone: differenceClass(props.summary.difference) },
]);

function apply() {
    router.get(
        route("admin.cash-cuts.index"),
        {
            desde: from.value,
            hasta: mode.value === "range" ? to.value : undefined,
            cajero: cashier.value ?? undefined,
            estado: status.value ?? undefined,
            fecha: dateFilter.value === "cierre" ? undefined : dateFilter.value,
        },
        { preserveScroll: true },
    );
}

function goToday() {
    router.get(route("admin.cash-cuts.index"));
}

function signedMoney(value) {
    const amount = Number(value ?? 0);
    return `${amount > 0 ? "+" : amount < 0 ? "−" : ""}${money(Math.abs(amount))}`;
}

function differenceClass(value) {
    const amount = Number(value ?? 0);
    return amount === 0 ? "text-bo-green-dark" : amount < 0 ? "text-bo-sold" : "text-bo-pending";
}

function badgeClass(cut) {
    if (cut.open) return "bg-bo-paper text-bo-slate";
    return ["bg-bo-paper text-bo-pending", "bg-bo-green-soft text-bo-green-dark", "bg-bo-sold-soft text-bo-sold"][cut.review.status] ?? "";
}
</script>
