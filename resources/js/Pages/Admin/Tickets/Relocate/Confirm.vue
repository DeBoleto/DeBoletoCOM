<template>
    <BackOfficeLayout :title="`Confirmar reubicación — ${event.name}`">
        <div class="mx-auto grid max-w-5xl gap-6 lg:grid-cols-[1fr_360px] lg:items-start">
            <section class="overflow-hidden rounded-xl border border-bo-line bg-bo-card" aria-labelledby="moves-title">
                <header class="border-b border-bo-line px-5 py-4">
                    <h2 id="moves-title" class="text-lg font-semibold">Folio {{ purchase }}</h2>
                    <p v-if="functionLabel" class="tabular text-sm text-bo-slate">{{ functionLabel }} (no cambia)</p>
                </header>
                <ul class="divide-y divide-bo-line">
                    <li v-for="move in moves" :key="move.id" class="grid gap-3 px-5 py-4 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
                        <div>
                            <p class="tabular text-xs text-bo-slate">Boleto {{ move.id }}</p>
                            <p class="font-medium">{{ place(move.from) }}</p>
                            <p class="tabular text-sm text-bo-slate">{{ move.courtesy ? "Cortesía" : money(move.price) }}</p>
                        </div>
                        <BoIcon name="chevronRight" :size="18" class="hidden text-bo-muted sm:block" />
                        <div>
                            <p class="text-xs text-bo-slate">Nuevo lugar</p>
                            <p class="font-semibold text-bo-green-dark">{{ place(move.to) }}</p>
                            <p class="tabular text-sm" :class="differenceClass(difference(move))">
                                {{ move.courtesy ? "Cortesía" : money(finalPrice(move)) }}
                                <span v-if="difference(move) !== 0">({{ signedMoney(difference(move)) }})</span>
                            </p>
                        </div>
                    </li>
                </ul>
            </section>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <fieldset class="rounded-xl border border-bo-line bg-bo-card p-5">
                    <legend class="sr-only">Precio de los boletos</legend>
                    <p class="font-semibold">Precio de los boletos</p>
                    <div class="mt-3 flex flex-col gap-2">
                        <label v-for="option in priceOptions" :key="option.value" class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="form.precio === option.value ? 'border-bo-green bg-bo-green-soft' : 'border-bo-line hover:border-bo-slate'">
                            <input v-model="form.precio" type="radio" name="precio" :value="option.value" class="mt-0.5 border-bo-line text-bo-green focus:ring-bo-green" />
                            <span>
                                <span class="block text-sm font-semibold">{{ option.label }}</span>
                                <span class="block text-sm text-bo-slate">{{ option.text }}</span>
                            </span>
                        </label>
                    </div>
                    <div class="mt-4 flex items-baseline justify-between border-t border-bo-line pt-3">
                        <span class="text-sm text-bo-slate">Diferencia a registrar</span>
                        <span class="tabular text-xl font-semibold" :class="differenceClass(totalDifference)">{{ signedMoney(totalDifference) }}</span>
                    </div>
                    <p class="mt-1 text-xs text-bo-slate">Solo se registra; no se cobra ni se devuelve nada.</p>
                    <p v-if="form.errors.precio" class="mt-1 text-sm text-bo-sold">{{ form.errors.precio }}</p>
                </fieldset>

                <div class="rounded-xl border border-bo-line bg-bo-card p-5">
                    <label for="reason" class="mb-1.5 block text-sm font-medium">Motivo</label>
                    <textarea id="reason" v-model="form.motivo" rows="3" maxlength="255" required placeholder="Ej. El cliente pidió estar junto a su grupo" class="block w-full rounded-lg border-bo-line text-sm focus:border-bo-green focus:ring-bo-green" />
                    <p v-if="form.errors.motivo" class="mt-1 text-sm text-bo-sold">{{ form.errors.motivo }}</p>
                </div>

                <label class="flex items-start gap-3 rounded-xl border border-bo-line bg-bo-card p-4 text-sm">
                    <input v-model="form.acepto" type="checkbox" class="mt-0.5 size-5 rounded border-bo-line text-bo-green focus:ring-bo-green" />
                    <span>Confirmo la reubicación. Los boletos impresos anteriores dejarán de ser válidos y habrá que reimprimirlos.</span>
                </label>

                <button type="submit" class="w-full rounded-lg bg-bo-green px-4 py-3.5 font-semibold text-white hover:bg-bo-green-dark disabled:opacity-50" :disabled="!form.acepto || form.motivo.trim().length < 3 || form.processing">
                    {{ form.processing ? "Reubicando…" : moves.length === 1 ? "Reubicar boleto" : `Reubicar ${moves.length} boletos` }}
                </button>
                <Link :href="route('admin.tickets.relocate.seats', event.id)" class="inline-flex items-center gap-1 text-sm font-medium text-bo-slate hover:text-bo-ink">
                    <BoIcon name="chevronLeft" :size="16" />
                    Cambiar asientos
                </Link>
            </form>
        </div>
    </BackOfficeLayout>
</template>

<script setup>
import { computed } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import BackOfficeLayout from "@/layouts/BackOfficeLayout.vue";
import BoIcon from "@/components/BoxOffice/BoIcon.vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    event: { type: Object, required: true },
    purchase: { type: Number, required: true },
    function: { type: String, default: null },
    newPrice: { type: Number, required: true },
    moves: { type: Array, required: true },
});

const functionLabel = computed(() => props.function);
const form = useForm({ precio: "conservar", motivo: "", acepto: false });

const priceOptions = computed(() => [
    { value: "conservar", label: "Conservar el monto pagado", text: "Cada boleto mantiene el precio con el que se compró." },
    { value: "nueva-zona", label: "Asignar el precio de la nueva zona", text: `Los boletos quedan en ${money(props.newPrice)}. Las cortesías no cambian.` },
]);

const totalDifference = computed(() => props.moves.reduce((sum, move) => sum + difference(move), 0));

function finalPrice(move) {
    return form.precio === "nueva-zona" && !move.courtesy ? props.newPrice : move.price;
}

function difference(move) {
    return Math.round((finalPrice(move) - move.price) * 100) / 100;
}

function place(spot) {
    return spot.seat ? `${spot.locality} — ${spot.seat}` : `${spot.locality} (sin numerar)`;
}

function signedMoney(value) {
    const amount = Number(value ?? 0);
    return `${amount > 0 ? "+" : amount < 0 ? "−" : ""}${money(Math.abs(amount))}`;
}

function differenceClass(value) {
    return value === 0 ? "text-bo-slate" : value < 0 ? "text-bo-sold" : "text-bo-green-dark";
}

function submit() {
    form.post(route("admin.tickets.relocate.store", props.event.id), { preserveScroll: true });
}
</script>
