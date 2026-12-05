<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import EquipThumb from '../../Components/EquipThumb.vue';
import Icon from '../../Components/Icon.vue';
import Modal from '../../Components/Modal.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';
import { fmtDT, fmtRange, norm, parse, restant } from '../../utils';

const props = defineProps({ reservations: Array, limite: Number, actives: Number, attentes: { type: Array, default: () => [] }, bloque: Boolean });
const ENCOURS = ['EN_ATTENTE', 'ACCEPTEE', 'TERMINEE', 'ALTERNATIVE'];
const LIBELLES = { EN_ATTENTE: 'En attente', ACCEPTEE: 'Acceptées', TERMINEE: 'À rendre', ALTERNATIVE: 'Alternatives', RENDUE: 'Rendues', REFUSEE: 'Refusées', ANNULEE: 'Annulées' };

// Les liens du tableau de bord arrivent ici avec ?statut=… ou ?onglet=… : on les respecte.
const url = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
const statutInitial = LIBELLES[url.get('statut')] ? url.get('statut') : '';
const onglet = ref(url.get('onglet') === 'historique' || (statutInitial && !ENCOURS.includes(statutInitial)) ? 'historique' : 'cours');
const statut = ref(statutInitial);
const q = ref('');
const tri = ref('proche');
const aAnnuler = ref(null);

const base = computed(() => props.reservations.filter((r) => (onglet.value === 'cours') === ENCOURS.includes(r.statut)));
const nbCours = computed(() => props.reservations.filter((r) => ENCOURS.includes(r.statut)).length);
const nbHisto = computed(() => props.reservations.length - nbCours.value);
const statutsOnglet = computed(() => (onglet.value === 'cours' ? ENCOURS : ['RENDUE', 'REFUSEE', 'ANNULEE']));

const pastilles = computed(() => [
    { value: '', label: 'Toutes', count: base.value.length },
    ...statutsOnglet.value.map((s) => ({ value: s, label: LIBELLES[s], count: base.value.filter((r) => r.statut === s).length, alerte: s === 'TERMINEE' })).filter((p) => p.count > 0 || p.value === statut.value),
]);

const liste = computed(() => {
    const mot = norm(q.value.trim());
    const l = base.value
        .filter((r) => !statut.value || r.statut === statut.value)
        .filter((r) => !mot || norm(`${r.equipement.nom} ${r.motif} ${r.motif_refus || ''}`).includes(mot));
    const sens = (tri.value === 'proche') === (onglet.value === 'cours') ? 1 : -1;
    return [...l].sort((a, b) => sens * (parse(a.date_debut) - parse(b.date_debut)));
});

watch(onglet, () => { if (statut.value && !statutsOnglet.value.includes(statut.value)) statut.value = ''; tri.value = onglet.value === 'cours' ? 'proche' : 'recent'; });
const filtre = computed(() => !!(q.value || statut.value));
const reinitialiser = () => { q.value = ''; statut.value = ''; };

const annuler = () => router.post(`/reservations/${aAnnuler.value.id}/annuler`, {}, { preserveScroll: true, onFinish: () => (aAnnuler.value = null) });
// Prolongation : le demandeur propose une nouvelle date de fin, le gestionnaire valide.
const fcfa = (n) => `${Number(n || 0).toLocaleString('fr-FR')} FCFA`;
const aProlonger = ref(null);
const pf = useForm({ nouvelle_fin: '', motif: '' });
const local = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
const ouvrirProlongation = (r) => {
    pf.reset();
    pf.clearErrors();
    const f = parse(r.date_fin);
    f.setDate(f.getDate() + 1);
    pf.nouvelle_fin = local(f);
    aProlonger.value = r;
};
const envoyerProlongation = () => pf.post(`/reservations/${aProlonger.value.id}/prolongation`, { preserveScroll: true, onSuccess: () => (aProlonger.value = null) });
const annulerProlongation = (r) => router.post(`/prolongations/${r.prolongation.id}/annuler`, {}, { preserveScroll: true });
const supprimerAttente = (a) => router.delete(`/liste-attente/${a.id}`, { preserveScroll: true });
const repondre = (r, accepte) => router.post(`/reservations/${r.id}/alternative`, { accepte }, { preserveScroll: true });
</script>

