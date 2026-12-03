<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';

const props = defineProps({ token: String, email: { type: String, default: '' } });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const voir = ref(false);
const envoyer = () => form.post('/reinitialiser-mot-de-passe', { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Nouveau mot de passe" />
    <AuthShell
        titre="Choisissez un nouveau mot de passe."
        texte="Prenez-en un que vous n'utilisez nulle part ailleurs : au moins 8 caractères."
        :points="[{ icone: 'lock', texte: 'Au moins 8 caractères' }, { icone: 'shield', texte: 'Vous serez ensuite renvoyé vers votre connexion' }]"
    >
        <h2>Nouveau mot de passe</h2>
        <p class="sub">Pour le compte {{ email || 'concerné' }}.</p>

        <form novalidate @submit.prevent="envoyer">
            <div v-if="form.errors.email" class="banner red" role="alert"><Icon name="alert" :size="20" /><div>{{ form.errors.email }} <Link href="/mot-de-passe-oublie" class="b">Faire une nouvelle demande</Link></div></div>
            <div class="fld">
                <label class="f" for="mdp">Nouveau mot de passe</label>
                <div class="fx">
                    <Icon name="lock" :size="18" class="lead" />
                    <input id="mdp" v-model="form.password" :type="voir ? 'text' : 'password'" class="in pw" :class="{ bad: form.errors.password }" autocomplete="new-password" autofocus />
                    <button type="button" class="trail" :aria-label="voir ? 'Masquer les mots de passe' : 'Afficher les mots de passe'" @click="voir = !voir"><Icon :name="voir ? 'eye-off' : 'eye'" :size="18" /></button>
                </div>
                <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
            </div>
            <div class="fld">
                <label class="f" for="mdp2">Confirmation</label>
                <div class="fx">
                    <Icon name="lock" :size="18" class="lead" />
                    <input id="mdp2" v-model="form.password_confirmation" :type="voir ? 'text' : 'password'" class="in" autocomplete="new-password" />
                </div>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing">
                <span>Enregistrer le mot de passe</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>
    </AuthShell>
</template>
