<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import SearchBox from '../../Components/SearchBox.vue';
import { fmtDT, ROLES } from '../../utils';

const props = defineProps({ entrees: Object, actions: Array, filtres: Object });
const q = ref(props.filtres.q || '');
const action = ref(props.filtres.action || '');
const du = ref(props.filtres.du || '');
const au = ref(props.filtres.au || '');

const requete = () => router.get('/admin/journal', { q: q.value || undefined, action: action.value || undefined, du: du.value || undefined, au: au.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
let t;
watch(q, () => { clearTimeout(t); t = setTimeout(requete, 300); });
watch([action, du, au], requete);
const actifs = computed(() => !!(q.value || action.value || du.value || au.value));
const reinitialiser = () => { q.value = ''; action.value = ''; du.value = ''; au.value = ''; };

// Couleur de la pastille selon la gravité de l'action.
const ton = (a) => {
    if (['connexion_echec', 'compte_supprime', 'panne_declaree'].includes(a)) return 'red';
    if (['compte_desactive', 'demande_refusee', 'prolongation_refusee', 'role_modifie', 'parametres'].includes(a)) return 'amber';
    if (['demande_acceptee', 'prolongation_acceptee', 'compte_cree', 'compte_reactive', 'panne_resolue', 'retour_enregistre'].includes(a)) return 'green';
    return '';
};
</script>

<template>
    <Head title="Journal d'activité" />
    <div class="ph">
        <div><h1>Journal d'activité</h1><p>Qui a fait quoi, quand et depuis quelle adresse : connexions, comptes, décisions sur les demandes, pannes et paramètres. Les entrées ne peuvent pas être modifiées.</p></div>
    </div>

    <div class="fbar">
        <SearchBox v-model="q" placeholder="Personne ou mot de la description" label="Rechercher dans le journal" />
        <select v-model="action" class="in" aria-label="Type d'action">
            <option value="">Toutes les actions</option>
            <option v-for="a in actions" :key="a.id" :value="a.id">{{ a.libelle }}</option>
        </select>
    </div>
    <div class="fbar" style="margin-top: -6px">
        <label class="small muted row" style="gap: 8px">Du <input v-model="du" type="date" class="in" style="width: auto" aria-label="À partir du" /></label>
        <label class="small muted row" style="gap: 8px">Au <input v-model="au" type="date" class="in" style="width: auto" aria-label="Jusqu'au" /></label>
    </div>

    <div class="rcount">
        <span><b>{{ entrees.total }}</b> entrée(s)</span>
        <button v-if="actifs" type="button" @click="reinitialiser">Réinitialiser les filtres</button>
    </div>

    <div class="tbl-wrap">
        <table class="tbl stack">
            <thead><tr><th>Date</th><th>Personne</th><th>Action</th><th>Détail</th><th>Adresse IP</th></tr></thead>
            <tbody>
                <tr v-if="!entrees.data.length"><td colspan="5" class="empty">Aucune entrée ne correspond à votre recherche.</td></tr>
                <tr v-for="e in entrees.data" :key="e.id">
                    <td class="main"><span class="b">{{ fmtDT(e.date) }}</span></td>
                    <td data-label="Personne"><div class="b">{{ e.acteur }}</div><div v-if="e.role" class="small muted">{{ ROLES[e.role] }}</div></td>
                    <td data-label="Action"><span class="chip" :class="ton(e.action)">{{ e.libelle }}</span></td>
                    <td data-label="Détail">{{ e.description }}</td>
                    <td data-label="Adresse IP" class="small muted">{{ e.ip || '—' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-if="entrees.last_page > 1" class="pager">
        <template v-for="(l, i) in entrees.links" :key="i">
            <Link v-if="l.url" :href="l.url" :class="{ on: l.active }" preserve-scroll><span v-html="l.label" /></Link>
            <span v-else class="off" v-html="l.label" />
        </template>
    </div>
</template>
