<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import Avatar from '../../Components/Avatar.vue';
import Modal from '../../Components/Modal.vue';
import PhotoPicker from '../../Components/PhotoPicker.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';
import { fmtDate, ROLES } from '../../utils';

const props = defineProps({ users: Object, filtres: Object, resume: Object });
const moi = usePage().props.auth.user.id;
const q = ref(props.filtres.q || '');
const role = ref(props.filtres.role || '');
const statut = ref(props.filtres.statut || '');
const ouverte = ref(false);
const form = useForm({ name: '', email: '', role: 'gestionnaire', service: '', password: '', photo: null });

const actifs = computed(() => !!(q.value || role.value || statut.value));
const requete = () => router.get('/admin/utilisateurs', { q: q.value || undefined, role: role.value || undefined, statut: statut.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
let t;
watch(q, () => { clearTimeout(t); t = setTimeout(requete, 300); });
watch([role, statut], requete);
const reinitialiser = () => { q.value = ''; role.value = ''; statut.value = ''; };

const pastilles = computed(() => [
    { value: '', label: 'Tous', count: props.resume.total },
    { value: 'actif', label: 'Actifs', count: props.resume.actifs },
    { value: 'inactif', label: 'Désactivés', count: props.resume.inactifs },
    { value: 'retard', label: 'Matériel non rendu', count: props.resume.en_retard, alerte: props.resume.en_retard > 0 },
    { value: 'sans_photo', label: 'Sans photo', count: props.resume.sans_photo },
]);

const creer = () => form.post('/admin/utilisateurs', { preserveScroll: true, onSuccess: () => { ouverte.value = false; form.reset(); } });
const maj = (u, champs) => router.put(`/admin/utilisateurs/${u.id}`, { role: u.role, actif: u.actif, ...champs }, { preserveScroll: true });
const generer = () => { form.password = Math.random().toString(36).slice(2, 7) + Math.random().toString(36).slice(2, 7).toUpperCase() + '#7'; };
const chipRole = { demandeur: '', gestionnaire: 'green', admin: 'purple' };

// Compte bloqué après 5 échecs de connexion : déblocage manuel (sinon, il se débloque en réinitialisant le mot de passe).
const debloquer = (u) => router.post(`/admin/utilisateurs/${u.id}/debloquer`, {}, { preserveScroll: true });

// Réinitialisation du mot de passe par l'admin : lien envoyé par e-mail, ou mot de passe provisoire remis de vive voix.
const aReinit = ref(null);
const reinit = useForm({ mode: 'lien', password: '' });
const ouvrirReinit = (u) => { reinit.reset(); reinit.clearErrors(); aReinit.value = u; };
const genererReinit = () => { reinit.mode = 'provisoire'; reinit.password = Math.random().toString(36).slice(2, 7) + Math.random().toString(36).slice(2, 7).toUpperCase() + '#7'; };
const envoyerReinit = () => reinit.post(`/admin/utilisateurs/${aReinit.value.id}/mot-de-passe`, { preserveScroll: true, onSuccess: () => { aReinit.value = null; reinit.reset(); } });

// Suppression d'un compte (avec confirmation) : gestionnaires et demandeurs, ou un admin créé par soi-même.
const aSupprimer = ref(null);
const suppression = ref(false);
const supprimer = () => {
    suppression.value = true;
    router.delete(`/admin/utilisateurs/${aSupprimer.value.id}`, {
        preserveScroll: true,
        onFinish: () => { suppression.value = false; aSupprimer.value = null; },
    });
};
// Désactivation : confirmation, car la personne est prévenue par e-mail.
const aDesactiver = ref(null);
const desactiver = () => { maj(aDesactiver.value, { actif: false }); aDesactiver.value = null; };
</script>

<template>
    <Head title="Utilisateurs" />
    <div class="ph">
        <div><h1>Utilisateurs</h1><p>Gérez les comptes, les rôles et l'accès. Cliquez sur une photo pour l'agrandir et identifier la personne. Un compte désactivé ne peut plus se connecter (la personne est prévenue par e-mail), mais son historique est conservé. La suppression est définitive.</p></div>
        <button class="btn btn-gold" @click="ouverte = true"><Icon name="plus" :size="18" /> Créer un compte</button>
    </div>

    <div class="fbar">
        <SearchBox v-model="q" placeholder="Nom, e-mail ou service" label="Rechercher un utilisateur" />
        <select v-model="role" class="in" aria-label="Rôle"><option value="">Tous les rôles</option><option v-for="(l, k) in ROLES" :key="k" :value="k">{{ l }}</option></select>
    </div>
    <FilterChips v-model="statut" :options="pastilles" label="Filtrer par état du compte" />

    <div class="rcount">
        <span><b>{{ users.total }}</b> utilisateur(s) trouvé(s)</span>
        <button v-if="actifs" type="button" @click="reinitialiser">Réinitialiser les filtres</button>
    </div>

    <div class="tbl-wrap">
        <table class="tbl stack">
            <thead><tr><th>Utilisateur</th><th>Service</th><th>Rôle</th><th>Réservations</th><th>Inscrit le</th><th>Accès</th></tr></thead>
            <tbody>
                <tr v-if="!users.data.length"><td colspan="6" class="empty">Aucun utilisateur ne correspond à votre recherche.</td></tr>
                <tr v-for="(u, i) in users.data" :key="u.id" class="rise" :style="{ '--i': i }">
                    <td class="main">
                        <div class="person">
                            <Avatar :photo="u.photo_url" :nom="u.name" :size="46" zoom :off="!u.actif" :sous="u.email" />
                            <div>
                                <div class="b">{{ u.name }} <span v-if="!u.actif" class="chip gray">Désactivé</span> <span v-if="u.bloque" class="chip red" title="Compte bloqué après 5 échecs de connexion">Bloqué</span></div>
                                <div class="small muted">{{ u.email }}</div>
                                <div v-if="u.non_rendus" class="mt-s"><span class="chip red">{{ u.non_rendus }} équipement(s) non rendu(s)</span></div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Service">{{ u.service || '—' }}</td>
                    <td data-label="Rôle">
                        <select class="in" style="padding: 6px 10px; width: auto" :value="u.role" :disabled="u.id === moi" :aria-label="`Rôle de ${u.name}`" @change="maj(u, { role: $event.target.value })">
                            <option v-for="(l, k) in ROLES" :key="k" :value="k">{{ l }}</option>
                        </select>
                    </td>
                    <td data-label="Réservations">{{ u.reservations }}</td>
                    <td data-label="Inscrit le">{{ fmtDate(u.created_at) }}</td>
                    <td data-label="Accès" class="acts">
                        <div v-if="u.id !== moi" class="row wrap" style="gap: 8px">
                            <button class="btn btn-sm" :class="u.actif ? 'btn-ghost' : 'btn-green'" @click="u.actif ? (aDesactiver = u) : maj(u, { actif: true })">{{ u.actif ? 'Désactiver' : 'Réactiver' }}</button>
                            <button v-if="u.bloque" class="btn btn-sm btn-gold" @click="debloquer(u)">Débloquer</button>
                            <button v-if="u.actif" class="btn btn-sm btn-ghost" @click="ouvrirReinit(u)">Mot de passe</button>
                            <button v-if="u.peut_supprimer" class="btn btn-sm btn-red" :aria-label="`Supprimer le compte de ${u.name}`" @click="aSupprimer = u"><Icon name="trash" :size="15" /> Supprimer</button>
                            <span v-else class="chip gray" title="Vous ne pouvez supprimer un compte administrateur que si vous l'avez créé vous-même.">Suppression réservée au créateur</span>
                        </div>
                        <span v-else class="chip">Vous</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-if="users.last_page > 1" class="pager">
        <template v-for="(l, i) in users.links" :key="i">
            <Link v-if="l.url" :href="l.url" :class="{ on: l.active }" preserve-scroll><span v-html="l.label" /></Link>
            <span v-else class="off" v-html="l.label" />
        </template>
    </div>

    <Modal v-if="aDesactiver" titre="Désactiver ce compte ?" :sous="aDesactiver.name" @close="aDesactiver = null">
        <p>{{ aDesactiver.name }} ne pourra plus se connecter ni réserver. <b>Un e-mail l'informera</b> de la désactivation. Son historique est conservé et vous pourrez le réactiver à tout moment.</p>
        <div class="foot"><button class="btn btn-ghost" @click="aDesactiver = null">Annuler</button><button class="btn btn-red" @click="desactiver">Désactiver le compte</button></div>
    </Modal>

    <Modal v-if="aReinit" titre="Réinitialiser le mot de passe" :sous="aReinit.name + ' — ' + aReinit.email" @close="aReinit = null">
        <form @submit.prevent="envoyerReinit" novalidate>
            <label class="row" style="gap: 10px; align-items: flex-start; margin-bottom: 12px; cursor: pointer">
                <input v-model="reinit.mode" type="radio" value="lien" style="margin-top: 4px" />
                <span><b>Envoyer un lien par e-mail</b> (recommandé)<br /><span class="small">{{ aReinit.name }} choisit lui-même son nouveau mot de passe. Vous ne connaissez jamais son mot de passe.</span></span>
            </label>
            <label class="row" style="gap: 10px; align-items: flex-start; margin-bottom: 12px; cursor: pointer">
                <input v-model="reinit.mode" type="radio" value="provisoire" style="margin-top: 4px" />
                <span><b>Définir un mot de passe provisoire</b><br /><span class="small">À communiquer directement à la personne (il n'est pas envoyé par e-mail).</span></span>
            </label>
            <div v-if="reinit.mode === 'provisoire'" class="fld">
                <div class="row"><input v-model="reinit.password" class="in" :class="{ bad: reinit.errors.password }" placeholder="8 caractères minimum" /><button type="button" class="btn btn-ghost" @click="genererReinit">Générer</button></div>
                <div v-if="reinit.errors.password" class="err">{{ reinit.errors.password }}</div>
            </div>
            <p class="small" style="margin: 0 0 4px">Ses sessions ouvertes seront fermées, son compte débloqué s'il l'était, et l'action sera inscrite au journal.</p>
            <div class="foot"><button type="button" class="btn btn-ghost" @click="aReinit = null">Annuler</button><button class="btn" :disabled="reinit.processing">{{ reinit.mode === 'lien' ? 'Envoyer le lien' : 'Enregistrer le mot de passe' }}</button></div>
        </form>
    </Modal>

    <Modal v-if="aSupprimer" titre="Supprimer ce compte ?" :sous="aSupprimer.name" @close="aSupprimer = null">
        <div class="banner red"><Icon name="alert" :size="20" /><div>Cette action est <b>définitive</b>.</div></div>
        <ul class="small" style="margin: 0 0 14px; padding-left: 18px; line-height: 1.7">
            <li>Ses demandes en attente et réservations à venir sont annulées.</li>
            <li>Sa photo, son adresse e-mail et son accès sont effacés (l'adresse pourra être réutilisée).</li>
            <li>Son nom reste dans l'historique des réservations, pour les rapports.</li>
            <li>Impossible si du matériel est en cours d'emprunt ou non rendu.</li>
        </ul>
        <div class="foot"><button class="btn btn-ghost" @click="aSupprimer = null">Annuler</button><button class="btn btn-red" :disabled="suppression" @click="supprimer">Supprimer définitivement</button></div>
    </Modal>

    <Modal v-if="ouverte" titre="Créer un compte" sous="Réservé aux comptes gestionnaire et administrateur. Les demandeurs s'inscrivent eux-mêmes." @close="ouverte = false">
        <form @submit.prevent="creer" novalidate>
            <div class="fld"><label class="f">Nom complet</label><input v-model="form.name" class="in" :class="{ bad: form.errors.name }" /><div v-if="form.errors.name" class="err">{{ form.errors.name }}</div></div>
            <div class="fld"><label class="f">Adresse e-mail</label><input v-model="form.email" type="email" class="in" :class="{ bad: form.errors.email }" /><div v-if="form.errors.email" class="err">{{ form.errors.email }}</div></div>
            <div class="cols2">
                <div class="fld"><label class="f">Rôle</label><select v-model="form.role" class="in"><option value="gestionnaire">Gestionnaire</option><option value="admin">Administration</option></select></div>
                <div class="fld"><label class="f">Service</label><input v-model="form.service" class="in" placeholder="Ex. Service logistique" /></div>
            </div>
            <div class="fld"><label class="f">Mot de passe provisoire</label><div class="row"><input v-model="form.password" class="in" :class="{ bad: form.errors.password }" /><button type="button" class="btn btn-ghost" @click="generer">Générer</button></div><div v-if="form.errors.password" class="err">{{ form.errors.password }}</div></div>
            <PhotoPicker v-model="form.photo" :erreur="form.errors.photo" titre="Photo de la personne (obligatoire)" aide="Obligatoire : elle permet d'identifier la personne dans l'application. Visage visible, de face." />
            <div class="foot"><button type="button" class="btn btn-ghost" @click="ouverte = false">Annuler</button><button class="btn" :disabled="form.processing">Créer le compte</button></div>
        </form>
    </Modal>
</template>
