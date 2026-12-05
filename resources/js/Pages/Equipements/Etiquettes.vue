<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import QrCode from '../../Components/QrCode.vue';

defineProps({ etiquettes: Array, solo: Boolean });
const imprimer = () => window.print();
</script>

<template>
    <Head title="Étiquettes QR" />
    <div class="ph no-print">
        <div>
            <h1>{{ solo ? 'Étiquette QR' : 'Étiquettes QR des équipements' }}</h1>
            <p>Imprimez, découpez et collez l'étiquette sur le matériel. En la scannant avec son téléphone, le gestionnaire ouvre la page de <b>remise</b> et de <b>retour</b> de l'équipement ; un demandeur qui la scanne ouvre sa fiche.</p>
        </div>
        <div class="actions">
            <Link href="/equipements" class="btn btn-ghost">Retour aux équipements</Link>
            <button class="btn btn-gold" @click="imprimer"><Icon name="printer" :size="18" /> Imprimer</button>
        </div>
    </div>

    <div v-if="!etiquettes.length" class="empty card no-print"><Icon name="box" :size="40" /><b>Aucun équipement</b>Ajoutez des équipements pour imprimer leurs étiquettes.</div>

    <div class="etiquettes">
        <article v-for="e in etiquettes" :key="e.id" class="etiquette">
            <QrCode :valeur="e.url" :taille="132" />
            <div class="etiquette-txt">
                <div class="etiquette-marque">SupAccess · SUPDECO Dakar</div>
                <b class="etiquette-nom">{{ e.nom }}</b>
                <span v-if="e.categorie" class="etiquette-cat">{{ e.categorie }}</span>
                <span class="etiquette-code">{{ e.code }}</span>
                <span class="etiquette-aide">Scanner pour la remise / le retour</span>
            </div>
        </article>
    </div>
</template>
