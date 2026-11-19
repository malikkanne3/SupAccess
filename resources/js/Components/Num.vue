<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({ v: { type: Number, default: 0 }, duree: { type: Number, default: 900 } });
const affiche = ref(0);
let raf = 0;

function animer(vers) {
    cancelAnimationFrame(raf);
    const cible = Number(vers) || 0;
    const reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduit || cible === 0) {
        affiche.value = cible;
        return;
    }
    const depart = affiche.value;
    const t0 = performance.now();
    const pas = (t) => {
        const p = Math.min(1, (t - t0) / props.duree);
        const eased = 1 - Math.pow(1 - p, 3);
        affiche.value = Math.round(depart + (cible - depart) * eased);
        if (p < 1) raf = requestAnimationFrame(pas);
    };
    raf = requestAnimationFrame(pas);
}

onMounted(() => animer(props.v));
watch(() => props.v, (n) => animer(n));
onBeforeUnmount(() => cancelAnimationFrame(raf));
</script>

<template>
    <span>{{ affiche }}</span>
</template>
