<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';

const props = defineProps({ action: String, email: String, minutes: Number, attente: { type: Number, default: 0 }, renvoye: Boolean });
const form = useForm({ code: '' });
const reste = ref(props.attente);
let minuterie;
onMounted(() => { minuterie = setInterval(() => { if (reste.value > 0) reste.value--; }, 1000); });
onBeforeUnmount(() => clearInterval(minuterie));

const nettoyer = () => { form.code = form.code.replace(/\D/g, '').slice(0, 6); };
const envoyer = () => form.post(props.action, { onFinish: () => form.reset('code') });
const renvoyer = () => router.post(`${props.action}/renvoyer`, {}, { onSuccess: () => { reste.value = 60; } });
</script>

<template>
    <Head title="Vérification en deux étapes" />
    <AuthShell
        variante="admin"
        titre="Une dernière vérification."
        texte="Pour protéger l'administration, un code à usage unique vous est envoyé par e-mail après votre mot de passe."
        :points="[{ icone: 'mail', texte: 'Code à 6 chiffres envoyé par e-mail' }, { icone: 'clock', texte: `Valable ${minutes} minutes, une seule fois` }, { icone: 'shield', texte: 'Ne le communiquez à personne' }]"
    >
        <div class="portal-tag"><Icon name="shield" :size="16" /> Vérification en deux étapes</div>
        <h2>Saisissez votre code</h2>
        <p class="sub">Nous venons d'envoyer un code à <b>{{ email }}</b>.</p>

        <div v-if="renvoye" class="banner blue" role="status"><Icon name="check-circle" :size="20" /><div>Un nouveau code vient d'être envoyé. Les précédents ne sont plus valables.</div></div>

        <form novalidate @submit.prevent="envoyer">
            <div class="fld">
                <label class="f" for="code">Code à 6 chiffres</label>
                <input id="code" v-model="form.code" class="in code-input" :class="{ bad: form.errors.code }" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" autofocus @input="nettoyer" />
                <div v-if="form.errors.code" class="err">{{ form.errors.code }}</div>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing || form.code.length < 6">
                <span>Valider et me connecter</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>

        <p class="small muted" style="margin-top: 18px; text-align: center">
            Vous n'avez rien reçu ?
            <button type="button" class="lien" :disabled="reste > 0" @click="renvoyer">{{ reste > 0 ? `Renvoyer le code dans ${reste} s` : 'Renvoyer le code' }}</button>
        </p>
    </AuthShell>
</template>
