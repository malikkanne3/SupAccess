<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    photo: { type: String, default: null },
    nom: { type: String, default: '' },
    initiales: { type: String, default: '' },
    size: { type: Number, default: 40 },
    zoom: { type: Boolean, default: false }, // clic = visionneuse (identification d'un emprunteur)
    ring: { type: Boolean, default: false },
    off: { type: Boolean, default: false },
    sous: { type: String, default: '' }, // ligne sous le nom dans la visionneuse
});

const ouvert = ref(false);
const casse = ref(false);
watch(() => props.photo, () => (casse.value = false));

const lettres = computed(() => {
    if (props.initiales) return props.initiales;
    const m = props.nom.trim().split(/\s+/).filter(Boolean);
    return ((m[0]?.[0] || '') + (m.length > 1 ? m[m.length - 1][0] : '')).toUpperCase() || '?';
});
const image = computed(() => (props.photo && !casse.value ? props.photo : null));

const touche = (e) => e.key === 'Escape' && (ouvert.value = false);
watch(ouvert, (v) => (v ? document.addEventListener('keydown', touche) : document.removeEventListener('keydown', touche)));
onBeforeUnmount(() => document.removeEventListener('keydown', touche));
</script>

<template>
    <component :is="zoom ? 'button' : 'span'" :type="zoom ? 'button' : undefined" class="avatar" :class="{ ring, off }" :style="{ '--s': size + 'px' }"
        :aria-label="zoom ? `Agrandir la photo de ${nom}` : undefined" @click.stop.prevent="zoom && (ouvert = true)">
        <img v-if="image" :src="image" :alt="zoom ? '' : `Photo de ${nom}`" loading="lazy" @error="casse = true" />
        <template v-else>{{ lettres }}</template>
    </component>

    <Teleport to="body">
        <div v-if="ouvert" class="lightbox" role="dialog" aria-modal="true" :aria-label="`Photo de ${nom}`" @click="ouvert = false">
            <button type="button" class="modal-x" aria-label="Fermer" @click.stop="ouvert = false"><Icon name="x" :size="18" /></button>
            <figure @click.stop>
                <img v-if="image" :src="image" :alt="`Photo de ${nom}`" />
                <div v-else class="initiales">{{ lettres }}</div>
                <figcaption>{{ nom }}<small v-if="sous">{{ sous }}</small><small v-if="!image">Aucune photo enregistrée</small></figcaption>
            </figure>
        </div>
    </Teleport>
</template>
