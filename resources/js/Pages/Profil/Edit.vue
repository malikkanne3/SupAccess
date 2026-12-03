<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import Avatar from '../../Components/Avatar.vue';
import Modal from '../../Components/Modal.vue';
import PhotoPicker from '../../Components/PhotoPicker.vue';
import NotificationsPush from '../../Components/NotificationsPush.vue';
import Num from '../../Components/Num.vue';
import { fmtDate, forceMotDePasse, LIBELLES_FORCE, ROLES } from '../../utils';

const props = defineProps({ profil: Object, stats: Object });

const infos = useForm({ name: props.profil.name, service: props.profil.service || '' });
const photo = useForm({ photo: null });
const mdp = useForm({ current_password: '', password: '', password_confirmation: '' });
const picker = ref(null);
const voirMdp = ref(false);
const supprOuverte = ref(false);

const enregistrer = () => infos.put('/profil', { preserveScroll: true });
const envoyerPhoto = () => photo.post('/profil/photo', { forceFormData: true, preserveScroll: true, onSuccess: () => photo.reset() });
const supprimerPhoto = () => router.delete('/profil/photo', { preserveScroll: true, onFinish: () => (supprOuverte.value = false) });
const changer = () => mdp.put('/profil/mot-de-passe', { preserveScroll: true, onSuccess: () => mdp.reset() });
const ouvrirPhoto = () => {
    document.getElementById('carte-photo')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    picker.value?.ouvrir();
};

const role = computed(() => props.profil.role);
const ICONE_ROLE = { demandeur: 'user', gestionnaire: 'box', admin: 'shield' };

// Chiffres du bandeau et raccourcis : propres à chaque rôle.
const chiffres = computed(() => {
    const s = props.stats;
    if (role.value === 'gestionnaire') return [[s.traitees, 'Demandes traitées', '/demandes?vue=toutes'], [s.en_attente, 'En attente', '/demandes'], [s.retours, 'Retours attendus', '/demandes?vue=retours']];
    if (role.value === 'admin') return [[s.comptes, 'Comptes', '/admin/utilisateurs'], [s.actifs, 'Actifs', '/admin/utilisateurs?statut=actif'], [s.inactifs, 'Désactivés', '/admin/utilisateurs?statut=inactif']];
    return [[s.total, 'Demandes effectuées', '/mes-reservations?onglet=historique'], [s.rendues, 'Équipements rendus', '/mes-reservations?onglet=historique&statut=RENDUE'], [s.actives, 'Réservations actives', '/mes-reservations']];
});
const raccourcis = computed(() => ({
    demandeur: [['/reservations/nouvelle', 'Nouvelle réservation', 'plus'], ['/mes-reservations', 'Mes réservations', 'clipboard'], ['/calendrier', 'Mon calendrier', 'calendar'], ['/notifications', 'Notifications', 'bell']],
    gestionnaire: [['/demandes', 'Traiter les demandes', 'clipboard'], ['/pannes', 'Pannes en cours', 'alert'], ['/categories', 'Catégories', 'layers'], ['/calendrier', 'Calendrier global', 'calendar']],
    admin: [['/admin/utilisateurs', 'Utilisateurs', 'users'], ['/admin/rapports', 'Rapports', 'chart'], ['/admin/parametres', 'Paramètres', 'sliders']],
}[role.value] || []));

const explicationPhoto = computed(() => (role.value === 'demandeur'
    ? "Cette photo permet à l'école de vous identifier en cas de problème avec le matériel que vous empruntez. Elle n'est visible que par le gestionnaire et l'administration."
    : "Votre photo apparaît dans la barre latérale et sur votre profil. Elle aide l'équipe à vous reconnaître."));

const force = computed(() => forceMotDePasse(mdp.password));
const LIBELLES = LIBELLES_FORCE;
</script>

