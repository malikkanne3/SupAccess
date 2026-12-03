<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';

const props = defineProps({ equipements: Array, categories: Array, filtres: Object });
const role = usePage().props.auth.user.role;
const gestion = role === 'gestionnaire'; // stocks, pannes et états : visibles par le gestionnaire uniquement
const f = reactive({ q: props.filtres.q || '', categorie: props.filtres.categorie || '', etat: props.filtres.etat || '' });
const tri = ref('nom');

let t;
watch(f, () => {
    clearTimeout(t);
    t = setTimeout(() => {
        const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
        router.get('/equipements', params, { preserveState: true, preserveScroll: true, replace: true });
    }, 250);
});

const actifs = computed(() => !!(f.q || f.categorie || f.etat));
const reinitialiser = () => { f.q = ''; f.categorie = ''; f.etat = ''; };
const ETATS = [{ value: '', label: 'Tous' }, { value: 'DISPO', label: 'Disponibles' }, { value: 'RESERVE', label: 'Réservés' }, { value: 'PANNE', label: 'En panne', alerte: true }];

const ratio = (e) => (e.quantite_totale ? (e.quantite_disponible / e.quantite_totale) * 100 : 0);
const classe = (e) => (e.quantite_disponible === 0 ? 'bad' : ratio(e) <= 40 ? 'warn' : '');
const liste = computed(() => {
    const l = [...props.equipements];
    if (tri.value === 'nom-desc') return l.sort((a, b) => b.nom.localeCompare(a.nom, 'fr'));
    if (tri.value === 'dispo') return l.sort((a, b) => b.quantite_disponible - a.quantite_disponible || a.nom.localeCompare(b.nom, 'fr'));
    return l.sort((a, b) => a.nom.localeCompare(b.nom, 'fr'));
});
</script>

<template>
    <Head title="Équipements" />
    <div class="ph">
        <div><h1>{{ gestion ? 'Équipements' : 'Catalogue des équipements' }}</h1><p>{{ equipements.length }} équipement(s) dans le catalogue partagé.</p></div>
        <Link v-if="role === 'gestionnaire'" href="/equipements/creer" class="btn btn-gold"><Icon name="plus" :size="18" /> Nouvel équipement</Link>
    </div>

    <div class="fbar">
        <SearchBox v-model="f.q" placeholder="Rechercher un équipement" label="Rechercher un équipement" />
        <select v-model="f.categorie" class="in" aria-label="Catégorie">
            <option value="">Toutes les catégories</option>
            <option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.nom }}</option>
        </select>
        <select v-model="tri" class="in" aria-label="Trier">
            <option value="nom">Nom (A → Z)</option>
            <option value="nom-desc">Nom (Z → A)</option>
            <option v-if="gestion" value="dispo">Plus disponibles d'abord</option>
        </select>
    </div>
    <FilterChips v-if="gestion" v-model="f.etat" :options="ETATS" label="Filtrer par état" />
    <div v-if="actifs" class="rcount"><span><b>{{ equipements.length }}</b> résultat(s)</span><button type="button" @click="reinitialiser">Réinitialiser les filtres</button></div>

    <div v-if="!equipements.length" class="empty card">
        <Icon name="box" :size="40" /><b>Aucun équipement ne correspond</b>Modifiez votre recherche ou vos filtres.
        <div v-if="actifs" class="mt-s"><button class="btn btn-soft btn-sm" @click="reinitialiser">Réinitialiser les filtres</button></div>
    </div>

    <div class="eq-grid">
        <article v-for="(e, i) in liste" :key="e.id" class="eq rise" :style="{ '--i': i }">
            <Link :href="`/equipements/${e.id}`" class="stretch" :aria-label="`Voir ${e.nom}`" />
            <div class="pic">
                <template v-if="e.image_url"><img :src="e.image_url" alt="" class="pic-bg" aria-hidden="true" loading="lazy" /><img :src="e.image_url" :alt="e.nom" class="pic-main" loading="lazy" /></template>
                <Icon v-else name="box" :size="54" />
                <StatusBadge v-if="gestion" :s="e.etat" />
            </div>
            <div class="body">
                <div>
                    <h3>{{ e.nom }}</h3>
                    <div class="small muted">{{ e.categorie?.nom || 'Sans catégorie' }}</div>
                </div>
                <p v-if="!gestion" class="eq-desc">{{ e.description || 'Aucune description.' }}</p>
                <div v-if="gestion">
                    <div class="meter" :class="classe(e)"><i :style="{ width: ratio(e) + '%' }" /></div>
                    <div class="small muted" style="margin-top: 6px"><b style="color: var(--ink)">{{ e.quantite_disponible }}</b> disponible(s) sur {{ e.quantite_totale }}<span v-if="e.quantite_en_panne"> ({{ e.quantite_en_panne }} en panne)</span></div>
                </div>
                <div class="foot">
                    <Link :href="`/equipements/${e.id}`" class="btn btn-ghost btn-sm" style="flex: 1">Détails</Link>
                    <Link v-if="role === 'demandeur'" :href="`/reservations/nouvelle?equipement=${e.id}`" class="btn btn-sm" style="flex: 1">Réserver</Link>
                </div>
            </div>
        </article>
    </div>
</template>
