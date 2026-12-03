<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';

defineProps({ envoye: Boolean });
const form = useForm({ email: '' });
const envoyer = () => form.post('/mot-de-passe-oublie', { preserveScroll: true });
</script>

<template>
    <Head title="Mot de passe oublié" />
    <AuthShell
        titre="Pas de panique, on vous aide à rentrer."
        texte="Saisissez l'adresse e-mail de votre compte : nous vous envoyons un lien pour choisir un nouveau mot de passe."
        :points="[{ icone: 'mail', texte: 'Un lien arrive par e-mail' }, { icone: 'lock', texte: 'Il est valable 60 minutes et ne sert qu\'une fois' }, { icone: 'shield', texte: 'Votre ancien mot de passe reste valable tant que vous n\'avez pas cliqué' }]"
    >
        <h2>Mot de passe oublié</h2>
        <p class="sub">Nous vous envoyons un lien de réinitialisation.</p>

        <div v-if="envoye" class="banner blue" role="status">
            <Icon name="check-circle" :size="20" />
            <div><b>Vérifiez votre boîte de réception.</b> Si cette adresse correspond à un compte actif, un e-mail vient de partir. Pensez à regarder dans les courriers indésirables.</div>
        </div>

        <form novalidate @submit.prevent="envoyer">
            <div class="fld">
                <label class="f" for="email">Adresse e-mail</label>
                <div class="fx">
                    <Icon name="mail" :size="18" class="lead" />
                    <input id="email" v-model="form.email" type="email" class="in" :class="{ bad: form.errors.email }" autocomplete="username" placeholder="prenom.nom@supdeco.sn" autofocus />
                </div>
                <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing">
                <span>Envoyer le lien</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>

        <p class="small" style="margin-top: 20px; text-align: center"><Link href="/connexion" class="b">Retour à la connexion</Link></p>
    </AuthShell>
</template>
