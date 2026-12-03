<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';

const props = defineProps({ parametres: Object });
const form = useForm({
    limite: props.parametres.limite,
    duree_max: props.parametres.duree_max,
    seuil_retards: props.parametres.seuil_retards,
    fenetre_retards: props.parametres.fenetre_retards,
    amende_retard: props.parametres.amende_retard,
    amende_dommage: props.parametres.amende_dommage,
});
const enregistrer = () => form.put('/admin/parametres', { preserveScroll: true });
</script>

<template>
    <Head title="Paramètres" />
    <div class="ph"><div><h1>Paramètres</h1><p>Règles métier appliquées à toutes les nouvelles demandes.</p></div></div>

    <div class="grid g-main">
        <form class="card" @submit.prevent="enregistrer" novalidate>
            <div class="fld">
                <label class="f" for="l">Réservations actives par utilisateur</label>
                <input id="l" v-model="form.limite" type="number" min="1" max="20" class="in" :class="{ bad: form.errors.limite }" style="max-width: 200px" />
                <div class="hint">Comptent : demandes en attente, réservations acceptées et équipements non encore rendus.</div>
                <div v-if="form.errors.limite" class="err">{{ form.errors.limite }}</div>
            </div>
            <div class="fld">
                <label class="f" for="d">Durée maximale d'un emprunt (jours)</label>
                <input id="d" v-model="form.duree_max" type="number" min="1" max="30" class="in" :class="{ bad: form.errors.duree_max }" style="max-width: 200px" />
                <div v-if="form.errors.duree_max" class="err">{{ form.errors.duree_max }}</div>
            </div>
            <div class="fld">
                <label class="f" for="s">Blocage après plusieurs retards (nombre de retards)</label>
                <input id="s" v-model="form.seuil_retards" type="number" min="0" max="20" class="in" :class="{ bad: form.errors.seuil_retards }" style="max-width: 200px" />
                <div class="hint">Un demandeur qui atteint ce nombre de retards ne peut plus réserver, et la recommandation conseille de refuser ses demandes. 0 désactive le blocage.</div>
                <div v-if="form.errors.seuil_retards" class="err">{{ form.errors.seuil_retards }}</div>
            </div>
            <div class="fld">
                <label class="f" for="w">Période prise en compte pour les retards (jours)</label>
                <input id="w" v-model="form.fenetre_retards" type="number" min="7" max="365" class="in" :class="{ bad: form.errors.fenetre_retards }" style="max-width: 200px" />
                <div class="hint">Seuls les retards de cette période comptent : le blocage est donc levé automatiquement avec le temps.</div>
                <div v-if="form.errors.fenetre_retards" class="err">{{ form.errors.fenetre_retards }}</div>
            </div>
            <div class="cols2">
                <div class="fld">
                    <label class="f" for="ar">Amende par jour de retard (FCFA)</label>
                    <input id="ar" v-model="form.amende_retard" type="number" min="0" step="50" class="in" :class="{ bad: form.errors.amende_retard }" />
                    <div class="hint">Chaque jour de retard commencé (après 1 h de tolérance) est facturé à ce tarif. 0 = aucune amende.</div>
                    <div v-if="form.errors.amende_retard" class="err">{{ form.errors.amende_retard }}</div>
                </div>
                <div class="fld">
                    <label class="f" for="ad">Amende matériel endommagé (FCFA)</label>
                    <input id="ad" v-model="form.amende_dommage" type="number" min="0" step="500" class="in" :class="{ bad: form.errors.amende_dommage }" />
                    <div class="hint">Montant unique appliqué quand le gestionnaire constate un matériel « abîmé » au retour.</div>
                    <div v-if="form.errors.amende_dommage" class="err">{{ form.errors.amende_dommage }}</div>
                </div>
            </div>
            <button class="btn" :disabled="form.processing">Enregistrer les paramètres</button>
        </form>

        <div class="banner blue" style="align-self: start"><Icon name="shield" /><div><b>Effet immédiat, sans rétroactivité</b><div class="small">Les réservations déjà acceptées ne sont pas modifiées. Les nouvelles règles s'appliquent aux prochaines demandes et modifications.</div></div></div>
    </div>
</template>
