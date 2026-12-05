<script setup>
import { computed } from 'vue';
import { qrMatrix } from '../qr';

// QR code dessiné en SVG (net à toutes les tailles, imprimable), sans bibliothèque externe.
const props = defineProps({ valeur: { type: String, required: true }, taille: { type: Number, default: 180 }, marge: { type: Number, default: 4 } });
const matrice = computed(() => qrMatrix(props.valeur));
const cote = computed(() => matrice.value.length + props.marge * 2);
const chemin = computed(() => {
    let d = '';
    matrice.value.forEach((ligne, y) => ligne.forEach((sombre, x) => { if (sombre) d += `M${x + props.marge},${y + props.marge}h1v1h-1z`; }));
    return d;
});
</script>

<template>
    <svg :width="taille" :height="taille" :viewBox="`0 0 ${cote} ${cote}`" shape-rendering="crispEdges" role="img" :aria-label="`QR code : ${valeur}`" class="qr">
        <rect width="100%" height="100%" fill="#fff" />
        <path :d="chemin" fill="#000" />
    </svg>
</template>
