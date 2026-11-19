import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import AppLayout from './Layouts/AppLayout.vue';
import { suivreNavigation } from './nav';

createInertiaApp({
    title: (titre) => (titre ? `${titre} — SupAccess` : 'SupAccess'),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Page introuvable : ${name}`);
        if (!name.startsWith('Auth/')) page.default.layout = page.default.layout || AppLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin);

        /* v-reveal : l'élément apparaît en douceur quand il entre dans l'écran. */
        app.directive('reveal', {
            mounted(el) {
                el.classList.add('reveal');
                if (!('IntersectionObserver' in window)) return el.classList.add('in');
                const obs = new IntersectionObserver((entrees) => {
                    if (entrees.some((e) => e.isIntersecting)) { el.classList.add('in'); obs.disconnect(); }
                }, { threshold: 0.08 });
                obs.observe(el);
                el._reveal = obs;
            },
            unmounted(el) { el._reveal && el._reveal.disconnect(); },
        });

        app.mount(el);
    },
    progress: { color: '#f6c21c' },
});

suivreNavigation();

const reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* Effet d'onde au clic sur tous les boutons (.btn) de l'application. */
document.addEventListener(
    'pointerdown',
    (e) => {
        if (reduit || !e.target || !e.target.closest) return;
        const bouton = e.target.closest('.btn');
        if (!bouton || bouton.disabled || bouton.getAttribute('aria-disabled') === 'true') return;
        const r = bouton.getBoundingClientRect();
        const d = Math.max(r.width, r.height) * 2;
        const onde = document.createElement('span');
        onde.className = 'ripple';
        onde.style.width = onde.style.height = `${d}px`;
        onde.style.left = `${e.clientX - r.left - d / 2}px`;
        onde.style.top = `${e.clientY - r.top - d / 2}px`;
        bouton.appendChild(onde);
        onde.addEventListener('animationend', () => onde.remove(), { once: true });
    },
    { passive: true },
);

/* Pendant une requête Inertia, les boutons désactivés affichent un indicateur de chargement. */
router.on('start', () => document.documentElement.classList.add('is-busy'));
router.on('finish', () => document.documentElement.classList.remove('is-busy'));
