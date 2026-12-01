<template>
    <BackOfficeLayout :title="format ? `Mapeador — ${format.name}` : `Nuevo formato — ${venue.name}`">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-wrap items-end gap-5">
                <Link :href="route('admin.venues.formats', venue.id)" class="inline-flex items-center gap-1 pb-2.5 text-sm font-medium text-bo-slate hover:text-bo-ink">
                    <BoIcon name="chevronLeft" :size="16" />
                    Formatos de {{ venue.name }}
                </Link>
                <label class="block text-sm font-medium">
                    <span class="mb-1.5 block">Nombre del formato</span>
                    <input
                        v-model="nombre"
                        type="text"
                        maxlength="150"
                        required
                        class="block w-80 max-w-full rounded-lg border-bo-line py-2 text-sm focus:border-bo-green focus:ring-bo-green"
                    />
                </label>
            </div>
            <p class="max-w-md pb-2 text-xs text-bo-slate">
                Las zonas del formato se guardan en el XML; cada evento las liga a sus localidades. El editor de XML en texto sigue disponible en la página de formatos.
            </p>
        </div>

        <div ref="host" class="h-[calc(100vh-15rem)] min-h-[620px]"></div>

        <div v-if="preview.open" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" @click.self="preview.open = false">
            <div class="flex h-[90vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl bg-bo-card shadow-xl">
                <div class="flex items-center justify-between gap-3 border-b border-bo-line px-5 py-3">
                    <div>
                        <strong class="block">Vista previa en DeBoleto</strong>
                        <span class="text-xs text-bo-slate">Así se verá en la compra web, con los cambios que aún no guardas.</span>
                    </div>
                    <button type="button" class="rounded-lg border border-bo-line px-3 py-1.5 text-sm font-semibold hover:bg-bo-paper" @click="preview.open = false">Cerrar</button>
                </div>
                <div class="flex-1 overflow-auto p-3">
                    <p v-if="preview.error" class="p-6 text-center text-sm text-bo-sold">{{ preview.error }}</p>
                    <p v-else-if="!preview.stage" class="p-6 text-center text-sm text-bo-slate">Preparando la vista previa…</p>
                    <VenueMap
                        v-else-if="seatedSections(preview.stage.sections).length"
                        :stage="preview.stage"
                        :active-key="preview.focus"
                        height-class="h-[74vh]"
                        readonly
                        @zone="preview.focus = $event"
                    />
                    <ZoneCanvas v-else :sections="preview.stage.sections" :canvas-size="preview.stage.canvas" :main-stage="preview.stage.mainStage" :objects="preview.stage.objects ?? []" />
                </div>
            </div>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from "vue";
import { Link, router } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import VenueMap from "@/components/BoxOffice/VenueMap.vue";
import ZoneCanvas from "@/components/seat-map/ZoneCanvas.vue";
import { seatedSections } from "@/components/seat-map/venueLayout.js";
import "@/mapeador/mapeador.js";

const props = defineProps({
    venue: { type: Object, required: true },
    format: { type: Object, default: null },
});

const host = ref(null);
const nombre = ref(props.format?.name ?? "");
const preview = reactive({ open: false, stage: null, error: "", focus: null });
let editor = null;
let saving = false;
let stopGuard = null;

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : "";
}

function save(xml, { asNew }) {
    const name = nombre.value.trim();
    if (!name) return { ok: false, errors: ["Escribe el nombre del formato."] };

    const creating = !props.format || asNew;
    const url = creating
        ? route("admin.venues.formats.mapper.store", props.venue.id)
        : route("admin.venues.formats.mapper.update", { escenario: props.venue.id, formato: props.format.id });

    return new Promise((resolve) => {
        saving = true;
        router[creating ? "post" : "put"](
            url,
            { nombre: creating && asNew ? `${name} (copia)` : name, xml },
            {
                preserveScroll: true,
                preserveState: !creating,
                onSuccess: () => resolve({ ok: true, message: creating ? "Formato creado." : "Formato guardado." }),
                onError: (errors) => resolve({ ok: false, errors: Object.values(errors) }),
                onFinish: () => {
                    saving = false;
                },
            },
        );
    });
}

async function showPreview({ xml }) {
    Object.assign(preview, { open: true, stage: null, error: "", focus: null });
    try {
        const response = await fetch(route("admin.venues.preview"), {
            method: "POST",
            credentials: "same-origin",
            headers: { Accept: "application/json", "Content-Type": "application/json", "X-XSRF-TOKEN": xsrfToken() },
            body: JSON.stringify({ xml }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            preview.error = data.message ?? "El mapa no se pudo leer.";
            return;
        }
        preview.stage = data;
    } catch {
        preview.error = "No se pudo generar la vista previa.";
    }
}

onMounted(() => {
    editor = window.Mapeador.mount(host.value, {
        xml: props.format?.xml ?? "",
        title: props.format?.name ?? "Nuevo formato",
        subtitle: props.venue.name,
        allowCopy: Boolean(props.format),
        copyLabel: "Guardar copia",
        copyConfirm: "Se creará un formato nuevo con este mapa, con «(copia)» al final del nombre. ¿Continuar?",
        exitUrl: route("admin.venues.formats", props.venue.id),
        legacyUrl: route("admin.venues.formats", props.format ? { escenario: props.venue.id, formato: props.format.id } : props.venue.id),
        venueImage: props.venue.image ?? "",
        onSave: save,
        previewLabel: "Vista previa en DeBoleto",
        onPreview: showPreview,
    });

    stopGuard = router.on("before", (event) => {
        if (saving || !editor?.isDirty()) return;
        if (!window.confirm("Tienes cambios sin guardar en el mapa. ¿Salir de todos modos?")) event.preventDefault();
    });
});

onBeforeUnmount(() => {
    stopGuard?.();
    editor?.destroy();
});
</script>
