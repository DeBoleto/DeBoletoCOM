<template>
    <div class="space-y-4">
        <article
            v-for="(participant, index) in participants"
            :id="`participante-${index}`"
            :key="participant.key"
            class="rounded-lg border p-4"
            :class="isComplete(participant) ? 'border-bo-green/50' : 'border-bo-line'"
        >
            <header class="flex items-center gap-3">
                <span
                    class="tabular flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                    :class="isComplete(participant) ? 'bg-bo-green text-white' : 'bg-bo-paper text-bo-slate'"
                    aria-hidden="true"
                >
                    {{ index + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                    <h3 class="truncate font-semibold">{{ titleFor(participant, index) }}</h3>
                    <p class="text-xs text-bo-slate">
                        {{ isComplete(participant) ? "Datos completos" : `${answered(participant)} de ${totalSteps} datos obligatorios` }}
                    </p>
                </div>
                <button
                    v-if="participants.length > 1"
                    type="button"
                    class="rounded-md px-2 py-1 text-sm text-bo-slate hover:bg-bo-sold-soft hover:text-bo-sold"
                    :aria-label="`Quitar al participante ${index + 1}`"
                    @click="emit('remove', index)"
                >
                    Quitar
                </button>
            </header>

            <div v-for="group in groups" :key="group.title" class="mt-4">
                <h4 class="text-xs font-semibold tracking-wide text-bo-muted uppercase">{{ group.title }}</h4>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label
                        v-for="question in group.questions"
                        :key="question.id"
                        class="text-sm"
                        :class="{ 'sm:col-span-2': isWide(question) }"
                    >
                        <span class="mb-1 block font-medium">
                            {{ question.label }}
                            <span v-if="!question.required" class="font-normal text-bo-muted">(opcional)</span>
                        </span>
                        <select
                            v-if="question.type === 'seleccion'"
                            v-model="participant.respuestas[question.id]"
                            :class="fieldClass(index, question.id)"
                            :aria-invalid="Boolean(errorFor(index, question.id))"
                        >
                            <option value="" disabled>Elige una opción</option>
                            <option v-for="option in question.options" :key="option.id" :value="String(option.id)">{{ option.label }}</option>
                        </select>
                        <input
                            v-else
                            v-model.trim="participant.respuestas[question.id]"
                            v-digits="numeric(question)"
                            :type="inputType(question)"
                            :inputmode="inputMode(question)"
                            :max="question.type === 'fecha' ? today : undefined"
                            :maxlength="question.type === 'texto' ? 200 : undefined"
                            autocomplete="off"
                            :class="fieldClass(index, question.id)"
                            :aria-invalid="Boolean(errorFor(index, question.id))"
                        />
                        <span v-if="errorFor(index, question.id)" class="mt-1 block text-xs text-bo-sold">{{ errorFor(index, question.id) }}</span>
                    </label>
                </div>
            </div>

            <label class="mt-4 block text-sm">
                <span class="mb-1 block text-xs font-semibold tracking-wide text-bo-muted uppercase">Categoría</span>
                <select
                    v-model.number="participant.localidad"
                    :class="fieldClass(index, 'localidad')"
                    :aria-invalid="Boolean(errorFor(index, 'localidad'))"
                >
                    <option :value="null" disabled>Elige una categoría</option>
                    <option v-for="locality in localities" :key="locality.id" :value="locality.id">
                        {{ locality.name }} — {{ money(locality.price) }}
                    </option>
                </select>
                <span v-if="errorFor(index, 'localidad')" class="mt-1 block text-xs text-bo-sold">{{ errorFor(index, 'localidad') }}</span>
            </label>
        </article>

        <button
            type="button"
            class="w-full rounded-lg border border-dashed border-bo-line px-4 py-3 text-sm font-semibold text-bo-slate hover:border-bo-green hover:text-bo-green disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="participants.length >= maxTickets"
            @click="emit('add')"
        >
            {{ participants.length >= maxTickets ? `Máximo ${maxTickets} participantes por venta` : "Agregar otro participante" }}
        </button>
    </div>
</template>

<script setup>
import { computed } from "vue";
import { money } from "@/components/BoxOffice/format.js";

const props = defineProps({
    participants: { type: Array, required: true },
    questions: { type: Array, default: () => [] },
    localities: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
    maxTickets: { type: Number, required: true },
});

const emit = defineEmits(["add", "remove"]);

const EMERGENCY = ["nombre_emergencia", "telefono_emergencia"];

const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const nameQuestion = computed(() => props.questions.find((question) => question.field === "nombre"));
const required = computed(() => props.questions.filter((question) => question.required));
const totalSteps = computed(() => required.value.length + 1);

const groups = computed(() => {
    const emergency = props.questions.filter((question) => EMERGENCY.includes(question.field) || /emergencia/i.test(question.label));
    const rest = props.questions.filter((question) => !emergency.includes(question));

    return [
        { title: "Datos del participante", questions: rest },
        { title: "Contacto de emergencia", questions: emergency },
    ].filter((group) => group.questions.length > 0);
});

function answered(participant) {
    const answers = required.value.filter((question) => String(participant.respuestas[question.id] ?? "").trim() !== "").length;
    return answers + (participant.localidad ? 1 : 0);
}

function isComplete(participant) {
    return answered(participant) === totalSteps.value;
}

function titleFor(participant, index) {
    const name = nameQuestion.value ? participant.respuestas[nameQuestion.value.id] : "";
    return name || `Participante ${index + 1}`;
}

function errorFor(index, key) {
    return key === "localidad" ? props.errors[`participantes.${index}.localidad`] : props.errors[`participantes.${index}.respuestas.${key}`];
}

function fieldClass(index, key) {
    return [
        "w-full rounded-lg py-2 text-sm focus:border-bo-green focus:ring-bo-green",
        errorFor(index, key) ? "border-bo-sold" : "border-bo-line",
    ];
}

function isWide(question) {
    return question.type === "texto" && ["nombre", "correo"].includes(question.field);
}

function inputType(question) {
    if (question.type === "numero") return "number";
    if (question.type === "fecha") return "date";
    if (question.field === "correo") return "email";
    if (question.field === "telefono" || question.field === "telefono_emergencia") return "tel";
    return "text";
}

function numeric(question) {
    return question.type === "numero" || question.field === "telefono" || question.field === "telefono_emergencia";
}

function inputMode(question) {
    if (question.type === "numero") return "numeric";
    if (question.field === "telefono" || question.field === "telefono_emergencia") return "tel";
    return undefined;
}
</script>
