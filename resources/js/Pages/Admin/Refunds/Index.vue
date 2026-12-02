<template>
    <BackOfficeLayout :title="`Reembolsos — ${event.name}`">
        <template #actions>
            <a :href="route('admin.refunds.export', event.id)" class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-medium hover:border-bo-slate">
                <BoIcon name="download" :size="16" />
                Excel
            </a>
        </template>

        <section class="mb-6 grid gap-4 sm:grid-cols-3" aria-label="Totales">
            <div v-for="item in summary" :key="item.label" class="rounded-xl border border-bo-line bg-bo-card p-5">
                <p class="text-sm text-bo-slate">{{ item.label }}</p>
                <p class="tabular mt-1 text-2xl font-semibold">{{ money(item.value) }}</p>
            </div>
        </section>

        <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Filtrar compras">
            <button
                v-for="option in filters"
                :key="option.id"
                type="button"
                class="rounded-full border px-3 py-1.5 text-sm font-medium"
                :class="filter === option.id ? 'border-bo-green bg-bo-green-soft text-bo-green-dark' : 'border-bo-line bg-bo-card text-bo-slate hover:border-bo-slate'"
                :aria-pressed="filter === option.id"
                @click="filter = option.id"
            >
                {{ option.label }} <span class="tabular">({{ option.count }})</span>
            </button>
        </div>

        <EmptyState v-if="purchases.length === 0" title="Sin compras" text="El evento no tiene compras registradas." />
        <EmptyState v-else-if="visible.length === 0" title="Sin resultados" text="No hay compras con este filtro." />
        <div v-else class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="border-b border-bo-line text-bo-slate">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Compra</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estatus</th>
                        <th scope="col" class="px-4 py-3 font-medium">Pago</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Boletos</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">A reembolsar</th>
                        <th scope="col" class="px-4 py-3 font-medium">Correo</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bo-line">
                    <template v-for="row in visible" :key="row.id">
                        <tr :class="{ 'bg-bo-paper': open === row.id }">
                            <td class="tabular px-4 py-2.5">{{ row.id }}</td>
                            <td class="px-4 py-2.5">
                                <span class="rounded px-2 py-0.5 text-xs font-semibold" :class="row.refunded ? 'bg-bo-green-soft text-bo-green-dark' : row.requested ? 'bg-bo-paper text-bo-pending' : 'text-bo-muted'">{{ row.status }}</span>
                            </td>
                            <td class="px-4 py-2.5">{{ row.payment }}</td>
                            <td class="tabular px-4 py-2.5 text-right">{{ row.tickets }}</td>
                            <td class="tabular px-4 py-2.5 text-right">{{ money(row.subtotal) }}</td>
                            <td class="px-4 py-2.5">{{ requests[row.id]?.email || row.email }}</td>
                            <td class="px-4 py-2.5 text-right">
                                <button
                                    v-if="requests[row.id]"
                                    type="button"
                                    class="rounded-lg px-2.5 py-1.5 text-sm font-medium text-bo-green-dark hover:bg-bo-green-soft"
                                    :aria-expanded="open === row.id"
                                    :aria-controls="`solicitud-${row.id}`"
                                    @click="toggle(row.id)"
                                >
                                    {{ open === row.id ? "Cerrar" : "Ver solicitud" }}
                                </button>
                            </td>
                        </tr>
                        <tr v-if="open === row.id && requests[row.id]" :id="`solicitud-${row.id}`" class="bg-bo-paper">
                            <td colspan="7" class="px-4 pb-5 pt-1">
                                <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
                                    <dl class="grid gap-x-6 gap-y-3 rounded-xl border border-bo-line bg-bo-card p-4 sm:grid-cols-2">
                                        <div v-for="item in details(requests[row.id])" :key="item.label">
                                            <dt class="text-xs text-bo-slate">{{ item.label }}</dt>
                                            <dd class="flex items-center gap-2 font-medium" :class="{ tabular: item.copy }">
                                                {{ item.value || "—" }}
                                                <button v-if="item.copy && item.value" type="button" class="rounded px-1.5 text-xs text-bo-green-dark hover:bg-bo-green-soft" @click="copy(item.value)">
                                                    {{ copied === item.value ? "Copiado" : "Copiar" }}
                                                </button>
                                            </dd>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <dt class="text-xs text-bo-slate">Documentos</dt>
                                            <dd class="mt-1 flex flex-wrap gap-2">
                                                <a
                                                    v-for="file in requests[row.id].files"
                                                    :key="file.kind"
                                                    :href="file.url"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-bo-line px-2.5 py-1.5 text-sm font-medium hover:border-bo-slate"
                                                >
                                                    <BoIcon name="file" :size="15" />
                                                    {{ fileLabels[file.kind] }}
                                                </a>
                                                <span v-if="!requests[row.id].files.length" class="text-sm text-bo-muted">Sin archivos</span>
                                            </dd>
                                        </div>
                                    </dl>

                                    <div v-if="requests[row.id].refunded" class="self-start rounded-xl border border-bo-line bg-bo-card p-4 text-sm">
                                        <p class="flex items-center gap-2 font-semibold text-bo-green-dark"><BoIcon name="check" :size="16" /> Reembolsada</p>
                                        <p class="mt-1 text-bo-slate">El cliente ve la solicitud como reembolsada{{ requests[row.id].files.some((file) => file.kind === "evidencia") ? " y puede descargar el comprobante." : "." }}</p>
                                    </div>
                                    <form v-else class="space-y-3 self-start rounded-xl border border-bo-line bg-bo-card p-4" @submit.prevent="resolve(requests[row.id])">
                                        <h3 class="font-semibold">Registrar el depósito</h3>
                                        <label class="block text-sm font-medium">
                                            <span class="mb-1.5 block">Comprobante (opcional, PDF, JPG o PNG)</span>
                                            <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm" @input="resolveForm.comprobante = $event.target.files[0] ?? null" />
                                        </label>
                                        <p v-if="resolveForm.errors.comprobante" class="text-sm text-bo-sold">{{ resolveForm.errors.comprobante }}</p>
                                        <button type="submit" class="w-full rounded-lg bg-bo-green px-4 py-2.5 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50" :disabled="resolveForm.processing">
                                            {{ resolveForm.processing ? "Guardando…" : resolveForm.comprobante ? "Subir comprobante y marcar reembolsada" : "Marcar como reembolsada" }}
                                        </button>
                                        <p class="text-xs text-bo-muted">La compra pasa a reembolsada y el cliente lo verá al consultar su solicitud.</p>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import EmptyState from "@/components/BoxOffice/EmptyState.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    event: { type: Object, required: true },
    totals: { type: Object, required: true },
    purchases: { type: Array, required: true },
    requests: { type: Object, default: () => ({}) },
});

