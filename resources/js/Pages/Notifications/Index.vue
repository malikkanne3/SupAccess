<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import SearchBox from '../../Components/SearchBox.vue';
import FilterChips from '../../Components/FilterChips.vue';
import { depuis, norm } from '../../utils';

const props = defineProps({ notifications: Array });
const ICONES = { info: 'bell', success: 'check-circle', warning: 'alert', danger: 'alert' };
const vue = ref('');
const q = ref('');
const nonLues = computed(() => props.notifications.filter((n) => !n.lu).length);
const options = computed(() => [
    { value: '', label: 'Toutes', count: props.notifications.length },
    { value: 'nonlues', label: 'Non lues', count: nonLues.value, alerte: nonLues.value > 0 },
    { value: 'important', label: 'Importantes', count: props.notifications.filter((n) => ['warning', 'danger'].includes(n.type)).length },
]);
const liste = computed(() => {
    const mot = norm(q.value.trim());
    return props.notifications
        .filter((n) => (vue.value === 'nonlues' ? !n.lu : vue.value === 'important' ? ['warning', 'danger'].includes(n.type) : true))
        .filter((n) => !mot || norm(n.message).includes(mot));
});
const ouvrir = (n) => router.post(`/notifications/${n.id}/lire`, {}, { preserveScroll: true });
const toutLire = () => router.post('/notifications/tout-lire', {}, { preserveScroll: true });
</script>

<template>
    <Head title="Notifications" />
    <div class="ph">
        <div><h1>Notifications</h1><p>Décisions, rappels et alertes. Cliquez sur une notification pour ouvrir la page concernée.</p></div>
        <button v-if="nonLues" class="btn btn-ghost" @click="toutLire"><Icon name="check" :size="18" /> Tout marquer comme lu</button>
    </div>

    <template v-if="notifications.length">
        <div class="fbar"><SearchBox v-model="q" placeholder="Rechercher dans mes notifications" label="Rechercher une notification" /></div>
        <FilterChips v-model="vue" :options="options" label="Filtrer les notifications" />
    </template>

    <div v-if="!notifications.length" class="empty card"><Icon name="bell" :size="40" /><b>Aucune notification</b>Vous serez prévenu ici à chaque événement important.</div>
    <div v-else-if="!liste.length" class="empty card"><Icon name="search" :size="38" /><b>Aucun résultat</b>Aucune notification ne correspond.</div>
    <button v-for="(n, i) in liste" :key="n.id" class="notif rise" :class="[n.type, { new: !n.lu }]" :style="{ '--i': i }" @click="ouvrir(n)">
        <span class="ic"><Icon :name="ICONES[n.type] || 'bell'" :size="19" /></span>
        <span style="flex: 1"><span :class="{ b: !n.lu }">{{ n.message }}</span><br /><span class="small muted">{{ depuis(n.date) }}</span></span>
        <span v-if="!n.lu" class="chip gold">Nouveau</span>
        <Icon name="right" :size="17" />
    </button>
</template>
