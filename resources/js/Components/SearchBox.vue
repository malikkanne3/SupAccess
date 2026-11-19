<script setup>
import Icon from './Icon.vue';

defineProps({ modelValue: { type: String, default: '' }, placeholder: { type: String, default: 'Rechercher…' }, label: { type: String, default: 'Rechercher' } });
defineEmits(['update:modelValue']);
</script>

<template>
    <div class="search">
        <Icon name="search" :size="18" />
        <input :value="modelValue" type="text" class="in" :placeholder="placeholder" :aria-label="label" autocomplete="off" enterkeyhint="search" @input="$emit('update:modelValue', $event.target.value)" />
        <button v-if="modelValue" type="button" class="clear" aria-label="Effacer la recherche" @click="$emit('update:modelValue', '')"><Icon name="x" :size="16" /></button>
    </div>
</template>
