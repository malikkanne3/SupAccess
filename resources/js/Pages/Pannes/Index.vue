<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import EquipThumb from '../../Components/EquipThumb.vue';
import Icon from '../../Components/Icon.vue';
import Modal from '../../Components/Modal.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';
import { fmtDate, norm } from '../../utils';

const props = defineProps({ pannes: Array, equipements: Array });
const ouverte = ref(false);
const form = useForm({ equipement_id: '', quantite: 1, description: '' });
const q = ref('');
const etat = ref('');
const nbCours = computed(() => props.pannes.filter((p) => !p.resolue).length);
const options = computed(() => [
    { value: '', label: 'Toutes', count: props.pannes.length },
    { value: 'cours', label: 'En cours', count: nbCours.value, alerte: nbCours.value > 0 },
    { value: 'resolues', label: 'Résolues', count: props.pannes.length - nbCours.value },
]);
const liste = computed(() => {
    const mot = norm(q.value.trim());
    return props.pannes
        .filter((p) => (etat.value === 'cours' ? !p.resolue : etat.value === 'resolues' ? !!p.resolue : true))
        .filter((p) => !mot || norm(`${p.equipement} ${p.description}`).includes(mot));
});
const reinitialiser = () => { q.value = ''; etat.value = ''; };

const maxi = () => props.equipements.find((e) => e.id === form.equipement_id)?.sain ?? 1;
const declarer = () => {
    if (!form.equipement_id) { form.setError('equipement_id', 'Choisissez un équipement.'); return; }
    form.transform(({ equipement_id, ...d }) => d).post(`/equipements/${form.equipement_id}/pannes`, {
        preserveScroll: true,
        onSuccess: () => { ouverte.value = false; form.reset(); },
    });
};
const resoudre = (id) => router.post(`/pannes/${id}/resoudre`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Pannes" />
    <div class="ph">
        <div><h1>Pannes</h1><p>Une panne réduit le stock réservable. Si elle touche une réservation acceptée, c'est à vous de décider : annuler ou proposer un autre équipement.</p></div>
        <button class="btn btn-gold" @click="ouverte = true"><Icon name="alert" :size="18" /> Déclarer une panne</button>
    </div>

    <template v-if="pannes.length">
        <div class="fbar"><SearchBox v-model="q" placeholder="Rechercher un équipement ou une description" label="Rechercher une panne" /></div>
        <FilterChips v-model="etat" :options="options" label="Filtrer par état de la panne" />
        <div v-if="q || etat" class="rcount"><span><b>{{ liste.length }}</b> résultat(s)</span><button type="button" @click="reinitialiser">Réinitialiser les filtres</button></div>
    </template>

    <div class="tbl-wrap">
        <table class="tbl stack">
            <thead><tr><th>Équipement</th><th>Exemplaires</th><th>Description</th><th>Déclarée</th><th>État</th><th /></tr></thead>
            <tbody>
                <tr v-if="!pannes.length"><td colspan="6" class="empty"><Icon name="check-circle" :size="36" /><b>Aucune panne enregistrée</b>Le parc fonctionne normalement.</td></tr>
                <tr v-else-if="!liste.length"><td colspan="6" class="empty">Aucune panne ne correspond à votre recherche.</td></tr>
                <tr v-for="(p, i) in liste" :key="p.id" class="rise" :style="{ '--i': i }">
                    <td class="b main"><EquipThumb :photo="p.equipement_photo" :taille="34" /><Link :href="`/equipements/${p.equipement_id}`">{{ p.equipement }}</Link></td>
                    <td data-label="Exemplaires">{{ p.quantite }}</td>
                    <td data-label="Description">{{ p.description }}</td>
                    <td data-label="Déclarée">{{ fmtDate(p.declaree) }}</td>
                    <td data-label="État"><span class="chip" :class="p.resolue ? 'green' : 'red'">{{ p.resolue ? 'Résolue' : 'En cours' }}</span></td>
                    <td class="acts" style="text-align: right"><button v-if="!p.resolue" class="btn btn-soft btn-sm" @click="resoudre(p.id)"><Icon name="check" :size="15" /> Résolue</button></td>
                </tr>
            </tbody>
        </table>
    </div>

    <Modal v-if="ouverte" titre="Déclarer une panne" @close="ouverte = false">
        <form @submit.prevent="declarer">
            <div class="fld">
                <label class="f">Équipement</label>
                <select v-model="form.equipement_id" class="in" :class="{ bad: form.errors.equipement_id }">
                    <option value="" disabled>Choisir…</option>
                    <option v-for="e in equipements" :key="e.id" :value="e.id" :disabled="!e.sain">{{ e.nom }} ({{ e.sain }} en état de marche)</option>
                </select>
                <div v-if="form.errors.equipement_id" class="err">{{ form.errors.equipement_id }}</div>
            </div>
            <div class="fld"><label class="f">Exemplaires concernés</label><input v-model="form.quantite" type="number" min="1" :max="maxi()" class="in" /><div v-if="form.errors.quantite" class="err">{{ form.errors.quantite }}</div></div>
            <div class="fld"><label class="f">Description</label><textarea v-model="form.description" class="in" /><div v-if="form.errors.description" class="err">{{ form.errors.description }}</div></div>
            <div class="foot"><button type="button" class="btn btn-ghost" @click="ouverte = false">Annuler</button><button class="btn btn-red" :disabled="form.processing">Enregistrer la panne</button></div>
        </form>
    </Modal>
</template>
