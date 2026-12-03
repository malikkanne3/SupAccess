<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import EquipThumb from '../../Components/EquipThumb.vue';
import Icon from '../../Components/Icon.vue';
import LineChart from '../../Components/LineChart.vue';
import SearchBox from '../../Components/SearchBox.vue';
import { norm } from '../../utils';

const props = defineProps({ rapport: Object });
const r = computed(() => props.rapport);
const p = reactive({ du: props.rapport.du, au: props.rapport.au });
const recherche = ref('');
const classement = computed(() => { const mot = norm(recherche.value.trim()); return r.value.equipements.filter((e) => !mot || norm(`${e.nom} ${e.categorie}`).includes(mot)); });

const appliquer = () => router.get('/admin/rapports', { du: p.du, au: p.au }, { preserveState: true });
const exporter = () => { window.location.href = `/admin/rapports/export?du=${p.du}&au=${p.au}`; };
const exporterPdf = () => { window.open(`/admin/rapports/pdf?du=${p.du}&au=${p.au}`, '_blank'); };

const couleur = (t) => (t >= 70 ? 'var(--red)' : t >= 40 ? 'var(--gold)' : 'var(--blue)');
const topUtilisation = computed(() => r.value.equipements.slice(0, 8));
const retards = computed(() => r.value.retards);
const tendance = computed(() => retards.value.tendance.map((t) => ({ label: t.label, value: t.taux_retard })));
const donut = computed(() => ({ '--a': `${100 - retards.value.taux_retard}%`, '--b': `${100 - retards.value.taux_retard}%` }));
const retoursAnormaux = computed(() => r.value.etats_retour.ABIME + r.value.etats_retour.EN_PANNE);
const etats = computed(() => {
    const e = r.value.etats_retour;
    const total = Math.max(1, e.BON + e.ABIME + e.EN_PANNE);
    return [
        { nom: 'Bon état', n: e.BON, pct: (e.BON / total) * 100, c: 'var(--green)' },
        { nom: 'Abîmé', n: e.ABIME, pct: (e.ABIME / total) * 100, c: 'var(--gold)' },
        { nom: 'En panne', n: e.EN_PANNE, pct: (e.EN_PANNE / total) * 100, c: 'var(--red)' },
    ];
});
</script>

