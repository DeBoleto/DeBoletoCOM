<template>
    <div
        v-if="visible"
        class="intro"
        :class="[`is-${phase}`, { 'is-calm': calm }]"
        @click="skip"
    >
        <div class="intro-panel intro-panel--top" />
        <div class="intro-panel intro-panel--bottom" />

        <div class="intro-stage" aria-hidden="true">
            <canvas v-if="!calm" ref="canvas" class="intro-canvas" />
            <div class="intro-core">
                <span class="intro-ring" />
                <div class="intro-logo">
                    <img src="/logo_blanco.png" alt="" />
                    <span class="intro-shine" />
                </div>
                <p class="intro-title">
                    <span
                        v-for="(char, index) in title"
                        :key="index"
                        class="intro-char"
                        :style="{ '--i': index }"
                        >{{ char === " " ? " " : char }}</span
                    ><span class="intro-caret" />
                </p>
                <p class="intro-sub">{{ subtitle }}</p>
            </div>
        </div>

        <button type="button" class="intro-skip" @click.stop="skip">
            Saltar
        </button>
    </div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";

const props = defineProps({
    cooldownHours: { type: Number, default: 3 },
});

const STORAGE_KEY = "deboleto:launch-intro-seen-at";
const SCAN = [250, 1150];
const CONVERGE = [1150, 1800];
const TEAR_AT = 4700;
const OPEN_AT = 4900;
const OPEN_MS = 650;
const CALM_MS = 3800;

const title = "Bienvenido al nuevo DeBoleto";
const subtitle = "Más rápido. Más fácil. Tu boleto en segundos.";

const visible = ref(false);
const phase = ref("play");
const calm = ref(false);
const canvas = ref(null);

const timers = [];
let frameId = null;
let overflow = "";

function seenRecently() {
    try {
        const seenAt = Number(window.localStorage.getItem(STORAGE_KEY));
        return seenAt > 0 && Date.now() - seenAt < props.cooldownHours * 3600 * 1000;
    } catch {
        return false;
    }
}

function markSeen() {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(Date.now()));
    } catch {
        // Sin almacenamiento se muestra en cada visita.
    }
}

function later(ms, fn) {
    timers.push(window.setTimeout(fn, ms));
}

function clearTimers() {
    timers.splice(0).forEach((id) => window.clearTimeout(id));
}

function open() {
    if (phase.value === "open") return;
    clearTimers();
    phase.value = "open";
    later(calm.value ? 400 : OPEN_MS, hide);
}

function skip() {
    open();
}

function hide() {
    visible.value = false;
    clearTimers();
    if (frameId) cancelAnimationFrame(frameId);
    document.documentElement.style.overflow = overflow;
    window.removeEventListener("keydown", onKey);
}

function onKey(event) {
    if (event.key === "Escape") skip();
}

const clamp = (value) => Math.min(1, Math.max(0, value));
const progress = (elapsed, [from, to]) => clamp((elapsed - from) / (to - from));
const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);

function animateSeats() {
    const el = canvas.value;
    const ctx = el?.getContext("2d");
    if (!ctx) return;

    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const w = window.innerWidth;
    const h = window.innerHeight;
    el.width = w * dpr;
    el.height = h * dpr;
    ctx.scale(dpr, dpr);

    const gap = w < 600 ? 20 : 26;
    const cols = Math.ceil(w / gap) + 1;
    const rows = Math.ceil(h / gap) + 1;
    const ox = (w - (cols - 1) * gap) / 2;
    const oy = (h - (rows - 1) * gap) / 2;
    const spread = Math.min(w, h) * 0.12;

    const seats = [];
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
            const angle = Math.random() * Math.PI * 2;
            const radius = Math.sqrt(Math.random()) * spread;
            seats.push({
                x: ox + c * gap,
                y: oy + r * gap,
                tx: w / 2 + Math.cos(angle) * radius,
                ty: h / 2 + Math.sin(angle) * radius,
                color: Math.random() < 0.2 ? "34, 197, 94" : "78, 203, 160",
            });
        }
    }

    const start = performance.now();

    const frame = (now) => {
        const elapsed = now - start;
        const scanY = -60 + (h + 120) * progress(elapsed, SCAN);
        const converge = ease(progress(elapsed, CONVERGE));
        const fade = clamp(elapsed / 300) * (1 - converge);

        ctx.clearRect(0, 0, w, h);

        for (const seat of seats) {
            const x = seat.x + (seat.tx - seat.x) * converge;
            const y = seat.y + (seat.ty - seat.y) * converge;
            const passed = scanY - seat.y;

            if (passed > 0) {
                const lit = Math.max(0.55, 1 - passed / 400);
                ctx.fillStyle = `rgba(${seat.color}, ${0.18 * lit * fade})`;
                ctx.beginPath();
                ctx.arc(x, y, 5.5, 0, Math.PI * 2);
                ctx.fill();
                ctx.fillStyle = `rgba(${seat.color}, ${lit * fade})`;
                ctx.beginPath();
                ctx.arc(x, y, 2.2, 0, Math.PI * 2);
                ctx.fill();
            } else {
                ctx.fillStyle = `rgba(255, 255, 255, ${0.12 * fade})`;
                ctx.beginPath();
                ctx.arc(x, y, 1.6, 0, Math.PI * 2);
                ctx.fill();
            }
        }

        if (converge === 0 && scanY > -60 && scanY < h + 60) {
            const trail = ctx.createLinearGradient(0, scanY - 90, 0, scanY);
            trail.addColorStop(0, "rgba(78, 203, 160, 0)");
            trail.addColorStop(1, "rgba(78, 203, 160, 0.28)");
            ctx.fillStyle = trail;
            ctx.fillRect(0, scanY - 90, w, 90);

            ctx.save();
            ctx.shadowColor = "#4ecba0";
            ctx.shadowBlur = 18;
            ctx.fillStyle = "#b9f5dd";
            ctx.fillRect(0, scanY - 1, w, 2);
            ctx.restore();
        }

        if (elapsed < CONVERGE[1] + 50 && visible.value) {
            frameId = requestAnimationFrame(frame);
        }
    };

    frameId = requestAnimationFrame(frame);
}

