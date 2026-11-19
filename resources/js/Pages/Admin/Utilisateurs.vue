<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import Avatar from '../../Components/Avatar.vue';
import Modal from '../../Components/Modal.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';
import { fmtDate, ROLES } from '../../utils';

const props = defineProps({ users: Object, filtres: Object, resume: Object });
const moi = usePage().props.auth.user.id;
const q = ref(props.filtres.q || '');
const role = ref(props.filtres.role || '');
const statut = ref(props.filtres.statut || '');
const ouverte = ref(false);
const form = useForm({ name: '', email: '', role: 'gestionnaire', service: '', password: '' });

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
</script>

<template>
    <Head title="Utilisateurs" />
    <div class="ph">
        <div><h1>Utilisateurs</h1><p>Gérez les comptes, les rôles et l'accès. Cliquez sur une photo pour l'agrandir et identifier la personne. Un compte désactivé ne peut plus se connecter, mais son historique est conservé.</p></div>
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
                                <div class="b">{{ u.name }} <span v-if="!u.actif" class="chip gray">Désactivé</span></div>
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
                        <button v-if="u.id !== moi" class="btn btn-sm" :class="u.actif ? 'btn-ghost' : 'btn-green'" @click="maj(u, { actif: !u.actif })">{{ u.actif ? 'Désactiver' : 'Réactiver' }}</button>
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

    <Modal v-if="ouverte" titre="Créer un compte" sous="Réservé aux comptes gestionnaire et administrateur. Les demandeurs s'inscrivent eux-mêmes." @close="ouverte = false">
        <form @submit.prevent="creer" novalidate>
            <div class="fld"><label class="f">Nom complet</label><input v-model="form.name" class="in" :class="{ bad: form.errors.name }" /><div v-if="form.errors.name" class="err">{{ form.errors.name }}</div></div>
            <div class="fld"><label class="f">Adresse e-mail</label><input v-model="form.email" type="email" class="in" :class="{ bad: form.errors.email }" /><div v-if="form.errors.email" class="err">{{ form.errors.email }}</div></div>
            <div class="cols2">
                <div class="fld"><label class="f">Rôle</label><select v-model="form.role" class="in"><option value="gestionnaire">Gestionnaire</option><option value="admin">Administration</option></select></div>
                <div class="fld"><label class="f">Service</label><input v-model="form.service" class="in" placeholder="Ex. Service logistique" /></div>
            </div>
            <div class="fld"><label class="f">Mot de passe provisoire</label><div class="row"><input v-model="form.password" class="in" :class="{ bad: form.errors.password }" /><button type="button" class="btn btn-ghost" @click="generer">Générer</button></div><div v-if="form.errors.password" class="err">{{ form.errors.password }}</div></div>
            <div class="foot"><button type="button" class="btn btn-ghost" @click="ouverte = false">Annuler</button><button class="btn" :disabled="form.processing">Créer le compte</button></div>
        </form>
    </Modal>
</template>