<template>
    <Head title="Mes réservations" />
    <div class="ph">
        <div><h1>Mes réservations</h1><p>Suivez le statut de vos demandes. {{ actives }} réservation(s) active(s) sur {{ limite }} autorisée(s).</p></div>
        <Link href="/reservations/nouvelle" class="btn btn-gold"><Icon name="plus" :size="18" /> Nouvelle réservation</Link>
    </div>

    <div v-if="bloque" class="banner red">
        <Icon name="alert" :size="20" />
        <div><b>Vos nouvelles réservations sont bloquées.</b> Vous avez cumulé trop de retards récents. Rapportez le matériel en retard et contactez le gestionnaire pour être débloqué.</div>
    </div>

    <div class="tabs">
        <button :class="{ on: onglet === 'cours' }" @click="onglet = 'cours'">En cours <em>{{ nbCours }}</em></button>
        <button :class="{ on: onglet === 'historique' }" @click="onglet = 'historique'">Historique <em v-if="nbHisto">{{ nbHisto }}</em></button>
    </div>

    <template v-if="base.length">
        <div class="fbar">
            <SearchBox v-model="q" placeholder="Rechercher un équipement ou un motif" label="Rechercher dans mes réservations" />
            <select v-model="tri" class="in" aria-label="Trier">
                <option value="proche">{{ onglet === 'cours' ? 'Les plus proches d\'abord' : 'Les plus anciennes d\'abord' }}</option>
                <option value="recent">{{ onglet === 'cours' ? 'Les plus lointaines d\'abord' : 'Les plus récentes d\'abord' }}</option>
            </select>
        </div>
        <FilterChips v-if="pastilles.length > 2" v-model="statut" :options="pastilles" label="Filtrer par statut" />
        <div v-if="filtre" class="rcount"><span><b>{{ liste.length }}</b> résultat(s)</span><button type="button" @click="reinitialiser">Réinitialiser les filtres</button></div>
    </template>

    <div v-if="!base.length" class="empty card">
        <Icon name="clipboard" :size="40" /><b>{{ onglet === 'cours' ? 'Aucune réservation en cours' : "Pas encore d'historique" }}</b>
        {{ onglet === 'cours' ? 'Réservez un équipement pour le retrouver ici.' : 'Les réservations terminées, refusées ou annulées apparaîtront ici.' }}
        <div v-if="onglet === 'cours'" class="mt-s"><Link href="/equipements" class="btn btn-sm">Parcourir les équipements</Link></div>
    </div>
    <div v-else-if="!liste.length" class="empty card"><Icon name="search" :size="38" /><b>Aucun résultat</b>Aucune réservation ne correspond à votre recherche.<div class="mt-s"><button class="btn btn-soft btn-sm" @click="reinitialiser">Réinitialiser les filtres</button></div></div>

    <div v-for="(r, i) in liste" :key="r.id" class="req rise" :class="{ warn: r.statut === 'ALTERNATIVE' || r.statut === 'TERMINEE', bad: r.statut === 'REFUSEE' }" :style="{ '--i': i }">
        <div class="req-h">
            <div>
                <Link :href="`/equipements/${r.equipement.id}`" class="b nm" style="font-size: 17px; display: inline-block"><EquipThumb :photo="r.equipement.vignette" :taille="40" />{{ r.equipement.nom }} <span class="muted">×{{ r.quantite }}</span></Link>
                <div class="small muted">{{ fmtRange(r.date_debut, r.date_fin) }}<span v-if="r.statut === 'ACCEPTEE'"> · il reste {{ restant(r.date_fin) }}</span></div>
            </div>
            <StatusBadge :s="r.statut" />
        </div>
        <div class="small"><span class="muted">Motif :</span> {{ r.motif }}</div>
        <div v-if="r.motif_refus" class="small" style="color: var(--red); margin-top: 4px"><b>Motif communiqué :</b> {{ r.motif_refus }}</div>
        <div v-if="r.statut === 'TERMINEE'" class="small mt-s"><Icon name="return" :size="15" /> Merci de rapporter l'équipement au gestionnaire (fin prévue le {{ fmtDT(r.date_fin) }}).</div>
        <div v-if="r.remis_at && r.statut !== 'RENDUE'" class="small mt-s" style="color: var(--green)"><b>Matériel remis le {{ fmtDT(r.remis_at) }}.</b> À rapporter avant le {{ fmtDT(r.date_fin) }}.</div>
        <div v-if="r.statut === 'RENDUE'" class="small muted mt-s">Rendu le {{ fmtDT(r.rendu_at) }}.</div>
        <div v-if="r.statut === 'RENDUE' && r.amende > 0" class="ia" :class="r.amende_payee ? 'ACCEPTER' : 'REFUSER'">
            <div class="tag"><Icon :name="r.amende_payee ? 'check-circle' : 'alert'" :size="18" /></div>
            <div><b>Amende {{ r.amende_payee ? 'payée' : 'impayée' }} : {{ fcfa(r.amende) }}</b><div class="small">{{ r.jours_retard > 0 ? `${r.jours_retard} jour(s) de retard` : '' }}{{ r.jours_retard > 0 && r.etat_retour === 'ABIME' ? ' + ' : '' }}{{ r.etat_retour === 'ABIME' ? 'matériel endommagé' : '' }}{{ r.amende_payee ? '.' : '. Rapprochez-vous du gestionnaire pour la régler : tant qu\'elle est impayée, vous ne pouvez pas réserver.' }}</div></div>
        </div>
        <div v-if="r.statut === 'TERMINEE' && r.amende_en_cours > 0" class="ia ATTENTION">
            <div class="tag"><Icon name="clock" :size="18" /></div>
            <div><b>Retard en cours : {{ fcfa(r.amende_en_cours) }} d'amende à ce jour</b><div class="small">Le montant augmente à chaque jour de retard. Rapportez le matériel au plus vite.</div></div>
        </div>
        <div v-if="r.prolongation" class="ia ATTENTION ia-act">
            <div class="tag"><Icon name="clock" :size="18" /></div>
            <div style="flex: 1">
                <b>Prolongation demandée jusqu'au {{ fmtDT(r.prolongation.nouvelle_fin) }}</b>
                <div class="small">En attente de la décision du gestionnaire.</div>
            </div>
            <button class="btn btn-ghost btn-sm ia-btn" @click="annulerProlongation(r)">Annuler la demande</button>
        </div>

        <div v-if="r.statut === 'ALTERNATIVE' && r.propose" class="ia ALTERNATIVE">
            <div class="tag"><Icon name="swap" :size="18" /></div>
            <div><b>Le gestionnaire vous propose <EquipThumb :photo="r.propose.vignette" :taille="28" />« {{ r.propose.nom }} »</b><div class="small">à la place de {{ r.equipement.nom }}, sur la même période. Si vous refusez, la réservation est annulée.</div></div>
        </div>

        <div class="btns">
            <template v-if="r.statut === 'ALTERNATIVE'">
                <button class="btn btn-green btn-sm" @click="repondre(r, true)"><Icon name="check" :size="15" /> Accepter l'alternative</button>
                <button class="btn btn-ghost btn-sm" @click="repondre(r, false)">Refuser</button>
            </template>
            <Link v-if="r.peut_modifier" :href="`/reservations/${r.id}/modifier`" class="btn btn-ghost btn-sm"><Icon name="edit" :size="15" /> Modifier</Link>
            <button v-if="r.peut_prolonger" class="btn btn-soft btn-sm" @click="ouvrirProlongation(r)"><Icon name="clock" :size="15" /> Demander une prolongation</button>
            <button v-if="r.peut_annuler" class="btn btn-ghost btn-sm" style="color: var(--red)" @click="aAnnuler = r"><Icon name="x" :size="15" /> Annuler la réservation</button>
            <Link v-if="['RENDUE', 'REFUSEE', 'ANNULEE'].includes(r.statut)" :href="`/reservations/nouvelle?equipement=${r.equipement.id}`" class="btn btn-soft btn-sm"><Icon name="plus" :size="15" /> Réserver à nouveau</Link>
        </div>
    </div>

    <div v-if="attentes.length && onglet === 'cours'" class="card mt">
        <h3>Mes alertes de disponibilité</h3>
        <p class="small muted" style="margin-bottom: 8px">Vous serez prévenu(e) (notification et e-mail) dès que l'équipement se libère sur la période.</p>
        <div class="list">
            <div v-for="a in attentes" :key="a.id" class="row between wrap">
                <div><div class="b"><EquipThumb :photo="a.vignette" :taille="32" />{{ a.equipement }} <span class="muted">×{{ a.quantite }}</span></div><div class="small muted">{{ fmtRange(a.date_debut, a.date_fin) }}</div></div>
                <button class="btn btn-ghost btn-sm" @click="supprimerAttente(a)"><Icon name="x" :size="15" /> Retirer</button>
            </div>
        </div>
    </div>

    <Modal v-if="aProlonger" titre="Demander une prolongation" :sous="`${aProlonger.equipement.nom} — fin actuelle : ${fmtDT(aProlonger.date_fin)}`" @close="aProlonger = null">
        <form @submit.prevent="envoyerProlongation" novalidate>
            <div class="fld">
                <label class="f" for="nf">Nouvelle date et heure de fin</label>
                <input id="nf" v-model="pf.nouvelle_fin" type="datetime-local" class="in" :class="{ bad: pf.errors.nouvelle_fin }" />
                <div v-if="pf.errors.nouvelle_fin" class="err">{{ pf.errors.nouvelle_fin }}</div>
            </div>
            <div class="fld">
                <label class="f" for="mp">Motif (facultatif)</label>
                <textarea id="mp" v-model="pf.motif" class="in" rows="3" placeholder="Pourquoi avez-vous besoin de plus de temps ?" />
            </div>
            <p class="hint">Le gestionnaire valide ou refuse. La réservation reste inchangée tant qu'il n'a pas répondu.</p>
            <div class="foot"><button type="button" class="btn btn-ghost" @click="aProlonger = null">Annuler</button><button class="btn" :disabled="pf.processing">Envoyer la demande</button></div>
        </form>
    </Modal>

    <Modal v-if="aAnnuler" titre="Annuler cette réservation ?" :sous="`${aAnnuler.equipement.nom} — ${fmtRange(aAnnuler.date_debut, aAnnuler.date_fin)}`" @close="aAnnuler = null">
        <div class="foot"><button class="btn btn-ghost" @click="aAnnuler = null">Conserver</button><button class="btn btn-red" @click="annuler">Annuler la réservation</button></div>
    </Modal>
</template>