onMounted(async () => {
    if (seenRecently()) return;

    markSeen();
    calm.value = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;
    overflow = document.documentElement.style.overflow;
    document.documentElement.style.overflow = "hidden";
    window.addEventListener("keydown", onKey);
    visible.value = true;

    if (calm.value) {
        later(CALM_MS, open);
        return;
    }

    await nextTick();
    animateSeats();
    later(TEAR_AT, () => (phase.value = "tear"));
    later(OPEN_AT, open);
});

onBeforeUnmount(() => {
    if (visible.value) hide();
});
</script>

<style scoped>
.intro {
    --intro-bg: #0a0a0f;
    --intro-green: #4ecba0;
    --intro-green-2: #22c55e;

    position: fixed;
    inset: 0;
    z-index: 10000;
    cursor: pointer;
    color: #ffffff;
}

.intro-panel {
    position: absolute;
    left: 0;
    right: 0;
    height: 50.5%;
    background:
        radial-gradient(ellipse at 50% 100%, rgba(78, 203, 160, 0.14), transparent 60%),
        var(--intro-bg);
    transition: transform 0.65s cubic-bezier(0.7, 0, 0.2, 1);
}

.intro-panel--top {
    top: 0;
    -webkit-mask:
        radial-gradient(circle 18px at 0 100%, transparent 17px, #000 18px),
        radial-gradient(circle 18px at 100% 100%, transparent 17px, #000 18px);
    -webkit-mask-composite: source-in;
    mask-image:
        radial-gradient(circle 18px at 0 100%, transparent 17px, #000 18px),
        radial-gradient(circle 18px at 100% 100%, transparent 17px, #000 18px);
    mask-composite: intersect;
}

.intro-panel--bottom {
    bottom: 0;
    background:
        radial-gradient(ellipse at 50% 0%, rgba(78, 203, 160, 0.14), transparent 60%),
        var(--intro-bg);
    -webkit-mask:
        radial-gradient(circle 18px at 0 0, transparent 17px, #000 18px),
        radial-gradient(circle 18px at 100% 0, transparent 17px, #000 18px);
    -webkit-mask-composite: source-in;
    mask-image:
        radial-gradient(circle 18px at 0 0, transparent 17px, #000 18px),
        radial-gradient(circle 18px at 100% 0, transparent 17px, #000 18px);
    mask-composite: intersect;
}

.intro-panel::after {
    content: "";
    position: absolute;
    left: 24px;
    right: 24px;
    height: 2px;
    background: repeating-linear-gradient(
        90deg,
        var(--intro-green) 0 10px,
        transparent 10px 18px
    );
    filter: drop-shadow(0 0 6px var(--intro-green));
    transform: scaleX(0);
    transform-origin: left;
    transition: transform 0.25s ease-out;
}

.intro-panel--top::after {
    bottom: 0;
}

.intro-panel--bottom::after {
    top: 0;
}

.is-tear .intro-panel::after,
.is-open .intro-panel::after {
    transform: scaleX(1);
}

.is-open .intro-panel--top {
    transform: translateY(-102%);
}

.is-open .intro-panel--bottom {
    transform: translateY(102%);
}

.intro-stage {
    position: absolute;
    inset: 0;
    transition: opacity 0.2s ease;
}

.is-open .intro-stage {
    opacity: 0;
}

.intro-canvas {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
}

.intro-core {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 18px;
    padding: 0 24px;
    text-align: center;
}

.intro-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 220px;
    height: 220px;
    margin: -110px 0 0 -110px;
    border: 2px solid var(--intro-green);
    border-radius: 50%;
    box-shadow:
        0 0 24px rgba(78, 203, 160, 0.6),
        inset 0 0 24px rgba(78, 203, 160, 0.4);
    opacity: 0;
    animation: intro-ring 0.9s 1.65s ease-out forwards;
}

.intro-logo {
    position: relative;
    width: min(62vw, 300px);
    opacity: 0;
    animation: intro-logo 0.7s 1.3s cubic-bezier(0.2, 0.9, 0.3, 1.2) forwards;
}

.intro-logo img {
    display: block;
    width: 100%;
    height: auto;
}

.intro-shine {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        110deg,
        transparent 35%,
        rgba(255, 255, 255, 0.95) 48%,
        var(--intro-green) 52%,
        transparent 65%
    );
    background-size: 250% 100%;
    background-position: 100% 0;
    -webkit-mask: url("/logo_blanco.png") center / contain no-repeat;
    mask: url("/logo_blanco.png") center / contain no-repeat;
    animation: intro-shine 0.9s 1.75s ease-in-out forwards;
}

.intro-title {
    position: relative;
    margin-top: 6px;
    font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: clamp(16px, 4.4vw, 26px);
    font-weight: 700;
    letter-spacing: 0.04em;
    text-shadow: 0 0 14px rgba(78, 203, 160, 0.55);
}

.intro-char {
    display: inline-block;
    opacity: 0;
    animation: intro-char 0.18s calc(1.65s + var(--i) * 20ms) ease-out forwards;
}

.intro-caret {
    display: inline-block;
    width: 0.55em;
    height: 1.05em;
    margin-left: 4px;
    vertical-align: -0.15em;
    background: var(--intro-green);
    box-shadow: 0 0 10px var(--intro-green);
    opacity: 0;
    animation: intro-caret 0.8s 1.65s steps(1) infinite;
}

.intro-sub {
    color: rgba(255, 255, 255, 0.75);
    font-size: clamp(13px, 3.4vw, 16px);
    font-weight: 500;
    letter-spacing: 0.02em;
    opacity: 0;
    animation: intro-sub 0.5s 2.15s ease-out forwards;
}

.intro-sub::first-letter {
    color: var(--intro-green-2);
}

.intro-skip {
    position: absolute;
    top: max(16px, env(safe-area-inset-top));
    right: 16px;
    z-index: 1;
    padding: 8px 18px;
    border: 1px solid rgba(78, 203, 160, 0.55);
    border-radius: 999px;
    background: rgba(10, 10, 15, 0.6);
    color: #ffffff;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.04em;
    cursor: pointer;
    transition:
        background 0.2s ease,
        opacity 0.2s ease;
}

.intro-skip:hover,
.intro-skip:focus-visible {
    background: var(--intro-green);
    color: var(--intro-bg);
    outline: none;
}

.is-open .intro-skip {
    opacity: 0;
}

.is-calm .intro-logo,
.is-calm .intro-sub {
    animation: intro-fade 0.6s ease-out forwards;
}

.is-calm .intro-char {
    animation: intro-fade 0.6s ease-out forwards;
}

.is-calm .intro-ring,
.is-calm .intro-shine,
.is-calm .intro-caret {
    display: none;
}

.is-calm .intro-panel {
    transition: opacity 0.4s ease;
}

.is-calm.is-open .intro-panel {
    transform: none;
    opacity: 0;
}

.is-calm .intro-panel::after {
    display: none;
}

@keyframes intro-logo {
    from {
        opacity: 0;
        transform: scale(0.6);
        filter: blur(10px) drop-shadow(0 0 0 rgba(78, 203, 160, 0));
    }
    to {
        opacity: 1;
        transform: scale(1);
        filter: blur(0) drop-shadow(0 0 22px rgba(78, 203, 160, 0.55));
    }
}

@keyframes intro-shine {
    to {
        background-position: -50% 0;
    }
}

@keyframes intro-ring {
    from {
        opacity: 1;
        transform: scale(0.3);
    }
    to {
        opacity: 0;
        transform: scale(2.6);
    }
}

@keyframes intro-char {
    from {
        opacity: 0;
        transform: translateY(6px);
        color: var(--intro-green);
    }
    to {
        opacity: 1;
        transform: none;
        color: #ffffff;
    }
}

@keyframes intro-caret {
    0% {
        opacity: 1;
    }
    50% {
        opacity: 0;
    }
}

@keyframes intro-sub {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

@keyframes intro-fade {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
</style>
