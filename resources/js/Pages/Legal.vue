<template>
    <SeoHead />

    <div class="page-layout">
        <SiteHeader @open-login="openLogin" @open-register="openRegister" />

        <main id="main-content" class="container legal-page">
            <header class="legal-head">
                <p class="legal-kicker">Legal</p>
                <h1 class="legal-title">{{ title }}</h1>
                <p class="legal-updated">Última actualización: {{ updatedAt }}</p>
            </header>

            <nav class="legal-switch" aria-label="Documentos legales">
                <Link :href="route('legal.terms')" :aria-current="document === 'terms' ? 'page' : undefined">Términos y condiciones</Link>
                <Link :href="route('legal.privacy')" :aria-current="document === 'privacy' ? 'page' : undefined">Aviso de privacidad</Link>
                <Link :href="route('legal.defender')" :aria-current="document === 'defender' ? 'page' : undefined">Ticket Defender</Link>
            </nav>

            <article class="legal-card">
                <TermsConditions v-if="document === 'terms'" />
                <DefenderTerms v-else-if="document === 'defender'" />
                <PrivacyNotice v-else />
            </article>
        </main>

        <SiteFooter />
        <MobileBottomNav @open-login="openLogin" />

        <PhoneLoginModal
            :show="showPhoneLoginModal"
            @close="showPhoneLoginModal = false"
            @switch-to-login="switchTo('login')"
            @switch-to-register="switchTo('register')"
            @code-sent="handleCodeSent"
        />
        <VerifyCodeModal
            :show="showVerifyCodeModal"
            :lada="verifyLada"
            :telefono="verifyTelefono"
            :canal="verifyCanal"
            @close="showVerifyCodeModal = false"
            @verified="showVerifyCodeModal = false"
            @resend="switchTo('phone')"
            @switch-to-login="switchTo('login')"
            @switch-to-register="switchTo('register')"
        />
        <LoginModal :show="showLoginModal" @close="showLoginModal = false" @switch-to-register="switchTo('register')" />
        <RegisterModal :show="showRegisterModal" @close="showRegisterModal = false" @switch-to-login="switchTo('login')" />
    </div>
</template>

<script setup>
import { ref } from "vue";
import { Link } from "@inertiajs/vue3";
import SeoHead from "@/components/SeoHead.vue";
import SiteHeader from "@/components/SiteHeader.vue";
import SiteFooter from "@/components/SiteFooter.vue";
import MobileBottomNav from "@/components/MobileBottomNav.vue";
import PhoneLoginModal from "@/components/PhoneLoginModal.vue";
import VerifyCodeModal from "@/components/VerifyCodeModal.vue";
import LoginModal from "@/components/LoginModal.vue";
import RegisterModal from "@/components/RegisterModal.vue";
import PrivacyNotice from "@/components/legal/PrivacyNotice.vue";
import TermsConditions from "@/components/legal/TermsConditions.vue";
import DefenderTerms from "@/components/legal/DefenderTerms.vue";

defineProps({
    document: { type: String, required: true },
    title: { type: String, required: true },
    updatedAt: { type: String, required: true },
});

const showPhoneLoginModal = ref(false);
const showVerifyCodeModal = ref(false);
const showLoginModal = ref(false);
const showRegisterModal = ref(false);

const verifyLada = ref("52");
const verifyTelefono = ref("");
const verifyCanal = ref("whatsapp");

function switchTo(modal) {
    showPhoneLoginModal.value = modal === "phone";
    showVerifyCodeModal.value = modal === "verify";
    showLoginModal.value = modal === "login";
    showRegisterModal.value = modal === "register";
}

const openLogin = () => switchTo("phone");
const openRegister = () => switchTo("register");

function handleCodeSent(data) {
    verifyLada.value = data.lada;
    verifyTelefono.value = data.telefono;
    verifyCanal.value = data.canal;
    switchTo("verify");
}
</script>

<style scoped>
.page-layout {
    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

.legal-page {
    flex: 1;
    width: 100%;
    max-width: 820px;
    padding-block: var(--space-8) var(--space-16);
}

.legal-head {
    margin-bottom: var(--space-5);
    padding-bottom: var(--space-4);
    border-bottom: 1px solid var(--color-border);
}

.legal-kicker {
    color: var(--color-brand);
    font-size: var(--text-sm);
    font-weight: 700;
}

.legal-title {
    font-size: var(--text-3xl);
    font-weight: 800;
    letter-spacing: -0.02em;
    text-wrap: balance;
}

.legal-updated {
    margin-top: 6px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
}

.legal-switch {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: var(--space-5);
}

.legal-switch a {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 16px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 999px;
    color: var(--color-text-secondary);
    font-size: var(--text-sm);
    font-weight: 600;
}

.legal-switch a:hover {
    color: #fff;
}

.legal-switch a[aria-current="page"] {
    border-color: var(--color-brand);
    background: rgba(78, 203, 160, 0.12);
    color: var(--color-brand);
}

.legal-switch a:focus-visible,
.legal-card :deep(a:focus-visible) {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}

.legal-card {
    display: grid;
    gap: 18px;
    padding: clamp(22px, 5vw, 40px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 16px;
    background: linear-gradient(180deg, #191925 0%, #15151f 100%);
    color: #c4c4d8;
    font-size: clamp(15px, 1vw + 11px, 16px);
    line-height: 1.75;
    text-wrap: pretty;
}

.legal-card :deep(section) {
    display: grid;
    gap: 12px;
    padding-top: 18px;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
}

.legal-card :deep(h2) {
    color: #fff;
    font-size: clamp(17px, 1vw + 13px, 19px);
    font-weight: 700;
    line-height: 1.35;
}

.legal-card :deep(section.legal-first) {
    padding-top: 0;
    border-top: 0;
}

.legal-card :deep(h3) {
    margin-top: 6px;
    color: #fff;
    font-size: clamp(15px, 0.6vw + 13px, 16.5px);
    font-weight: 700;
}

.legal-card :deep(strong) {
    color: #fff;
    font-weight: 700;
}

.legal-card :deep(a) {
    color: var(--color-brand);
    text-decoration: underline;
    text-underline-offset: 3px;
}

.legal-card :deep(ul) {
    display: grid;
    gap: 8px;
    padding-left: 1.25em;
    list-style: disc;
}

.legal-card :deep(ul ul) {
    margin-top: 8px;
    list-style: circle;
}

.legal-card :deep(li::marker) {
    color: var(--color-brand);
}

.legal-card :deep(.legal-lead) {
    color: #fff;
    font-weight: 600;
}

.legal-card :deep(.legal-note) {
    margin-top: 8px;
}
</style>
