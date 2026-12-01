<template>
    <SeoHead />

    <div class="page-layout">
        <SiteHeader @open-login="openLogin" @open-register="openRegister" />

        <main id="main-content" class="container about-page">
            <header class="about-head">
                <div>
                    <p class="about-kicker">Nosotros</p>
                    <h1 class="about-title">Nuestra historia</h1>
                </div>
                <span class="about-badge" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z" /><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z" /></svg>
                </span>
            </header>

            <article class="about-card">
                <img src="/logo_blanco.png" alt="DeBoleto" class="about-logo" width="200" height="60" />

                <div class="about-story">
                    <p>
                        Somos una empresa mexicana fundada en 2017. Nuestra marca nace del modismo
                        <strong>“de volada”</strong>, utilizado popularmente para indicar una acción rápida. Trasladamos ese
                        concepto a la venta de boletos con un doble propósito: garantizar una compra rápida y eficiente desde
                        el lugar que te encuentres.
                    </p>
                    <p>
                        En DeBoleto nos define la pasión por la innovación. Implementamos constantemente tecnología de
                        vanguardia en nuestro sistema para que cada compra sea fácil, intuitiva y 100% segura.
                    </p>
                    <p>
                        Somos una plataforma de boletaje versátil donde puedes comprar o vender entradas para todo tipo de
                        experiencias: desde conciertos y obras de teatro, hasta eventos deportivos como béisbol, fútbol y
                        carreras atléticas.
                    </p>
                </div>

                <footer class="about-motto">
                    <span>Nuestro lema</span>
                    <strong>Compra rápido ¡DeBoleto!</strong>
                </footer>
            </article>

            <div class="about-cta">
                <Link :href="route('home')" class="about-btn">Ver eventos</Link>
            </div>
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

.about-page {
    flex: 1;
    width: 100%;
    max-width: 820px;
    padding-block: var(--space-8) var(--space-16);
}

.about-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: var(--space-4);
    margin-bottom: var(--space-6);
    padding-bottom: var(--space-4);
    border-bottom: 1px solid var(--color-border);
}

.about-kicker {
    color: var(--color-brand);
    font-size: var(--text-sm);
    font-weight: 700;
    letter-spacing: 0.1em;
    text-transform: uppercase;
}

.about-title {
    font-size: var(--text-3xl);
    font-weight: 800;
    letter-spacing: -0.02em;
}

.about-badge {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 44px;
    height: 44px;
    border: 1px solid rgba(78, 203, 160, 0.3);
    border-radius: 50%;
    background: rgba(78, 203, 160, 0.1);
    color: var(--color-brand);
}

.about-card {
    padding: clamp(24px, 6vw, 44px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 16px;
    background: linear-gradient(180deg, #191925 0%, #15151f 100%);
    box-shadow: 0 8px 24px -12px rgba(0, 0, 0, 0.6);
}

.about-logo {
    display: block;
    width: min(200px, 60%);
    height: auto;
    margin: 0 auto clamp(24px, 5vw, 32px);
}

.about-story {
    display: grid;
    gap: 20px;
    color: #c4c4d8;
    font-size: clamp(15px, 1.2vw + 11px, 16.5px);
    line-height: 1.8;
    text-wrap: pretty;
}

.about-story strong {
    color: var(--color-brand);
    font-weight: 800;
}

.about-motto {
    display: grid;
    gap: 6px;
    margin-top: clamp(28px, 6vw, 40px);
    padding-top: clamp(24px, 5vw, 30px);
    border-top: 1px dashed rgba(255, 255, 255, 0.14);
    text-align: center;
}

.about-motto span {
    color: var(--color-text-secondary);
    font-size: var(--text-xs);
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.about-motto strong {
    color: var(--color-brand);
    font-size: clamp(20px, 4vw, 26px);
    font-weight: 800;
    letter-spacing: 0.02em;
    text-transform: uppercase;
}

.about-cta {
    display: flex;
    justify-content: center;
    margin-top: var(--space-8);
}

.about-btn {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding: 0 22px;
    border-radius: var(--radius-md);
    background: var(--color-brand);
    color: #06291d;
    font-size: var(--text-sm);
    font-weight: 800;
}

.about-btn:focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}
</style>