<template>
    <Head title="Mon profil" />

    <section class="pf-hero">
        <div class="pf-id">
            <div class="pf-av">
                <Avatar :photo="profil.photo_url" :nom="profil.name" :size="116" />
                <button type="button" class="pf-cam" aria-label="Changer ma photo de profil" title="Changer ma photo" @click="ouvrirPhoto"><Icon name="camera" :size="18" /></button>
            </div>
            <div class="pf-info">
                <span class="pf-role"><Icon :name="ICONE_ROLE[role]" :size="14" /> {{ ROLES[role] }}</span>
                <h1>{{ profil.name }}</h1>
                <p>{{ profil.email }}<span v-if="profil.service"> · {{ profil.service }}</span></p>
                <p class="since">Membre depuis le {{ fmtDate(profil.depuis) }}</p>
            </div>
        </div>
        <div class="pf-stats">
            <Link v-for="c in chiffres" :key="c[1]" :href="c[2]" class="pf-stat"><strong><Num :v="c[0]" /></strong><span>{{ c[1] }}</span></Link>
        </div>
    </section>

    <div class="grid g2">
        <div style="display: grid; gap: 18px; align-content: start">
            <form id="carte-photo" v-reveal class="card" @submit.prevent="envoyerPhoto">
                <div class="pf-sec"><span class="ic"><Icon name="camera" :size="19" /></span><div><h3>Photo de profil</h3><p>{{ profil.photo_url ? 'Votre photo actuelle' : 'Aucune photo pour le moment' }}</p></div></div>
                <div v-if="role === 'demandeur' && !profil.photo_url" class="pf-photo-warn"><Icon name="id" :size="18" /><span>Ajoutez votre photo : elle sert à vous identifier au sein de l'école.</span></div>
                <PhotoPicker ref="picker" v-model="photo.photo" :actuelle="profil.photo_url" :erreur="photo.errors.photo" :aide="explicationPhoto" supprimable @supprimer="supprOuverte = true" />
                <div v-if="photo.photo" class="mt" style="display: flex; gap: 10px; flex-wrap: wrap">
                    <button class="btn" :disabled="photo.processing"><Icon name="check" :size="17" /> Enregistrer la photo</button>
                    <button type="button" class="btn btn-ghost" @click="photo.photo = null">Annuler</button>
                </div>
            </form>

            <form v-reveal class="card" novalidate @submit.prevent="enregistrer">
                <div class="pf-sec"><span class="ic"><Icon name="user" :size="19" /></span><div><h3>Informations personnelles</h3><p>Visibles par l'équipe SupAccess</p></div></div>
                <div class="fld"><label class="f" for="nom">Nom complet</label><input id="nom" v-model="infos.name" class="in" :class="{ bad: infos.errors.name }" autocomplete="name" /><div v-if="infos.errors.name" class="err">{{ infos.errors.name }}</div></div>
                <div class="fld"><label class="f" for="mail">Adresse e-mail</label><input id="mail" :value="profil.email" class="in" disabled /><div class="hint">L'adresse e-mail ne peut pas être modifiée.</div></div>
                <div class="fld"><label class="f" for="srv">{{ role === 'demandeur' ? 'Classe ou service' : 'Service ou fonction' }}</label><input id="srv" v-model="infos.service" class="in" /></div>
                <button class="btn" :disabled="infos.processing || !infos.isDirty"><Icon name="check" :size="17" /> Enregistrer</button>
            </form>
        </div>

        <div style="display: grid; gap: 18px; align-content: start">
            <form v-reveal class="card" novalidate @submit.prevent="changer">
                <div class="pf-sec"><span class="ic"><Icon name="lock" :size="19" /></span><div><h3>Mot de passe</h3><p>Choisissez-en un que vous n'utilisez nulle part ailleurs</p></div></div>
                <div class="fld">
                    <label class="f" for="mdp0">Mot de passe actuel</label>
                    <div class="fx">
                        <input id="mdp0" v-model="mdp.current_password" :type="voirMdp ? 'text' : 'password'" class="in pw" :class="{ bad: mdp.errors.current_password }" autocomplete="current-password" />
                        <button type="button" class="trail" :aria-label="voirMdp ? 'Masquer les mots de passe' : 'Afficher les mots de passe'" @click="voirMdp = !voirMdp"><Icon :name="voirMdp ? 'eye-off' : 'eye'" :size="18" /></button>
                    </div>
                    <div v-if="mdp.errors.current_password" class="err">{{ mdp.errors.current_password }}</div>
                </div>
                <div class="fld">
                    <label class="f" for="mdp1">Nouveau mot de passe</label>
                    <input id="mdp1" v-model="mdp.password" :type="voirMdp ? 'text' : 'password'" class="in" :class="{ bad: mdp.errors.password }" autocomplete="new-password" />
                    <div v-if="mdp.password" class="pw-meter" aria-hidden="true"><i v-for="n in 4" :key="n" :class="n <= force ? 'f' + force : ''" /></div>
                    <div v-if="mdp.password" class="hint">Solidité : <b>{{ LIBELLES[force] }}</b>. Utilisez 8 caractères ou plus, avec majuscules, chiffres et symboles.</div>
                    <div v-if="mdp.errors.password" class="err">{{ mdp.errors.password }}</div>
                </div>
                <div class="fld"><label class="f" for="mdp2">Confirmation</label><input id="mdp2" v-model="mdp.password_confirmation" :type="voirMdp ? 'text' : 'password'" class="in" autocomplete="new-password" /></div>
                <button class="btn" :disabled="mdp.processing"><Icon name="lock" :size="17" /> Changer le mot de passe</button>
            </form>

            <NotificationsPush />

            <div v-reveal class="card">
                <div class="pf-sec"><span class="ic"><Icon name="sparkle" :size="19" /></span><div><h3>Raccourcis</h3><p>Accès rapide à vos pages principales</p></div></div>
                <div class="pf-links">
                    <Link v-for="r in raccourcis" :key="r[0]" :href="r[0]" class="link-row" style="padding: 11px 10px; margin: 0 -10px">
                        <span class="qi" style="width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center; background: var(--blue-l); color: var(--blue); flex: none"><Icon :name="r[2]" :size="18" /></span>
                        <span class="grow b">{{ r[1] }}</span><Icon name="right" :size="17" class="chev" />
                    </Link>
                </div>
            </div>
        </div>
    </div>

    <Modal v-if="supprOuverte" titre="Supprimer votre photo ?" :sous="role === 'demandeur' ? 'Sans photo, l\'école aura plus de mal à vous identifier en cas de problème avec le matériel.' : 'Vos initiales seront affichées à la place.'" @close="supprOuverte = false">
        <div class="foot"><button class="btn btn-ghost" @click="supprOuverte = false">Garder ma photo</button><button class="btn btn-red" @click="supprimerPhoto"><Icon name="trash" :size="16" /> Supprimer</button></div>
    </Modal>
</template>
