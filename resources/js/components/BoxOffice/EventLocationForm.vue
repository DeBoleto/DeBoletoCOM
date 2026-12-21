<template>
    <section class="rounded-xl border border-bo-line bg-bo-card" aria-labelledby="location-title">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bo-line px-5 py-3">
            <h2 id="location-title" class="font-semibold">Ubicación</h2>
            <span class="text-xs text-bo-slate">{{ location.own ? "Ubicación propia del evento" : "Ubicación del escenario" }}</span>
        </div>
        <form class="grid gap-5 p-5 lg:grid-cols-[1.2fr_1fr]" @submit.prevent="save">
            <div ref="mapEl" class="min-h-[300px]"></div>
            <div class="space-y-3 text-sm">
                <p class="text-bo-slate">Se muestra en el sitio, el checkout, los boletos y la taquilla. Busca el lugar o mueve el marcador y corrige lo que haga falta.</p>
                <label class="block">
                    <span class="font-medium">Lugar</span>
                    <input ref="placeEl" v-model="form.place" type="text" maxlength="150" :class="field" placeholder="Ej. Teatro Esperanza Iris" />
                </label>
                <p v-if="form.errors.place" class="text-bo-sold">{{ form.errors.place }}</p>
                <label class="block">
                    <span class="font-medium">Dirección</span>
                    <input ref="addressEl" v-model="form.address" type="text" maxlength="255" :class="field" placeholder="Calle, número, colonia y C.P." />
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="font-medium">Localidad</span>
                        <input ref="localityEl" v-model="form.locality" type="text" maxlength="150" :class="field" />
                    </label>
                    <label class="block">
                        <span class="font-medium">Municipio</span>
                        <input ref="municipalityEl" v-model="form.municipality" type="text" maxlength="150" :class="field" />
                    </label>
                </div>
                <label class="block">
                    <span class="font-medium">Estado</span>
                    <input ref="stateEl" v-model="form.state" type="text" maxlength="150" :class="field" />
                </label>
                <p v-if="form.errors.state" class="text-bo-sold">{{ form.errors.state }}</p>
                <input ref="latitudeEl" v-model="form.latitude" type="hidden" />
                <input ref="longitudeEl" v-model="form.longitude" type="hidden" />
                <p v-if="form.errors.latitude || form.errors.longitude" class="text-bo-sold">{{ form.errors.latitude || form.errors.longitude }}</p>
                <p class="text-xs text-bo-slate">Escenario: <strong>{{ location.venue }}</strong> (solo para el mapa de asientos).</p>
                <div class="flex flex-wrap gap-2 pt-1">
                    <button type="submit" class="rounded-lg bg-bo-green px-4 py-2 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-40" :disabled="form.processing">Guardar ubicación</button>
                    <button v-if="location.own" type="button" class="rounded-lg border border-bo-line px-4 py-2 font-medium hover:border-bo-slate disabled:opacity-40" :disabled="form.processing" @click="useVenue">Usar la del escenario</button>
                </div>
            </div>
        </form>
    </section>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import maplibregl from "maplibre-gl";
import "maplibre-gl/dist/maplibre-gl.css";
import "@/ubicacion/ubicacion-editor.js";

const props = defineProps({
    eventId: { type: Number, required: true },
    location: { type: Object, required: true },
});

const field = "mt-1 block w-full rounded-md border-bo-line py-1.5 text-sm focus:border-bo-green focus:ring-bo-green";

const form = useForm({
    place: props.location.place ?? "",
    address: props.location.address ?? "",
    locality: props.location.locality ?? "",
    municipality: props.location.municipality ?? "",
    state: props.location.state ?? "",
    latitude: props.location.latitude ?? "",
    longitude: props.location.longitude ?? "",
});

const mapEl = ref(null);
const placeEl = ref(null);
const addressEl = ref(null);
const localityEl = ref(null);
const municipalityEl = ref(null);
const stateEl = ref(null);
const latitudeEl = ref(null);
const longitudeEl = ref(null);
let editor = null;

onMounted(() => {
    editor = window.UbicacionEditor.mount(mapEl.value, {
        maplibregl,
        latitud: props.location.latitude,
        longitud: props.location.longitude,
        buscarUrl: route("admin.events.location.search"),
        reversoUrl: route("admin.events.location.reverse"),
        campos: {
            lugar: placeEl.value,
            direccion: addressEl.value,
            localidad: localityEl.value,
            municipio: municipalityEl.value,
            estado: stateEl.value,
            latitud: latitudeEl.value,
            longitud: longitudeEl.value,
        },
    });
});

onBeforeUnmount(() => editor?.destruir());

function save() {
    form.put(route("admin.events.location", props.eventId), { preserveScroll: true });
}

function useVenue() {
    useForm({ place: "", address: "", locality: "", municipality: "", state: "", latitude: "", longitude: "" })
        .put(route("admin.events.location", props.eventId), { preserveScroll: true });
}
</script>
