<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Avatar from '../../Components/Avatar.vue';
import EquipThumb from '../../Components/EquipThumb.vue';
import Icon from '../../Components/Icon.vue';
import Modal from '../../Components/Modal.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import { fmtDT, fmtRange } from '../../utils';

const props = defineProps({ equipement: Object, reservations: Array, amendes: Object });
const e = computed(() => props.equipement);
const fcfa = (n) => `${Number(n || 0).toLocaleString('fr-FR')} FCFA`;

// Remise : un clic (le demandeur est prévenu par e-mail).
const remettre = (r) => router.post(`/demandes/${r.id}/remise`, {}, { preserveScroll: true });

// Retour : état constaté (bon, abîmé, en panne) et amende éventuelle.
const cible = ref(null);
const rendu = useForm({ etat: 'BON', note: '', quantite_panne: 1 });
const ETATS = [['BON', 'Bon état', 'check-circle'], ['ABIME', 'Abîmé', 'alert'], ['EN_PANNE', 'En panne', 'x']];
const ouvrirRetour = (r) => { rendu.reset(); rendu.clearErrors(); rendu.quantite_panne = r.quantite; cible.value = r; };
const envoyerRetour = () => rendu.post(`/demandes/${cible.value.id}/rendu`, { preserveScroll: true, onSuccess: () => (cible.value = null) });
const apercu = computed(() => {
    const retard = cible.value ? cible.value.amende_en_cours || 0 : 0;
    const dommage = rendu.etat === 'ABIME' ? props.amendes.dommage : 0;
    return { retard, dommage, total: retard + dommage };
});
</script>

<template>
    <Head :title="`Scan : ${e.nom}`" />

    <div class="scan-tete card">
        <div class="scan-photo"><EquipThumb :photo="e.vignette" :taille="84" /></div>
        <div class="grow">
            <div class="chip gold" style="margin-bottom: 6px"><Icon name="qr" :size="14" /> Étiquette scannée · {{ e.code }}</div>
            <h1 style="font-size: 24px">{{ e.nom }}</h1>
            <div class="small muted">{{ e.categorie?.nom || 'Sans catégorie' }}</div>
        </div>
        <Link :href="`/equipements/${e.id}`" class="btn btn-ghost btn-sm">Voir la fiche</Link>
    </div>

    <h2 class="scan-titre">Remise et retour</h2>
    <div v-if="!reservations.length" class="empty card"><Icon name="check-circle" :size="40" /><b>Rien à enregistrer pour cet équipement</b>Aucune réservation acceptée ni matériel en cours d'emprunt.</div>

    <div v-for="r in reservations" :key="r.id" class="req" :class="{ bad: r.statut === 'TERMINEE' }">
        <div class="req-h">
            <div class="person"><Avatar :photo="r.photo_url" :nom="r.demandeur" :size="48" zoom ring :sous="r.service || r.email" />
                <div><div class="b">{{ r.demandeur }}<span v-if="r.service" class="muted" style="font-weight: 500"> ({{ r.service }})</span></div><div class="small muted">{{ r.email }}</div></div>
            </div>
            <StatusBadge :s="r.statut" />
        </div>
        <div class="small"><b>×{{ r.quantite }}</b> · {{ fmtRange(r.date_debut, r.date_fin) }}</div>
        <div v-if="r.remis_at" class="small" style="color: var(--green)"><b>Remis le {{ fmtDT(r.remis_at) }}</b></div>
        <div v-if="r.statut === 'TERMINEE' && r.amende_en_cours > 0" class="small" style="color: var(--red)"><b>Retard en cours : {{ fcfa(r.amende_en_cours) }} d'amende à ce jour</b></div>

        <div class="btns">
            <button v-if="r.peut_remise" class="btn btn-gold" @click="remettre(r)"><Icon name="check" :size="16" /> Enregistrer la remise</button>
            <button v-if="r.peut_retour" class="btn btn-green" @click="ouvrirRetour(r)"><Icon name="return" :size="16" /> Enregistrer le retour</button>
            <span v-if="!r.peut_remise && !r.peut_retour" class="small muted">La remise sera possible 12 h avant le début de la réservation.</span>
        </div>
    </div>

    <Modal v-if="cible" titre="Enregistrer le retour" :sous="`${e.nom} ×${cible.quantite} — ${cible.demandeur}`" @close="cible = null">
        <form novalidate @submit.prevent="envoyerRetour">
            <label class="f">État du matériel au retour</label>
            <div class="etats" role="radiogroup" aria-label="État du matériel">
                <button v-for="s in ETATS" :key="s[0]" type="button" role="radio" :aria-checked="rendu.etat === s[0]" class="etat" :class="[s[0], { on: rendu.etat === s[0] }]" @click="rendu.etat = s[0]"><Icon :name="s[2]" :size="18" /> {{ s[1] }}</button>
            </div>
            <div v-if="rendu.etat !== 'BON'" class="fld mt-s">
                <label class="f" for="note">Décrivez l'état constaté</label>
                <textarea id="note" v-model="rendu.note" class="in" rows="3" :class="{ bad: rendu.errors.note }" placeholder="Ex. écran rayé, câble manquant, ne s'allume plus…" />
                <div v-if="rendu.errors.note" class="err">{{ rendu.errors.note }}</div>
            </div>
            <div v-if="rendu.etat === 'EN_PANNE' && cible.quantite > 1" class="fld">
                <label class="f" for="qp">Exemplaires en panne (sur {{ cible.quantite }} rendus)</label>
                <input id="qp" v-model="rendu.quantite_panne" type="number" min="1" :max="cible.quantite" class="in" style="max-width: 140px" />
            </div>
            <div v-if="apercu.total > 0" class="banner red" role="status">
                <Icon name="alert" :size="20" />
                <div><b>Amende prévue : {{ fcfa(apercu.total) }}</b><div class="small"><span v-if="apercu.retard">Retard : {{ fcfa(apercu.retard) }}. </span><span v-if="apercu.dommage">Matériel endommagé : {{ fcfa(apercu.dommage) }}.</span> Le demandeur en est informé par e-mail.</div></div>
            </div>
            <div class="foot"><button type="button" class="btn btn-ghost" @click="cible = null">Annuler</button><button class="btn btn-green" :disabled="rendu.processing">Enregistrer le retour</button></div>
        </form>
    </Modal>
</template>
