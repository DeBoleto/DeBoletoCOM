<template>
    <BackOfficeLayout :title="`Formatos — ${venue.name}`">
        <Link :href="route('admin.venues.index')" class="mb-5 inline-flex items-center gap-1 text-sm font-medium text-bo-slate hover:text-bo-ink">
            <BoIcon name="chevronLeft" :size="16" />
            Recintos
        </Link>

        <div class="grid gap-6 xl:grid-cols-[300px_1fr]">
            <nav aria-label="Formatos del recinto">
                <ul class="space-y-1">
                    <li
                        v-for="format in formats"
                        :key="format.id"
                        class="flex items-stretch overflow-hidden rounded-lg border text-sm"
                        :class="current?.id === format.id ? 'border-bo-green bg-bo-green-soft' : 'border-bo-line bg-bo-card hover:border-bo-slate'"
                    >
                        <!-- Mapeador desactivado (ruta comentada en routes/modules/dashboard.php).
                        <Link
                            :href="route('admin.venues.formats.mapper', { escenario: venue.id, formato: format.id })"
                            class="min-w-0 flex-1 px-4 py-2.5 text-left"
                        >
                        -->
                        <button type="button" class="min-w-0 flex-1 px-4 py-2.5 text-left" @click="edit(format)">
                            <span class="block font-medium">{{ format.name }}</span>
                            <span class="tabular text-xs text-bo-slate">{{ format.localities }} localidades</span>
                        </button>
                        <button
                            type="button"
                            class="border-l border-bo-line px-3 text-xs font-medium text-bo-slate hover:text-bo-ink"
                            title="Editar el XML con el editor anterior"
                            @click="edit(format)"
                        >
                            XML
                        </button>
                    </li>
                </ul>
                <!-- Mapeador desactivado (ruta comentada en routes/modules/dashboard.php).
                <Link
                    :href="route('admin.venues.formats.mapper.create', venue.id)"
                    class="mt-3 flex items-center gap-1 text-sm font-semibold text-bo-green hover:text-bo-green-dark"
                >
                    <BoIcon name="plus" :size="16" />
                    Nuevo formato
                </Link>
                -->
                <button type="button" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-bo-slate hover:text-bo-ink" @click="edit(null)">
                    <BoIcon name="plus" :size="16" />
                    Nuevo con el editor de XML
                </button>
            </nav>

            <form class="space-y-4 rounded-xl border border-bo-line bg-bo-card p-6" @submit.prevent="save">
                <label class="block text-sm font-medium">
                    <span class="mb-1.5 block">Nombre del formato</span>
                    <input v-model="form.nombre" type="text" required class="block w-full max-w-md rounded-lg border-bo-line py-2.5 text-sm focus:border-bo-green focus:ring-bo-green" />
                    <span v-if="form.errors.nombre" class="mt-1 block text-bo-sold">{{ form.errors.nombre }}</span>
                </label>
                <!-- Mapeador desactivado (ruta comentada en routes/modules/dashboard.php).
                <div v-if="current" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-bo-green/30 bg-bo-green-soft px-4 py-3 text-sm">
                    <span>Editor anterior: XML de «{{ current.name }}». Para editarlo con el mouse ábrelo en el mapeador.</span>
                    <Link
                        :href="route('admin.venues.formats.mapper', { escenario: venue.id, formato: current.id })"
                        class="rounded-lg bg-bo-green px-4 py-2 font-semibold text-white hover:bg-bo-green-dark"
                    >
                        Abrir en el mapeador
                    </Link>
                </div>
                -->
                <StageXmlEditor v-model="form.xml" :error="form.errors.xml" />
                <button type="submit" class="rounded-lg bg-bo-green px-5 py-2.5 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50" :disabled="form.processing || !form.nombre || !form.xml">
                    {{ current ? "Guardar formato" : "Crear formato" }}
                </button>
            </form>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import StageXmlEditor from "@/components/BoxOffice/StageXmlEditor.vue";

const props = defineProps({
    venue: { type: Object, required: true },
    formats: { type: Array, required: true },
});

const requested = Number(new URLSearchParams(window.location.search).get("formato"));
const current = ref(props.formats.find((format) => format.id === requested) ?? props.formats[0] ?? null);
const form = useForm({ nombre: current.value?.name ?? "", xml: current.value?.xml ?? "" });

function edit(format) {
    current.value = format;
    form.defaults({ nombre: format?.name ?? "", xml: format?.xml ?? "" });
    form.reset();
    form.clearErrors();
}

function save() {
    if (current.value) {
        form.put(route("admin.venues.formats.update", { escenario: props.venue.id, formato: current.value.id }), { preserveScroll: true });
    } else {
        form.post(route("admin.venues.formats.store", props.venue.id), { preserveScroll: true });
    }
}
</script>
