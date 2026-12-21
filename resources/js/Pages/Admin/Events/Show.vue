<template>
    <BackOfficeLayout :title="event.name">
        <template #actions>
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="event.published ? 'bg-bo-green-soft text-bo-green-dark' : 'bg-bo-paper text-bo-slate'">
                {{ event.published ? "Activo" : "Inactivo" }}
            </span>
        </template>

        <div class="grid gap-6 lg:grid-cols-[1fr_300px]">
            <div class="space-y-6">
                <section class="flex gap-5 rounded-xl border border-bo-line bg-bo-card p-5">
                    <EventThumb :src="event.image" :alt="event.name" size="sm" class="size-24" />
                    <div class="min-w-0">
                        <p class="tabular text-sm text-bo-slate">#{{ event.id }}</p>
                        <p class="font-semibold">{{ event.venue }}</p>
                        <ul class="tabular mt-2 text-sm text-bo-slate">
                            <li v-for="item in functions" :key="item">{{ item }}</li>
                        </ul>
                    </div>
                </section>

                <EventLocationForm :key="JSON.stringify(location)" :event-id="event.id" :location="location" />

                <section class="rounded-xl border border-bo-line bg-bo-card" aria-labelledby="localities-title">
                    <h2 id="localities-title" class="border-b border-bo-line px-5 py-3 font-semibold">Localidades</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-sm">
                            <thead class="text-bo-slate">
                                <tr>
                                    <th scope="col" class="px-5 py-2 font-medium">Nombre</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Precio</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Comisión taquilla</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Comisión web</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Aforo</th>
                                    <th scope="col" class="px-5 py-2"><span class="sr-only">Guardar</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-bo-line">
                                <tr v-for="row in rows" :key="row.id">
                                    <td class="px-5 py-2"><input v-model="row.name" type="text" :aria-label="`Nombre de ${row.name}`" :class="cell" /></td>
                                    <td class="px-3 py-2"><input v-model="row.price" type="number" min="0" step="0.01" aria-label="Precio" :class="[cell, 'w-28']" /></td>
                                    <td class="px-3 py-2"><input v-model="row.commission" type="number" min="0" step="0.01" aria-label="Comisión taquilla" :class="[cell, 'w-24']" /></td>
                                    <td class="px-3 py-2"><input v-model="row.webCommission" type="number" min="0" step="0.01" aria-label="Comisión web" :class="[cell, 'w-24']" /></td>
                                    <td class="px-3 py-2"><input v-model="row.capacity" type="number" min="0" aria-label="Aforo" :class="[cell, 'w-24']" /></td>
                                    <td class="px-5 py-2 text-right">
                                        <button type="button" class="rounded-lg border border-bo-line px-3 py-1.5 font-medium hover:border-bo-slate disabled:opacity-40" :disabled="!dirty(row)" @click="save(row)">Guardar</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside class="space-y-2" aria-label="Acciones del evento">
                <section class="mb-4 rounded-xl border border-bo-line bg-bo-card p-4" aria-labelledby="queue-title">
                    <h2 id="queue-title" class="font-semibold">Fila virtual</h2>
                    <template v-if="queue">
                        <p class="mt-1 text-sm text-bo-slate">
                            {{ queue.enabled ? "Para elegir asientos hay que hacer fila; el pago no pasa por ella." : "Apagada: todos entran directo a elegir asientos." }}
                        </p>
                        <dl v-if="queue.enabled" class="tabular mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div class="rounded-lg bg-bo-paper px-3 py-2">
                                <dt class="text-bo-slate">En espera</dt>
                                <dd class="text-lg font-semibold">{{ queue.waiting.toLocaleString("es-MX") }}</dd>
                            </div>
                            <div class="rounded-lg bg-bo-paper px-3 py-2">
                                <dt class="text-bo-slate">Con pase</dt>
                                <dd class="text-lg font-semibold">{{ queue.active.toLocaleString("es-MX") }}</dd>
                            </div>
                        </dl>
                        <form class="mt-3 space-y-3" @submit.prevent="saveQueue(queueForm.enabled)">
                            <label class="block text-sm">
                                <span class="font-medium">Personas por minuto</span>
                                <input v-model="queueForm.rate" type="number" min="1" max="5000" required :class="[cell, 'mt-1']" />
                            </label>
                            <p v-if="queueForm.errors.rate" class="text-sm text-bo-sold">{{ queueForm.errors.rate }}</p>
                            <div class="flex gap-2">
                                <button v-if="queue.enabled" type="submit" class="flex-1 rounded-lg border border-bo-line px-3 py-2 text-sm font-medium hover:border-bo-slate disabled:opacity-40" :disabled="queueForm.processing">
                                    Guardar ritmo
                                </button>
                                <button
                                    type="button"
                                    class="flex-1 rounded-lg px-3 py-2 text-sm font-semibold disabled:opacity-40"
                                    :class="queue.enabled ? 'border border-bo-sold text-bo-sold hover:bg-bo-sold-soft' : 'bg-bo-green text-white hover:bg-bo-green-dark'"
                                    :disabled="queueForm.processing"
                                    @click="toggleQueue"
                                >
                                    {{ queue.enabled ? "Apagar fila" : "Encender fila" }}
                                </button>
                            </div>
                        </form>
                    </template>
                    <p v-else class="mt-1 text-sm text-bo-slate">No se pudo leer la fila virtual (Redis no responde).</p>
                </section>

                <Link :href="route('admin.tickets.index', event.id)" :class="action"><BoIcon name="ticket" :size="18" /> Boletos emitidos</Link>
                <Link :href="route('admin.events.courtesies.selection', event.id)" :class="action"><BoIcon name="plus" :size="18" /> Crear cortesías</Link>
                <Link :href="route('admin.refunds.index', event.id)" :class="action"><BoIcon name="cash" :size="18" /> Reembolsos</Link>
                <a :href="route('admin.tickets.export', event.id)" :class="action"><BoIcon name="download" :size="18" /> Excel de boletos</a>
                <a :href="route('admin.events.buyers', event.id)" target="_blank" rel="noopener" :class="action"><BoIcon name="mail" :size="18" /> Lista de compradores</a>
            </aside>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { reactive, watch } from "vue";
