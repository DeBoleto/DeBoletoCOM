<template>
    <div class="flex flex-wrap gap-2">
        <Link
            v-if="hasRoute('boxoffice.reports.dashboard')"
            :href="route('boxoffice.reports.dashboard', event.id)"
            class="inline-flex items-center gap-1.5 rounded-lg border border-bo-ink bg-bo-ink px-3 py-2 text-sm font-medium text-white hover:bg-bo-ink-2"
        >
            <BoIcon name="chart" :size="16" />
            Dashboard
        </Link>
        <a
            v-if="hasRoute('boxoffice.reports.show')"
            :href="route('boxoffice.reports.show', { tipo: 'general', evento: event.id })"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 rounded-lg border border-bo-line px-3 py-2 text-sm font-medium hover:border-bo-slate"
        >
            <BoIcon name="download" :size="16" />
            Reporte general
        </a>
        <a
            v-if="canSeePayments && hasRoute('boxoffice.reports.show')"
            :href="route('boxoffice.reports.show', { tipo: 'pagos', evento: event.id })"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 rounded-lg border border-bo-line px-3 py-2 text-sm font-medium hover:border-bo-slate"
        >
            <BoIcon name="file" :size="16" />
            Pagos
        </a>
        <a
            v-if="event.race && canExportParticipants && hasRoute('boxoffice.reports.participants.export')"
            :href="route('boxoffice.reports.participants.export', { evento: event.id })"
            class="inline-flex items-center gap-1.5 rounded-lg border border-bo-line px-3 py-2 text-sm font-medium hover:border-bo-slate"
        >
            <BoIcon name="users" :size="16" />
            Participantes
        </a>
    </div>
</template>

<script setup>
import { Link } from "@inertiajs/vue3";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";

defineProps({
    event: { type: Object, required: true },
    canSeePayments: { type: Boolean, default: false },
    canExportParticipants: { type: Boolean, default: false },
});

function hasRoute(name) {
    return route().has(name);
}
</script>
