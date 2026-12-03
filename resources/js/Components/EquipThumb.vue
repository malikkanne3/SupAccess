<script setup>
import Icon from './Icon.vue';

// Miniature d'un équipement, à placer juste avant son nom pour l'identifier d'un coup d'œil.
defineProps({ photo: { type: String, default: null }, taille: { type: Number, default: 32 } });
</script>

<template>
    <span class="eqt" :style="{ '--t': taille + 'px' }" aria-hidden="true">
        <img v-if="photo" :src="photo" alt="" loading="lazy" />
        <Icon v-else name="box" :size="Math.round(taille * 0.55)" />
    </span>
</template>
