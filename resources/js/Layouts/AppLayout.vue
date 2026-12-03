<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../Components/Icon.vue';
import Avatar from '../Components/Avatar.vue';
import BackLink from '../Components/BackLink.vue';
import { ROLES } from '../utils';
import { retourParDefaut } from '../nav';

const page = usePage();
const user = computed(() => page.props.auth.user);
const ouvert = ref(false);
const toast = ref(null);
let minuterie;
let compteur = 0;

// Compteurs « en direct » : initialisés par le serveur, puis mis à jour par le sondage ci-dessous.
const live = reactive({ non_lues: page.props.non_lues || 0, en_attente: page.props.en_attente || 0, prolongations: page.props.prolongations || 0, dernier: page.props.dernier_notif || 0 });
watch(() => [page.props.non_lues, page.props.en_attente, page.props.prolongations], ([a, b, c]) => { live.non_lues = a || 0; live.en_attente = b || 0; live.prolongations = c || 0; });

const MENUS = {
    demandeur: [
        ['/tableau-de-bord', 'Tableau de bord', 'home'],
        ['/equipements', 'Équipements', 'box'],
        ['/calendrier', 'Mon calendrier', 'calendar'],
        ['/mes-reservations', 'Mes réservations', 'clipboard'],
        ['/notifications', 'Notifications', 'bell'],
        ['/profil', 'Mon profil', 'user'],
    ],
    gestionnaire: [
        ['/tableau-de-bord', 'Tableau de bord', 'home'],
        ['/demandes', 'Demandes', 'clipboard'],
        ['/equipements', 'Équipements', 'box'],
        ['/categories', 'Catégories', 'layers'],
        ['/pannes', 'Pannes', 'alert'],
        ['/calendrier', 'Calendrier global', 'calendar'],
        ['/notifications', 'Alertes', 'bell'],
        ['/profil', 'Mon profil', 'user'],
    ],
    admin: [
        ['/tableau-de-bord', 'Tableau de bord', 'home'],
        ['/admin/utilisateurs', 'Utilisateurs', 'users'],
        ['/admin/rapports', 'Rapports', 'chart'],
        ['/admin/journal', "Journal d'activité", 'shield'],
        ['/admin/parametres', 'Paramètres', 'sliders'],
        ['/profil', 'Mon profil', 'user'],
    ],
};

// Barre d'onglets du téléphone : les 5 destinations principales de chaque rôle.
const ONGLETS = {
    demandeur: [['/tableau-de-bord', 'Accueil', 'home'], ['/equipements', 'Matériel', 'box'], ['/mes-reservations', 'Réservations', 'clipboard'], ['/notifications', 'Alertes', 'bell'], ['/profil', 'Profil', 'user']],
    gestionnaire: [['/tableau-de-bord', 'Accueil', 'home'], ['/demandes', 'Demandes', 'clipboard'], ['/equipements', 'Matériel', 'box'], ['/pannes', 'Pannes', 'alert'], ['/profil', 'Profil', 'user']],
    admin: [['/tableau-de-bord', 'Accueil', 'home'], ['/admin/utilisateurs', 'Comptes', 'users'], ['/admin/rapports', 'Rapports', 'chart'], ['/admin/parametres', 'Réglages', 'sliders'], ['/profil', 'Profil', 'user']],
};

const menu = computed(() => MENUS[user.value.role] || []);
const onglets = computed(() => ONGLETS[user.value.role] || []);
const actif = (href) => page.url === href || page.url.startsWith(href + '/') || page.url.startsWith(href + '?');
const menuLateral = computed(() => menu.value.filter((m) => m[0] !== '/profil'));
const indexActif = computed(() => menuLateral.value.findIndex((m) => actif(m[0])));
const titre = computed(() => (menu.value.find((m) => actif(m[0])) || ['', page.url.startsWith('/reservations') ? 'Réservation' : 'SupAccess'])[1]);
const aujourdhui = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
const retour = computed(() => retourParDefaut(page.url));
const surProfil = computed(() => actif('/profil'));

const badge = (href) => {
    if (href === '/notifications' && live.non_lues) return live.non_lues;
    if (href === '/demandes' && (live.en_attente || live.prolongations)) return live.en_attente + live.prolongations;
    return 0;
};

// Thème du rôle : posé sur <html> pour que les fenêtres modales (hors de la coque) en profitent aussi.
watch(() => user.value.role, (r) => (document.documentElement.dataset.role = r), { immediate: true });
onBeforeUnmount(() => delete document.documentElement.dataset.role);

watch(
    () => page.props.flash,
    (f) => {
        const m = f?.success ? { type: 'success', texte: f.success } : f?.error ? { type: 'error', texte: f.error } : null;
        if (!m) return;
        toast.value = { ...m, id: ++compteur };
        clearTimeout(minuterie);
        minuterie = setTimeout(() => (toast.value = null), 4500);
    },
    { immediate: true, deep: true },
);

router.on('navigate', () => (ouvert.value = false));