import { Link, router, useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import EventThumb from "@/components/BoxOffice/EventThumb.vue";
import EventLocationForm from "@/components/BoxOffice/EventLocationForm.vue";

const props = defineProps({
    event: { type: Object, required: true },
    functions: { type: Array, required: true },
    localities: { type: Array, required: true },
    location: { type: Object, required: true },
    queue: { type: Object, default: null },
});

const cell = "block w-full rounded-md border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green";
const action = "flex items-center gap-3 rounded-lg border border-bo-line bg-bo-card px-4 py-3 text-sm font-medium hover:border-bo-green";

const rows = reactive(props.localities.map((locality) => ({ ...locality })));

watch(
    () => props.localities,
    (localities) => rows.splice(0, rows.length, ...localities.map((locality) => ({ ...locality }))),
);

function dirty(row) {
    const original = props.localities.find((locality) => locality.id === row.id);
    return ["name", "price", "commission", "webCommission", "capacity"].some((key) => String(original[key] ?? "") !== String(row[key] ?? ""));
}

const queueForm = useForm({ enabled: props.queue?.enabled ?? false, rate: props.queue?.rate ?? 30 });

watch(
    () => props.queue,
    (queue) => {
        if (queue) {
            queueForm.enabled = queue.enabled;
            queueForm.rate = queue.rate;
        }
    },
);

function saveQueue(enabled) {
    queueForm.enabled = enabled;
    queueForm.put(route("admin.events.queue", props.event.id), { preserveScroll: true });
}

function toggleQueue() {
    if (props.queue.enabled && !window.confirm("¿Apagar la fila virtual? Quienes esperan entrarán todos de golpe y se pierden sus lugares.")) {
        return;
    }

    saveQueue(!props.queue.enabled);
}

function save(row) {
    router.put(
        route("admin.events.localities.update", { evento: props.event.id, localidad: row.id }),
        { name: row.name, price: row.price, commission: row.commission, webCommission: row.webCommission, capacity: row.capacity === "" ? null : row.capacity },
        { preserveScroll: true },
    );
}
</script>
