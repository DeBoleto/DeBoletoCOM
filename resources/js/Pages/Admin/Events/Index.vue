<template>
    <BackOfficeLayout title="Eventos">
        <template #actions>
            <Link v-if="canCreate" :href="route('admin.events.create')" class="inline-flex items-center gap-2 rounded-lg bg-bo-green px-3 py-2 text-sm font-semibold text-white hover:bg-bo-green-dark">
                <BoIcon name="plus" :size="16" />
                Nuevo evento
            </Link>
        </template>

        <div class="mb-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <form class="relative w-full sm:w-96" @submit.prevent="router.get(route('admin.events.index'), { buscar: search || undefined }, { preserveState: true, replace: true })">
                <label for="search" class="sr-only">Buscar evento</label>
                <BoIcon name="search" :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-bo-muted" />
                <input id="search" v-model.trim="search" type="search" placeholder="Nombre o id del evento" class="block w-full rounded-lg border-bo-line bg-bo-card py-2.5 pl-10 focus:border-bo-green focus:ring-bo-green" />
            </form>

            <fieldset class="flex flex-wrap items-end gap-3 rounded-xl border border-bo-line bg-bo-card p-3">
                <legend class="sr-only">Descargar ventas en CSV</legend>
                <div class="flex rounded-lg border border-bo-line p-0.5 text-sm" role="radiogroup" aria-label="Periodo del CSV">
                    <button
                        v-for="option in csvModes"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="csvMode === option.value"
                        class="rounded-md px-3 py-1.5 font-medium"
                        :class="csvMode === option.value ? 'bg-bo-green text-white' : 'text-bo-slate hover:text-bo-ink'"
                        @click="csvMode = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <label class="text-xs text-bo-slate">
                    {{ csvMode === "day" ? "Día" : "Desde" }}
                    <input v-model="csvFrom" type="date" :max="today" class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green" />
                </label>
                <label v-if="csvMode === 'range'" class="text-xs text-bo-slate">
                    Hasta
                    <input v-model="csvTo" type="date" :min="csvFrom" :max="today" class="mt-1 block rounded-lg border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green" />
                </label>
                <a
                    :href="csvUrl ?? undefined"
                    :aria-disabled="!csvUrl"
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold"
                    :class="csvUrl ? 'bg-bo-green text-white hover:bg-bo-green-dark' : 'pointer-events-none bg-bo-paper text-bo-muted'"
                    target="_blank"
                    rel="noopener"
                >
                    <BoIcon name="download" :size="16" />
                    Descargar CSV de ventas
                </a>
            </fieldset>

            <button type="button" class="inline-flex items-center justify-center gap-2 rounded-lg border border-bo-sold/40 bg-bo-card px-3 py-2 text-sm font-semibold text-bo-sold hover:bg-bo-sold-soft" @click="openFolio">
                <BoIcon name="close" :size="16" />
                Eliminar folio
            </button>
        </div>

        <dialog
            ref="folioDialog"
            class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-bo-line bg-bo-paper p-0 text-bo-ink shadow-2xl backdrop:bg-bo-ink/60"
            aria-labelledby="folio-dialog-title"
            @close="resetFolio"
        >
            <div class="flex items-center justify-between gap-3 border-b border-bo-line bg-bo-card px-5 py-4">
                <h2 id="folio-dialog-title" class="text-lg font-semibold">Eliminar folio de compra</h2>
                <button type="button" class="rounded-md p-1.5 text-bo-slate hover:bg-bo-paper hover:text-bo-ink" aria-label="Cerrar" @click="folioDialog.close()">
                    <BoIcon name="close" :size="20" />
                </button>
            </div>

            <form v-if="!folioInfo" class="space-y-4 p-5" @submit.prevent="lookupFolio">
                <label class="block text-sm text-bo-slate">
                    Folio de compra
                    <input v-model.trim="folio" type="text" inputmode="numeric" pattern="[0-9]+" required autofocus class="tabular mt-1 block w-full rounded-lg border-bo-line py-2 focus:border-bo-green focus:ring-bo-green" />
                </label>
                <p v-if="folioError" class="text-sm text-bo-sold" role="alert">{{ folioError }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium text-bo-slate hover:text-bo-ink" @click="folioDialog.close()">Cancelar</button>
                    <button type="submit" :disabled="folioBusy" class="rounded-lg bg-bo-ink px-3 py-2 text-sm font-semibold text-white disabled:opacity-60">Buscar compra</button>
                </div>
            </form>

            <div v-else class="space-y-4 p-5">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                    <dt class="text-bo-slate">Folio</dt>
                    <dd class="tabular font-medium">{{ folioInfo.id }}</dd>
                    <dt class="text-bo-slate">Evento</dt>
                    <dd class="font-medium">{{ folioInfo.event ?? "Sin evento" }}</dd>
                    <dt class="text-bo-slate">Boletos</dt>
                    <dd class="tabular font-medium">{{ folioInfo.tickets }}</dd>
                    <dt class="text-bo-slate">Pagada con</dt>
                    <dd class="font-medium">{{ folioInfo.payment }}</dd>
                </dl>
                <p class="rounded-lg bg-bo-sold-soft px-3 py-2 text-sm text-bo-sold">Se borrarán la compra y sus {{ folioInfo.tickets }} boletos. Esta acción no se puede deshacer.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-lg px-3 py-2 text-sm font-medium text-bo-slate hover:text-bo-ink" @click="folioInfo = null">Otro folio</button>
                    <button type="button" :disabled="folioBusy" class="rounded-lg bg-bo-sold px-3 py-2 text-sm font-semibold text-white disabled:opacity-60" @click="deleteFolio">Eliminar compra</button>
                </div>
            </div>
        </dialog>

        <EmptyState v-if="events.data.length === 0" title="Sin eventos" text="Ningún evento coincide con la búsqueda." />

        <div v-else class="overflow-x-auto rounded-xl border border-bo-line bg-bo-card">
            <table class="w-full min-w-[960px] text-left text-sm">
                <thead class="border-b border-bo-line text-bo-slate">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Evento</th>
                        <th scope="col" class="px-4 py-3 font-medium">Fecha</th>
                        <th scope="col" class="px-4 py-3 font-medium">Estado</th>
                        <th scope="col" class="px-4 py-3 font-medium">Venta web</th>
                        <th scope="col" class="px-4 py-3 font-medium">2x1</th>
                        <th scope="col" class="px-4 py-3 font-medium">MSI</th>
                        <th scope="col" class="px-4 py-3 font-medium">Transferencia</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bo-line">
                    <tr v-for="event in events.data" :key="event.id">
                        <td class="px-4 py-3">
                            <Link :href="route('admin.events.show', event.id)" class="font-medium hover:text-bo-green-dark">{{ event.name }}</Link>
                            <p class="text-xs text-bo-slate"><span class="tabular">#{{ event.id }}</span> — {{ event.venue }}</p>
                        </td>
                        <td class="tabular px-4 py-3 whitespace-nowrap">{{ event.date }}</td>
                        <td class="px-4 py-3">
                            <button
                                type="button"
                                class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                :class="event.published ? 'bg-bo-green-soft text-bo-green-dark' : 'bg-bo-paper text-bo-slate'"
                                :title="event.published ? 'Finalizar evento' : 'Activar evento'"
                                @click="toggle(event, 'estado', event.published ? 3 : 2, event.published ? '¿Finalizar este evento? Dejará de venderse.' : '¿Activar este evento?')"
                            >
                                {{ event.published ? "Activo" : "Inactivo" }}
                            </button>
                        </td>
                        <td v-for="flag in flagNames" :key="flag" class="px-4 py-3">
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="event.flags[flag]"
                                :aria-label="`${labels[flag]} de ${event.name}`"
                                class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                                :class="event.flags[flag] ? 'bg-bo-green' : 'bg-bo-line'"
                                @click="toggle(event, flag, event.flags[flag] ? 0 : 1)"
                            >
                                <span class="inline-block size-5 rounded-full bg-white shadow transition-transform" :class="event.flags[flag] ? 'translate-x-5' : 'translate-x-0.5'" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="events" />
    </BackOfficeLayout>
</template>

<script setup>
import { computed, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import EmptyState from "@/components/BoxOffice/EmptyState.vue";
import Pagination from "@/components/BoxOffice/Pagination.vue";

const props = defineProps({
    events: { type: Object, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
});

const search = ref(props.filters.buscar ?? "");
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const csvModes = [
    { value: "day", label: "Un día" },
    { value: "range", label: "Rango de fechas" },
];
const csvMode = ref("day");
const csvFrom = ref(today);
const csvTo = ref(today);
const csvUrl = computed(() => {
    if (!csvFrom.value) return null;
    if (csvMode.value === "day") return route("admin.tickets.by-date", { desde: csvFrom.value });
    if (!csvTo.value || csvTo.value < csvFrom.value) return null;
    return route("admin.tickets.by-date", { desde: csvFrom.value, hasta: csvTo.value });
});
const folioDialog = ref(null);
const folio = ref("");
const folioInfo = ref(null);
const folioError = ref("");
const folioBusy = ref(false);

function openFolio() {
    resetFolio();
    folioDialog.value.showModal();
}

function resetFolio() {
    folio.value = "";
    folioInfo.value = null;
    folioError.value = "";
    folioBusy.value = false;
}

async function lookupFolio() {
    folioBusy.value = true;
    folioError.value = "";
    try {
        const response = await fetch(route("admin.folios.show", folio.value), { headers: { Accept: "application/json" } });
        const data = await response.json();
        if (!response.ok) {
            folioError.value = data.message ?? "No se pudo consultar la compra.";
            return;
        }
        folioInfo.value = data;
    } catch {
        folioError.value = "No se pudo consultar la compra. Intenta de nuevo.";
    } finally {
        folioBusy.value = false;
    }
}

function deleteFolio() {
    folioBusy.value = true;
    router.delete(route("admin.folios.destroy", folioInfo.value.id), {
        preserveScroll: true,
        onSuccess: () => folioDialog.value.close(),
        onFinish: () => (folioBusy.value = false),
    });
}

const flagNames = ["venta_web", "promocion", "msi", "transfer"];
const labels = { venta_web: "Venta web", promocion: "2x1", msi: "Meses sin intereses", transfer: "Transferencia" };

function toggle(event, flag, value, question = null) {
    if (question && !window.confirm(question)) return;
    router.patch(route("admin.events.flags", event.id), { flag, value }, { preserveScroll: true, preserveState: true });
}
</script>