// Notifications en temps réel : toutes les 8 secondes (onglet visible), on récupère compteurs et nouveautés
// sans recharger la page. Les pages concernées se rafraîchissent d'elles-mêmes quand une notification arrive.
const PAGES_LIVE = ['Dashboard', 'Notifications/Index', 'Reservations/Gestion', 'Reservations/Mes', 'Pannes/Index', 'Calendrier/Index'];
let sondage;
async function interroger() {
    if (document.hidden) return;
    try {
        const rep = await fetch(`/notifications/live?apres=${live.dernier}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (rep.status === 401) {
            // Le compte s'est connecté ailleurs : cette session est fermée, retour au portail de connexion.
            const j = await rep.json().catch(() => ({}));
            window.location.href = j.redirection || '/connexion';
            return;
        }
        if (!rep.ok) return; // erreur passagère : on réessaiera
        const d = await rep.json();
        live.non_lues = d.non_lues;
        live.en_attente = d.en_attente;
        live.prolongations = d.prolongations;
        if (d.nouvelles.length) {
            const n = d.nouvelles[d.nouvelles.length - 1];
            toast.value = { type: n.type === 'danger' ? 'error' : 'success', texte: d.nouvelles.length > 1 ? `${d.nouvelles.length} nouvelles notifications` : n.message, id: ++compteur };
            clearTimeout(minuterie);
            minuterie = setTimeout(() => (toast.value = null), 6000);
            if (PAGES_LIVE.includes(page.component)) router.reload({ preserveScroll: true, preserveState: true });
        }
        live.dernier = Math.max(live.dernier, d.dernier_id);
    } catch {
        /* réseau indisponible : silence */
    }
}
onMounted(() => {
    sondage = setInterval(interroger, 8000);
    document.addEventListener('visibilitychange', interroger);
});
onBeforeUnmount(() => {
    clearInterval(sondage);
    document.removeEventListener('visibilitychange', interroger);
});
const deconnexion = () => router.post('/deconnexion');
</script>

<template>
    <div class="shell">
        <div class="scrim" :class="{ on: ouvert }" @click="ouvert = false" />

        <aside class="side" :class="{ open: ouvert }">
            <div class="brand">
                <div>
                    <Link href="/tableau-de-bord" class="brand-link" aria-label="SupAccess : retour au tableau de bord"><img src="/brand/logo-complet-fond-bleu.png" alt="SupAccess, SUPDECO Dakar" class="brand-img" /></Link>
                    <small>{{ ROLES[user.role] }}</small>
                </div>
            </div>

            <nav class="nav" :style="{ '--i': Math.max(indexActif, 0) }" aria-label="Navigation principale">
                <span v-if="indexActif >= 0" class="nav-pill" aria-hidden="true" />
                <Link v-for="m in menuLateral" :key="m[0]" :href="m[0]" :class="{ on: actif(m[0]) }">
                    <Icon :name="m[2]" :size="20" />
                    <span>{{ m[1] }}</span>
                    <span v-if="badge(m[0])" class="count">{{ badge(m[0]) }}</span>
                </Link>
            </nav>

            <div class="grow" />
            <Link href="/profil" class="me" :class="{ on: surProfil }" title="Voir et modifier mon profil" aria-label="Mon profil">
                <Avatar :photo="user.photo_url" :nom="user.name" :initiales="user.initiales" :size="44" />
                <div class="who">
                    <b>{{ user.name }}</b>
                    <small>{{ user.service || ROLES[user.role] }}</small>
                </div>
                <Icon name="right" :size="18" class="chev" />
            </Link>
            <button class="btn-logout" @click="deconnexion"><Icon name="logout" :size="18" /> Déconnexion</button>
        </aside>

        <section class="main">
            <header class="top">
                <button class="burger" aria-label="Ouvrir le menu" @click="ouvert = !ouvert"><Icon name="menu" /></button>
                <h2>{{ titre }}</h2>
                <div class="sp" />
                <span class="date">{{ aujourdhui }}</span>
                <Link v-if="user.role !== 'admin'" href="/notifications" class="bell" aria-label="Notifications">
                    <Icon name="bell" :size="20" />
                    <i v-if="live.non_lues">{{ live.non_lues }}</i>
                </Link>
                <Link href="/profil" class="top-av" aria-label="Mon profil"><Avatar :photo="user.photo_url" :nom="user.name" :initiales="user.initiales" :size="40" ring /></Link>
            </header>
            <main class="content" scroll-region>
                <Transition name="page" mode="out-in">
                    <div :key="page.component" class="page">
                        <BackLink v-if="retour" :href="retour" />
                        <slot />
                    </div>
                </Transition>
            </main>
        </section>

        <nav class="tabbar" aria-label="Navigation rapide">
            <Link v-for="o in onglets" :key="o[0]" :href="o[0]" :class="{ on: actif(o[0]) }">
                <Icon :name="o[2]" :size="22" />
                <span class="t">{{ o[1] }}</span>
                <span v-if="badge(o[0])" class="count">{{ badge(o[0]) }}</span>
            </Link>
        </nav>

        <Transition name="toast">
            <div v-if="toast" :key="toast.id" class="toast" :class="toast.type" role="status">
                <span class="toast-ic"><Icon :name="toast.type === 'error' ? 'alert' : 'check-circle'" :size="18" /></span>
                <span class="toast-tx">{{ toast.texte }}</span>
                <button class="toast-x" aria-label="Fermer la notification" @click="toast = null"><Icon name="x" :size="16" /></button>
                <i class="toast-bar" />
            </div>
        </Transition>
    </div>
</template>