const summary = computed(() => [
    { label: "Total vendido", value: props.totals.sold },
    { label: "Con solicitud de reembolso", value: props.totals.requested },
    { label: "Reembolsado", value: props.totals.refunded },
]);

const filter = ref("requested");
const filters = computed(() => {
    const count = (test) => props.purchases.filter(test).length;
    return [
        { id: "requested", label: "Con solicitud", count: count((row) => row.requested) },
        { id: "pending", label: "Por depositar", count: count((row) => row.requested && !row.refunded) },
        { id: "refunded", label: "Reembolsadas", count: count((row) => row.refunded) },
        { id: "all", label: "Todas", count: props.purchases.length },
    ];
});

const visible = computed(() =>
    props.purchases.filter((row) => {
        if (filter.value === "requested") return row.requested;
        if (filter.value === "pending") return row.requested && !row.refunded;
        if (filter.value === "refunded") return row.refunded;
        return true;
    }),
);

const fileLabels = { ine: "Identificación", boletos: "Boletos", evidencia: "Comprobante" };

const open = ref(null);
const resolveForm = useForm({ comprobante: null });

function toggle(id) {
    open.value = open.value === id ? null : id;
    resolveForm.reset();
    resolveForm.clearErrors();
}

function details(request) {
    return [
        { label: "Titular", value: request.holder },
        { label: "Banco", value: request.bank },
        { label: "Tarjeta", value: request.card, copy: true },
        { label: "Cuenta", value: request.account, copy: true },
        { label: "Teléfono", value: request.phone, copy: true },
        { label: "Solicitada", value: request.requestedAt },
    ].concat(request.clabe ? [{ label: "CLABE", value: request.clabe, copy: true }] : []);
}

const copied = ref(null);
async function copy(value) {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = value;
        setTimeout(() => (copied.value = null), 1500);
    } catch {
        copied.value = null;
    }
}

function resolve(request) {
    const message = resolveForm.comprobante ? "¿Subir el comprobante y marcar la compra como reembolsada?" : "¿Marcar la compra como reembolsada sin comprobante?";
    if (!window.confirm(message)) return;
    resolveForm.post(route("admin.refunds.resolve", { evento: props.event.id, solicitud: request.id }), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => resolveForm.reset(),
    });
}
</script>
