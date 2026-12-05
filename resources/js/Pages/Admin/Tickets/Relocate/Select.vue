<template>
    <BackOfficeLayout :title="`Reubicar boletos — ${event.name}`">
        <template #actions>
            <Link :href="route('admin.tickets.index', { evento: event.id, buscar: purchase.id })" class="inline-flex items-center gap-2 rounded-lg border border-bo-line bg-bo-card px-3 py-2 text-sm font-semibold hover:border-bo-slate">
                Volver a boletos
            </Link>
        </template>

        <form class="mx-auto flex max-w-3xl flex-col gap-5" @submit.prevent="submit">
            <div class="rounded-xl border border-bo-line bg-bo-card p-5">
                <p class="text-sm text-bo-slate">Compra</p>
                <p class="tabular text-xl font-semibold">Folio {{ purchase.id }}</p>
                <p class="text-sm text-bo-slate">{{ purchase.payment }}</p>
            </div>

            <fieldset class="overflow-hidden rounded-xl border border-bo-line bg-bo-card">
                <legend class="sr-only">Boletos del folio</legend>
                <div class="flex items-center justify-between border-b border-bo-line px-5 py-3">
                    <p class="font-semibold">Elige los boletos a reubicar</p>
                    <p class="text-sm text-bo-slate">Los demás se quedan igual</p>
                </div>
                <ul class="divide-y divide-bo-line">
                    <li v-for="ticket in tickets" :key="ticket.id">
                        <label class="flex items-start gap-3 px-5 py-3" :class="ticket.blocked ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:bg-bo-paper'">
                            <input
                                v-model="form.boletos"
                                type="checkbox"
                                :value="ticket.id"
                                :disabled="!!ticket.blocked || (otherFunction(ticket) && !form.boletos.includes(ticket.id))"
                                class="mt-0.5 size-5 rounded border-bo-line text-bo-green focus:ring-bo-green"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">
                                    {{ ticket.locality }}<span v-if="ticket.seat"> — {{ ticket.seat }}</span>
                                </span>
                                <span class="tabular block text-sm text-bo-slate">Boleto {{ ticket.id }}<span v-if="ticket.functionLabel"> · {{ ticket.functionLabel }}</span></span>
                                <span v-if="ticket.blocked" class="block text-sm text-bo-sold">{{ ticket.blocked }}</span>
                            </span>
                            <span class="tabular text-sm font-semibold">{{ ticket.courtesy ? "Cortesía" : money(ticket.price) }}</span>
                        </label>
                    </li>
                </ul>
            </fieldset>

            <p v-if="form.errors.boletos" class="text-sm text-bo-sold" role="alert">{{ form.errors.boletos }}</p>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                <p class="text-sm text-bo-slate sm:mr-auto">{{ form.boletos.length }} de {{ tickets.length }} boletos seleccionados</p>
                <button type="submit" class="rounded-lg bg-bo-green px-5 py-3 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50" :disabled="!form.boletos.length || form.processing">
                    Elegir asientos nuevos
                </button>
            </div>
        </form>
    </BackOfficeLayout>
</template>

<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    event: { type: Object, required: true },
    purchase: { type: Object, required: true },
    tickets: { type: Array, required: true },
    selected: { type: Number, default: null },
});

const initial = props.tickets.find((ticket) => ticket.id === props.selected && !ticket.blocked);
const form = useForm({ boletos: initial ? [initial.id] : [] });

function otherFunction(ticket) {
    const first = props.tickets.find((item) => item.id === form.boletos[0]);
    return first ? first.function !== ticket.function : false;
}

function submit() {
    form.post(route("admin.tickets.relocate.tickets.store", { evento: props.event.id, compra: props.purchase.id }));
}
</script>
