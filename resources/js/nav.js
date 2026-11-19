import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Historique de navigation interne : permet au bouton « Retour » de revenir à la page réellement précédente
 * (avec ses filtres et sa recherche), ou à une page par défaut quand on arrive directement sur la page.
 */
const pile = reactive([]);
let remplace = false;

const PAGES_AUTH = /^\/(connexion|inscription|gestionnaire\/connexion|admin\/connexion)/;

export function suivreNavigation() {
    pile.push(window.location.pathname + window.location.search);

    router.on('before', (e) => {
        remplace = !!e.detail.visit.replace;
    });
    router.on('navigate', (e) => {
        const url = e.detail.page.url;
        if (PAGES_AUTH.test(url)) pile.splice(0, pile.length);
        if (pile.length > 1 && pile[pile.length - 2] === url) { pile.pop(); return; } // retour arrière
        if (pile[pile.length - 1] === url) return; // même page (rechargement partiel)
        if (remplace && pile.length) pile[pile.length - 1] = url;
        else pile.push(url);
        if (pile.length > 40) pile.shift();
    });
}

export const precedent = () => (pile.length > 1 ? pile[pile.length - 2] : null);

/** Nom de la page, avec la préposition : « au catalogue », « à mes réservations »… */
const LIBELLES = [
    [/^\/tableau-de-bord/, 'au tableau de bord'],
    [/^\/equipements\/creer/, 'au nouvel équipement'],
    [/^\/equipements\/\d+\/modifier/, "à la modification de l'équipement"],
    [/^\/equipements\/\d+/, "à la fiche de l'équipement"],
    [/^\/equipements/, 'aux équipements'],
    [/^\/reservations\/nouvelle/, 'à la nouvelle réservation'],
    [/^\/reservations\/\d+\/modifier/, 'à la modification de la demande'],
    [/^\/mes-reservations/, 'à mes réservations'],
    [/^\/calendrier/, 'au calendrier'],
    [/^\/notifications/, 'aux notifications'],
    [/^\/profil/, 'à mon profil'],
    [/^\/demandes/, 'aux demandes'],
    [/^\/categories/, 'aux catégories'],
    [/^\/pannes/, 'aux pannes'],
    [/^\/admin\/utilisateurs/, 'aux utilisateurs'],
    [/^\/admin\/rapports/, 'aux rapports'],
    [/^\/admin\/parametres/, 'aux paramètres'],
];
export const libelleDe = (url) => {
    const chemin = String(url || '').split('?')[0];
    const m = LIBELLES.find(([re]) => re.test(chemin));
    return m ? m[1] : '';
};

/** Page par défaut du bouton retour, quand on n'a pas d'historique interne. */
const PAR_DEFAUT = [
    [/^\/equipements\/creer/, () => '/equipements'],
    [/^\/equipements\/(\d+)\/modifier/, (m) => `/equipements/${m[1]}`],
    [/^\/equipements\/\d+/, () => '/equipements'],
    [/^\/reservations\/nouvelle/, () => '/equipements'],
    [/^\/reservations\/\d+\/modifier/, () => '/mes-reservations'],
];
export const retourParDefaut = (url) => {
    const chemin = String(url || '').split('?')[0];
    if (chemin.startsWith('/tableau-de-bord')) return null;
    for (const [re, f] of PAR_DEFAUT) {
        const m = chemin.match(re);
        if (m) return f(m);
    }
    return '/tableau-de-bord';
};
