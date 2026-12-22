<template>
    <ProfileShell title="Datos de los participantes">
        <Link :href="route('profile.purchases')" class="back">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6" /></svg>
            Mis compras
        </Link>

        <section class="intro">
            <h2 class="intro-event">{{ event.name }}</h2>
            <p class="intro-folio">Compra #{{ purchase.folio }} · {{ participants.length }} {{ participants.length === 1 ? "participante" : "participantes" }}</p>
            <p class="deadline">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                <span>Puedes cambiar estos datos hasta el <strong>{{ until }}</strong>. Después ya no se podrán modificar porque se preparan los kits.</span>
            </p>
        </section>

        <form class="runners" novalidate @submit.prevent="save">
            <article
                v-for="(participant, index) in participants"
                :id="`participante-${participant.id}`"
                :key="participant.id"
                class="runner"
            >
                <header class="runner-head">
                    <span class="runner-bib" :aria-label="participant.number ? `Número ${participant.number}` : undefined">
                        {{ participant.number ?? index + 1 }}
                    </span>
                    <div class="runner-heading">
                        <h3 class="runner-title">{{ titleFor(participant, index) }}</h3>
                        <p v-if="participant.locality" class="runner-category">{{ participant.locality }}</p>
                    </div>
                </header>

                <div class="runner-body">
                    <section v-for="group in groups" :key="group.title" class="runner-section">
                        <h4 class="section-title">{{ group.title }}</h4>
                        <div class="runner-fields">
                            <label
                                v-for="question in group.questions"
                                :key="question.id"
                                class="field"
                                :class="{ 'field--wide': isWide(question), 'has-error': errorFor(participant, question) }"
                            >
                                <span class="field-label">
                                    {{ question.label }}
                                    <span v-if="!question.required" class="field-optional">Opcional</span>
                                </span>
                                <select
                                    v-if="question.type === 'seleccion'"
                                    v-model="form.participantes[participant.id].respuestas[question.id]"
                                    :required="question.required"
                                    :aria-invalid="Boolean(errorFor(participant, question))"
                                >
                                    <option value="" :disabled="question.required">Elige una opción</option>
                                    <option v-for="option in question.options" :key="option.id" :value="String(option.id)">{{ option.label }}</option>
                                </select>
                                <input
                                    v-else
                                    v-model.trim="form.participantes[participant.id].respuestas[question.id]"
                                    v-digits="numeric(question)"
                                    :type="inputType(question)"
                                    :inputmode="inputMode(question)"
                                    autocomplete="off"
                                    :max="question.type === 'fecha' ? today : undefined"
                                    :maxlength="question.type === 'texto' ? 200 : undefined"
                                    :required="question.required"
                                    :aria-invalid="Boolean(errorFor(participant, question))"
                                />
                                <span v-if="errorFor(participant, question)" class="field-error">{{ errorFor(participant, question) }}</span>
                            </label>
                        </div>
                    </section>
                </div>
            </article>

            <div class="savebar">
                <p class="savebar-text" role="status">
                    <template v-if="form.processing">Guardando…</template>
                    <template v-else-if="form.isDirty">Tienes cambios sin guardar.</template>
                    <template v-else-if="form.recentlySuccessful">Cambios guardados.</template>
                    <template v-else>Revisa los datos y guarda si cambias algo.</template>
                </p>
                <button type="submit" class="savebar-btn" :disabled="!form.isDirty || form.processing">Guardar cambios</button>
            </div>
        </form>
    </ProfileShell>
</template>

<script setup>
import { computed, nextTick } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import ProfileShell from "@/components/profile/ProfileShell.vue";

const props = defineProps({
    event: { type: Object, required: true },
    purchase: { type: Object, required: true },
    until: { type: String, required: true },
    questions: { type: Array, default: () => [] },
    participants: { type: Array, default: () => [] },
});

const EMERGENCY = ["nombre_emergencia", "telefono_emergencia"];
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const form = useForm({
    participantes: Object.fromEntries(
        props.participants.map((participant) => [
            participant.id,
            { respuestas: Object.fromEntries(props.questions.map((question) => [question.id, participant.answers[question.id] ?? ""])) },
        ]),
    ),
});

const nameQuestion = computed(() => props.questions.find((question) => question.field === "nombre"));

const groups = computed(() => {
    const emergency = props.questions.filter((question) => EMERGENCY.includes(question.field) || /emergencia/i.test(question.label));
    const rest = props.questions.filter((question) => !emergency.includes(question));

    return [
        { title: "Datos del participante", questions: rest },
        { title: "Contacto de emergencia", questions: emergency },
    ].filter((group) => group.questions.length > 0);
});

