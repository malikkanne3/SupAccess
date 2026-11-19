<script setup>
defineProps({
    modelValue: { type: String, default: '' },
    options: { type: Array, required: true }, // [{ value, label, count?, alerte? }]
    label: { type: String, default: 'Filtrer' },
});
defineEmits(['update:modelValue']);
</script>

<template>
    <div class="fchips" role="group" :aria-label="label">
        <button v-for="o in options" :key="o.value" type="button" class="fchip" :class="{ on: modelValue === o.value, alert: o.alerte && modelValue !== o.value }" :aria-pressed="modelValue === o.value" @click="$emit('update:modelValue', o.value)">
            {{ o.label }}<em v-if="o.count !== undefined">{{ o.count }}</em>
        </button>
    </div>
</template>
