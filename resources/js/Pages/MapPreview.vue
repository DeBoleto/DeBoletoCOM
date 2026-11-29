<template>
    <Head :title="`Vista previa · ${name}`" />

    <div class="flex h-screen flex-col bg-bo-paper font-bo text-bo-ink">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-bo-line bg-bo-card px-4 py-2">
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ name }}</p>
                <p class="truncate text-xs text-bo-slate">{{ venue || "Sin escenario" }} · Vista previa del mapa de compra</p>
            </div>
            <p class="text-xs text-bo-slate">{{ sections.length }} secciones · {{ totalSeats }} asientos<span v-if="totalCapacity"> · {{ totalCapacity }} lugares generales</span></p>
        </header>

        <p v-if="error" class="m-4 rounded-md bg-bo-sold-soft p-3 text-sm text-bo-sold">{{ error }}</p>

        <div v-else class="flex min-h-0 flex-1 flex-col gap-3 p-3 md:flex-row">
            <VenueMap
                class="min-h-0 flex-1"
                height-class="h-full min-h-80"
                :stage="stage"
                :active-key="activeKey"
                readonly
                empty-text="Este mapa no tiene secciones con asientos."
                @zone="activeKey = $event"
            />

            <aside class="max-h-56 shrink-0 overflow-y-auto rounded-lg border border-bo-line bg-bo-card p-2 md:max-h-none md:w-64">
                <p class="px-1 pb-1 text-xs font-semibold tracking-wide text-bo-slate uppercase">Secciones</p>
                <button
                    v-for="section in sections"
                    :key="section.key"
                    type="button"
                    class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-bo-paper"
                    :class="section.key === activeKey ? 'bg-bo-green-soft' : ''"
                    @click="activeKey = section.capacity === null && section.rows.length ? section.key : null"
                >
                    <span class="size-3 shrink-0 rounded-full" :style="{ background: section.areaColor || section.color }"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">{{ section.name }}</span>
                        <span class="block truncate text-xs" :class="zoneName(section) ? 'text-bo-slate' : 'text-bo-pending'">
                            {{ zoneName(section) || "Sin zona asignada" }}
                        </span>
                    </span>
                    <span class="text-xs text-bo-slate">{{ section.capacity ?? seatCount(section) }}</span>
                </button>
            </aside>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import VenueMap from "@/components/BoxOffice/VenueMap.vue";

const props = defineProps({
    name: { type: String, default: "" },
    venue: { type: String, default: "" },
    localities: { type: [Object, Array], default: () => ({}) },
    stage: { type: Object, default: null },
    error: { type: String, default: null },
});

const activeKey = ref(null);
const sections = computed(() => props.stage?.sections ?? []);

function seatCount(section) {
    return section.rows.reduce((total, row) => total + row.seats.length, 0);
}

function zoneName(section) {
    return section.localityId ? (props.localities?.[section.localityId] ?? `Zona ${section.localityId}`) : "";
}

const totalSeats = computed(() => sections.value.filter((section) => section.capacity === null).reduce((total, section) => total + seatCount(section), 0));
const totalCapacity = computed(() => sections.value.reduce((total, section) => total + (section.capacity ?? 0), 0));
</script>
