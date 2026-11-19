<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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
    if (href === '/notifications' && page.props.non_lues) return page.props.non_lues;
    if (href === '/demandes' && page.props.en_attente) return page.props.en_attente;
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
const deconnexion = () => router.post('/deconnexion');
</script>

<template>
    <div class="shell">
        <div class="scrim" :class="{ on: ouvert }" @click="ouvert = false" />

        <aside class="side" :class="{ open: ouvert }">
            <div class="brand">
                <div>
                    <img src="/brand/logo-complet-fond-bleu.png" alt="SupAccess, SUPDECO Dakar" class="brand-img" />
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
                    <i v-if="page.props.non_lues">{{ page.props.non_lues }}</i>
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
