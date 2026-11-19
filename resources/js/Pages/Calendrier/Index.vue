<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import Calendar from '../../Components/Calendar.vue';

const props = defineProps({ equipements: Array, global: Boolean });
const choix = ref('');
const courant = computed(() => props.equipements.find((e) => e.id === Number(choix.value)));
</script>

<template>
    <Head title="Calendrier" />
    <div class="ph">
        <div>
            <h1>{{ global ? 'Calendrier global' : 'Mon calendrier' }}</h1>
            <p>{{ global ? "Toutes les réservations, quel que soit leur statut. Cliquez sur une réservation pour voir ses détails." : "Vos réservations acceptées et refusées. Cliquez sur une réservation pour voir ses détails." }}</p>
        </div>
        <select v-if="global" v-model="choix" class="in" style="min-width: 260px; width: auto" aria-label="Équipement">
            <option value="">Tous les équipements</option>
            <option v-for="e in equipements" :key="e.id" :value="e.id">{{ e.nom }}</option>
        </select>
    </div>
    <div class="card"><Calendar :equipement-id="choix || null" :capacite="courant ? courant.capacite : null" :global="global" /></div>
</template>
