<script setup>
import { computed } from 'vue';

// Courbe simple en SVG (aucune bibliothèque) : points = [{ label, value }], valeur maximale fixe ou calculée.
const props = defineProps({
    points: { type: Array, default: () => [] },
    max: { type: Number, default: 0 },
    unite: { type: String, default: '' },
    couleur: { type: String, default: '#e5283b' },
    titre: { type: String, default: 'Évolution' },
});

const L = 600, H = 190, MG = { g: 38, d: 14, h: 14, b: 30 };
const sommet = computed(() => props.max || Math.max(10, ...props.points.map((p) => p.value)));
const x = (i) => MG.g + (props.points.length < 2 ? (L - MG.g - MG.d) / 2 : (i * (L - MG.g - MG.d)) / (props.points.length - 1));
const y = (v) => H - MG.b - (v / sommet.value) * (H - MG.b - MG.h);
const trace = computed(() => props.points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.value).toFixed(1)}`).join(' '));
const aire = computed(() => (props.points.length ? `${trace.value} L${x(props.points.length - 1).toFixed(1)},${H - MG.b} L${x(0).toFixed(1)},${H - MG.b} Z` : ''));
const graduations = computed(() => [0, 0.5, 1].map((f) => ({ v: Math.round(sommet.value * f), y: y(sommet.value * f) })));
const etiquettes = computed(() => props.points.map((p, i) => ({ ...p, i })).filter((p) => props.points.length <= 7 || p.i % Math.ceil(props.points.length / 7) === 0));
</script>

<template>
    <svg class="linechart" :viewBox="`0 0 ${L} ${H}`" role="img" :aria-label="titre" preserveAspectRatio="xMidYMid meet">
        <g class="grille">
            <template v-for="g in graduations" :key="g.v">
                <line :x1="MG.g" :x2="L - MG.d" :y1="g.y" :y2="g.y" />
                <text :x="MG.g - 8" :y="g.y + 4" text-anchor="end">{{ g.v }}{{ unite }}</text>
            </template>
        </g>
        <path v-if="points.length" :d="aire" :fill="couleur" opacity="0.10" />
        <path v-if="points.length" :d="trace" fill="none" :stroke="couleur" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round" class="trace" pathLength="1" />
        <g v-for="(p, i) in points" :key="i">
            <circle :cx="x(i)" :cy="y(p.value)" r="4" :fill="couleur" stroke="#fff" stroke-width="2"><title>{{ p.label }} : {{ p.value }}{{ unite }}</title></circle>
        </g>
        <text v-for="e in etiquettes" :key="e.i" :x="x(e.i)" :y="H - 8" text-anchor="middle" class="axe">{{ e.label }}</text>
    </svg>
</template>
