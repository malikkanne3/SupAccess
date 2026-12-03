<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';

const props = defineProps({ email: String, duree: Number, renvoi_dans: { type: Number, default: 0 }, statut: String });
const form = useForm({ code: '' });
const reste = ref(props.renvoi_dans);
const minuteur = setInterval(() => { if (reste.value > 0) reste.value--; }, 1000);
onBeforeUnmount(() => clearInterval(minuteur));

const valider = () => form.post('/verification', { preserveScroll: true, onError: () => form.reset('code') });
const renvoyer = () => router.post('/verification/renvoyer', {}, { preserveScroll: true, onSuccess: () => (reste.value = 60) });
const annuler = () => router.post('/verification/annuler');
</script>

<template>
    <Head title="Vérification en deux étapes" />
    <AuthShell
        titre="Une dernière étape avant d'entrer."
        texte="Pour protéger l'administration, saisissez le code à 6 chiffres que nous venons de vous envoyer par e-mail."
        :points="[{ icone: 'mail', texte: 'Le code arrive par e-mail' }, { icone: 'lock', texte: 'Il est valable ' + duree + ' minutes et ne sert qu\'une fois' }, { icone: 'shield', texte: 'Ne le communiquez à personne' }]"
    >
        <h2>Vérification en deux étapes</h2>
        <p class="sub">Un code vient d'être envoyé à <b>{{ email }}</b>.</p>

        <div v-if="statut" class="banner blue" role="status">
            <Icon name="check-circle" :size="20" />
            <div>{{ statut }}</div>
        </div>

        <form novalidate @submit.prevent="valider">
            <div class="fld">
                <label class="f" for="code">Code de vérification</label>
                <div class="fx">
                    <Icon name="lock" :size="18" class="lead" />
                    <input id="code" v-model="form.code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="in" :class="{ bad: form.errors.code }" placeholder="123456" autofocus />
                </div>
                <div v-if="form.errors.code" class="err">{{ form.errors.code }}</div>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing">
                <span>Valider et accéder au tableau de bord</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>

        <p class="small" style="margin-top: 20px; text-align: center">
            <button type="button" class="btn btn-ghost btn-sm" :disabled="reste > 0" @click="renvoyer">{{ reste > 0 ? 'Renvoyer le code (' + reste + ' s)' : 'Renvoyer le code' }}</button>
            <button type="button" class="btn btn-ghost btn-sm" @click="annuler">Retour à la connexion</button>
        </p>
    </AuthShell>
</template>