<template>
    <Head title="Rapports" />
    <div class="ph">
        <div><h1>Rapports d'utilisation</h1><p>{{ rapport.jours }} jour(s) analysés. Taux d'utilisation = jours réservés ÷ jours de la période (par exemplaire en stock). Un retard = retour plus d'une heure après la date de fin.</p></div>
    </div>

    <div class="card rep-bar">
        <div class="row wrap" style="gap: 10px">
            <label class="small muted row" style="gap: 8px">Du <input v-model="p.du" type="date" class="in" style="width: auto" aria-label="Du" /></label>
            <label class="small muted row" style="gap: 8px">Au <input v-model="p.au" type="date" class="in" style="width: auto" aria-label="Au" /></label>
            <button class="btn btn-sm" @click="appliquer">Appliquer</button>
        </div>
        <div class="row wrap" style="gap: 10px">
            <button class="btn btn-ghost btn-sm" @click="exporter"><Icon name="download" :size="16" /> Exporter en CSV</button>
            <button class="btn btn-gold btn-sm" @click="exporterPdf"><Icon name="download" :size="16" /> Exporter en PDF</button>
        </div>
    </div>

    <div class="grid g4 stagger mt">
        <div class="tile hero"><div class="ic"><Icon name="clipboard" :size="22" /></div><div><strong>{{ rapport.resume.demandes }}</strong><span>Demandes</span></div></div>
        <div class="tile green"><div class="ic"><Icon name="check-circle" :size="22" /></div><div><strong>{{ rapport.resume.acceptees }}</strong><span>Acceptées ({{ rapport.resume.taux_acceptation }} %)</span></div></div>
        <div class="tile red"><div class="ic"><Icon name="alert" :size="22" /></div><div><strong>{{ retards.taux_retard }} %</strong><span>Retours en retard ({{ retards.retards }}/{{ retards.retours }})</span></div></div>
        <div class="tile gold"><div class="ic"><Icon name="clock" :size="22" /></div><div><strong>{{ rapport.prolongations.acceptees }}/{{ rapport.prolongations.demandees }}</strong><span>Prolongations acceptées</span></div></div>
    </div>

    <div class="rep-grid mt">
        <div class="card">
            <div class="card-h"><h3>Utilisation par équipement</h3></div>
            <div v-if="!topUtilisation.length" class="empty">Pas de données sur la période.</div>
            <div v-for="e in topUtilisation" :key="e.id" class="bar-row">
                <span :title="e.nom"><EquipThumb :photo="e.vignette" :taille="24" />{{ e.nom }}</span>
                <div class="meter"><i :style="{ width: Math.max(2, e.taux_utilisation) + '%', background: couleur(e.taux_utilisation) }" /></div>
                <span class="v">{{ e.taux_utilisation }} %</span>
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h3>Taux de retard</h3></div>
            <div v-if="!retards.retours" class="empty">Aucun retour sur la période.</div>
            <div v-else class="row wrap" style="gap: 22px; align-items: center">
                <div class="donut" :style="donut"><span><div><b>{{ retards.taux_retard }} %</b>en retard</div></span></div>
                <div class="small" style="display: grid; gap: 10px">
                    <div><i class="dot" style="background: var(--green)" /><b>{{ retards.retours - retards.retards }}</b> retour(s) à l'heure</div>
                    <div><i class="dot" style="background: var(--red)" /><b>{{ retards.retards }}</b> retour(s) en retard</div>
                    <div class="muted">sur {{ retards.retours }} retour(s) attendus</div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h3>Retards par équipement</h3></div>
            <div v-if="!retards.equipements.length" class="empty">Aucun retour sur la période.</div>
            <div v-for="e in retards.equipements" :key="e.id" class="bar-row">
                <span :title="e.nom"><EquipThumb :photo="e.vignette" :taille="24" />{{ e.nom }}</span>
                <div class="meter"><i :style="{ width: Math.max(2, e.taux_retard) + '%', background: 'var(--red)' }" /></div>
                <span class="v">{{ e.taux_retard }} %</span>
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h3>Évolution du taux de retard</h3></div>
            <div v-if="!retards.retours" class="empty">Aucun retour sur la période.</div>
            <template v-else>
                <LineChart :points="tendance" :max="100" unite=" %" titre="Taux de retard au fil de la période" />
                <div class="leg"><span>Chaque point = une tranche de {{ Math.max(1, Math.ceil(rapport.jours / 12)) }} jour(s) de retours.</span></div>
            </template>
        </div>

        <div class="card">
            <div class="card-h"><h3>Utilisation par catégorie</h3></div>
            <div v-if="!rapport.categories.length" class="empty">Pas de données.</div>
            <div v-for="c in rapport.categories" :key="c.nom" class="bar-row">
                <span>{{ c.nom }}</span>
                <div class="meter"><i :style="{ width: Math.max(2, c.taux_utilisation) + '%', background: couleur(c.taux_utilisation) }" /></div>
                <span class="v">{{ c.taux_utilisation }} %</span>
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h3>État du matériel au retour</h3></div>
            <div v-for="e in etats" :key="e.nom" class="bar-row">
                <span>{{ e.nom }}</span>
                <div class="meter"><i :style="{ width: Math.max(e.n ? 3 : 0, e.pct) + '%', background: e.c }" /></div>
                <span class="v">{{ e.n }}</span>
            </div>
            <p class="small muted" style="margin-top: 10px">{{ retoursAnormaux }} retour(s) signalé(s) abîmé(s) ou en panne sur la période.</p>
            <p class="small" style="margin-top: 6px"><b>Amendes émises :</b> {{ Number(rapport.amendes.total).toLocaleString('fr-FR') }} FCFA ({{ rapport.amendes.nb }} retour(s) concerné(s)).</p>
        </div>
    </div>

    <div class="card mt">
        <div class="card-h"><h3>Historique par service</h3></div>
        <div v-if="!rapport.services.length" class="empty">Aucune réservation sur la période.</div>
        <div v-else class="tbl-wrap">
            <table class="tbl stack"><thead><tr><th>Service</th><th>Réservations</th><th>Jours réservés</th></tr></thead>
                <tbody><tr v-for="s in rapport.services" :key="s.nom"><td class="b main">{{ s.nom }}</td><td data-label="Réservations">{{ s.reservations }}</td><td data-label="Jours réservés">{{ s.jours_reserves }}</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="card mt">
        <div class="card-h"><h3>Classement des équipements</h3></div>
        <div class="fbar"><SearchBox v-model="recherche" placeholder="Rechercher un équipement ou une catégorie" label="Rechercher dans le classement" /></div>
        <div class="tbl-wrap">
            <table class="tbl stack">
                <thead><tr><th>Équipement</th><th>Catégorie</th><th>Réservations</th><th>Jours réservés</th><th>Utilisation</th><th>Disponibilité</th></tr></thead>
                <tbody>
                    <tr v-if="!classement.length"><td colspan="6" class="empty">Aucun équipement ne correspond.</td></tr>
                    <tr v-for="e in classement" :key="e.id">
                        <td class="b main"><EquipThumb :photo="e.vignette" :taille="34" />{{ e.nom }}</td><td data-label="Catégorie">{{ e.categorie }}</td><td data-label="Réservations">{{ e.reservations }}</td><td data-label="Jours réservés">{{ e.jours_reserves }}</td>
                        <td data-label="Utilisation"><span :class="e.taux_utilisation >= 70 ? 'num-bad' : ''">{{ e.taux_utilisation }} %</span></td>
                        <td data-label="Disponibilité"><span class="num-good">{{ e.disponibilite }} %</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
