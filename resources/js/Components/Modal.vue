<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Icon from './Icon.vue';

defineProps({ titre: String, sous: String });
const emit = defineEmits(['close']);
const boite = ref(null);
const onKey = (e) => e.key === 'Escape' && emit('close');

onMounted(() => {
    document.addEventListener('keydown', onKey);
    const premier = boite.value && boite.value.querySelector('input:not([disabled]), textarea, select');
    if (boite.value) (premier || boite.value).focus();
});
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div class="veil" @mousedown.self="emit('close')">
            <div ref="boite" class="modal" role="dialog" aria-modal="true" tabindex="-1">
                <button type="button" class="modal-x" aria-label="Fermer" @click="emit('close')"><Icon name="x" :size="18" /></button>
                <h3>{{ titre }}</h3>
                <p v-if="sous" class="sub">{{ sous }}</p>
                <slot />
            </div>
        </div>
    </Teleport>
</template>