function titleFor(participant, index) {
    const name = nameQuestion.value ? form.participantes[participant.id].respuestas[nameQuestion.value.id] : "";
    return name || `Participante ${index + 1}`;
}

function errorFor(participant, question) {
    return form.errors[`participantes.${participant.id}.respuestas.${question.id}`];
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

function save() {
    form.put(route("profile.participants.update", props.purchase.code), {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
        onError: () => nextTick(() => document.querySelector(".has-error")?.scrollIntoView({ behavior: "smooth", block: "center" })),
    });
}
</script>

<style scoped>
.back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: var(--space-4);
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    font-weight: 700;
}

.back:hover {
    color: var(--color-text-primary);
}

.intro {
    display: grid;
    gap: 4px;
    margin-bottom: var(--space-6);
}

.intro-event {
    font-size: var(--text-xl);
    font-weight: 800;
    line-height: 1.2;
}

.intro-folio {
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    font-variant-numeric: tabular-nums;
}

.deadline {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    max-width: 68ch;
    margin-top: var(--space-3);
    padding: 12px 14px;
    border: 1px solid rgba(78, 203, 160, 0.35);
    border-radius: var(--radius-md);
    background: rgba(78, 203, 160, 0.08);
    font-size: var(--text-sm);
    line-height: 1.45;
}

.deadline svg {
    flex: none;
    margin-top: 1px;
    color: var(--color-brand);
}

.deadline strong {
    color: var(--color-brand);
}

.runners {
    display: grid;
    gap: 16px;
    max-width: 860px;
}

.runner {
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--radius-xl);
    background: #f8fafc;
    color: #0f172a;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
}

.runner-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    border-bottom: 1px solid #e2e8f0;
    background: #ffffff;
}

.runner-bib {
    display: grid;
    place-items: center;
    flex: none;
    min-width: 44px;
    height: 36px;
    padding: 0 8px;
    border-radius: 8px;
    background: var(--color-brand);
    color: #06291d;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}

.runner-heading {
    flex: 1;
    min-width: 0;
}

.runner-title {
    overflow: hidden;
    font-size: var(--text-lg);
    font-weight: 800;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.runner-category {
    color: #64748b;
    font-size: var(--text-xs);
    font-weight: 700;
}

.runner-body {
    display: grid;
    gap: 22px;
    padding: 18px;
}

.runner-section {
    display: grid;
    gap: 12px;
    min-width: 0;
}

.section-title {
    color: #334155;
    font-size: var(--text-sm);
    font-weight: 800;
}

.runner-fields {
    display: grid;
    grid-template-columns: 1fr;
    gap: 14px;
}

.field {
    display: grid;
    gap: 6px;
    min-width: 0;
}

.field-label {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #1e293b;
    font-size: var(--text-sm);
    font-weight: 700;
}

.field-optional {
    padding: 1px 8px;
    border-radius: 999px;
    background: #e2e8f0;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
}

.field input,
.field select {
    width: 100%;
    min-height: 48px;
    padding: 0 14px;
    border: 1.5px solid #cbd5e1;
    border-radius: var(--radius-md);
    background: #ffffff;
    color: #0f172a;
    font: inherit;
    font-size: 16px;
    color-scheme: light;
    transition: border-color var(--transition-base), box-shadow var(--transition-base);
}

.field input:hover,
.field select:hover {
    border-color: #94a3b8;
}

.field input:focus,
.field select:focus {
    border-color: #10b981;
    outline: none;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.18);
}

.has-error input,
.has-error select {
    border-color: #ef4444;
    background: #fffafa;
}

.field-error {
    color: #dc2626;
    font-size: var(--text-xs);
    font-weight: 600;
}

.savebar {
    position: sticky;
    bottom: 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 12px 12px 18px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-xl);
    background: rgba(18, 18, 26, 0.94);
    box-shadow: 0 12px 30px rgba(0, 0, 0, 0.45);
    backdrop-filter: blur(8px);
}

.savebar-text {
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
}

.savebar-btn {
    flex: none;
    min-height: 46px;
    padding: 0 22px;
    border: none;
    border-radius: var(--radius-md);
    background: var(--color-brand);
    color: #06291d;
    font: inherit;
    font-size: var(--text-sm);
    font-weight: 800;
    cursor: pointer;
}

.savebar-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.back:focus-visible,
.savebar-btn:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

@media (min-width: 640px) {
    .runner-fields {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .field--wide {
        grid-column: 1 / -1;
    }

    .runner-head,
    .runner-body {
        padding-inline: 22px;
    }
}

@media (max-width: 767px) {
    .savebar {
        bottom: calc(76px + env(safe-area-inset-bottom));
    }
}

@media (prefers-reduced-motion: reduce) {
    .field input,
    .field select {
        transition: none;
    }
}
</style>
