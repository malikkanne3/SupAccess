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
const f = reactive({ q: props.filtres.q || '', categorie: props.filtres.categorie || '', etat: props.filtres.etat || '', favoris: props.filtres.favoris || '' });
const tri = ref('nom');

let t;
watch(f, () => {
    clearTimeout(t);
    t = setTimeout(() => {
        const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
        router.get('/equipements', params, { preserveState: true, preserveScroll: true, replace: true });
    }, 250);
});

const actifs = computed(() => !!(f.q || f.categorie || f.etat || f.favoris));
const actifsHorsFavoris = computed(() => !!(f.q || f.categorie));
const reinitialiser = () => { f.q = ''; f.categorie = ''; f.etat = ''; f.favoris = ''; };
// Favoris : un clic sur le cœur ajoute ou retire l'équipement (la page n'est pas rechargée).
const basculer = (e) => router.post(`/favoris/${e.id}`, {}, { preserveScroll: true, preserveState: true });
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
        <div v-if="role === 'gestionnaire'" class="actions">
            <Link href="/etiquettes" class="btn btn-ghost"><Icon name="qr" :size="18" /> Étiquettes QR</Link>
            <Link href="/equipements/creer" class="btn btn-gold"><Icon name="plus" :size="18" /> Nouvel équipement</Link>
        </div>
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
    <div v-else class="favfilt" role="group" aria-label="Favoris">
        <button type="button" class="favfilt-btn" :class="{ on: !f.favoris }" @click="f.favoris = ''">Tous les équipements</button>
        <button type="button" class="favfilt-btn" :class="{ on: f.favoris }" @click="f.favoris = '1'"><Icon name="heart" :size="15" class="coeur-mini" /> Mes favoris</button>
    </div>
    <div v-if="actifs" class="rcount"><span><b>{{ equipements.length }}</b> résultat(s)</span><button type="button" @click="reinitialiser">Réinitialiser les filtres</button></div>

    <div v-if="!equipements.length" class="empty card">
        <Icon :name="f.favoris ? 'heart' : 'box'" :size="40" /><b>{{ f.favoris && !actifsHorsFavoris ? 'Aucun favori pour le moment' : 'Aucun équipement ne correspond' }}</b>{{ f.favoris && !actifsHorsFavoris ? 'Touchez le cœur d\'un équipement pour le retrouver ici.' : 'Modifiez votre recherche ou vos filtres.' }}
        <div v-if="actifs" class="mt-s"><button class="btn btn-soft btn-sm" @click="reinitialiser">Réinitialiser les filtres</button></div>
    </div>

    <div class="eq-grid">
        <article v-for="(e, i) in liste" :key="e.id" class="eq rise" :style="{ '--i': i }">
            <Link :href="`/equipements/${e.id}`" class="stretch" :aria-label="`Voir ${e.nom}`" />
            <div class="pic">
                <template v-if="e.image_url"><img :src="e.image_url" alt="" class="pic-bg" aria-hidden="true" loading="lazy" /><img :src="e.image_url" :alt="e.nom" class="pic-main" loading="lazy" /></template>
                <Icon v-else name="box" :size="54" />
                <StatusBadge v-if="gestion" :s="e.etat" />
                <button v-if="!gestion" type="button" class="fav-btn" :class="{ on: e.favori }" :aria-pressed="!!e.favori" :aria-label="e.favori ? `Retirer ${e.nom} des favoris` : `Ajouter ${e.nom} aux favoris`" @click.stop.prevent="basculer(e)"><Icon name="heart" :size="20" /></button>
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
