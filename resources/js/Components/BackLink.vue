<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import { libelleDe, precedent } from '../nav';

const props = defineProps({ href: { type: String, required: true } });

// Page réellement précédente (filtres et recherche conservés) ou, à défaut, la page par défaut.
const cible = computed(() => precedent() || props.href);
const libelle = computed(() => {
    const l = libelleDe(cible.value);
    return l ? `Retour ${l}` : 'Retour';
});
const aller = () => router.visit(cible.value);
</script>

<template>
    <a :href="cible" class="back" :title="libelle" @click.prevent="aller">
        <Icon name="left" :size="18" /><span>{{ libelle }}</span>
    </a>
</template>
