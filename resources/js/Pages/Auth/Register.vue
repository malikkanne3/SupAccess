<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';
import PhotoPicker from '../../Components/PhotoPicker.vue';
import { forceMotDePasse, LIBELLES_FORCE } from '../../utils';

const form = useForm({ name: '', email: '', service: '', password: '', password_confirmation: '', photo: null });
const voir = ref(false);
const force = computed(() => forceMotDePasse(form.password));
const envoyer = () => form.post('/inscription', { forceFormData: true, onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Inscription" />
    <AuthShell
        titre="Créez votre compte, réservez dès aujourd'hui."
        texte="Un compte suffit pour consulter les équipements, suivre vos demandes et recevoir les réponses du gestionnaire."
        :points="[
            { icone: 'id', texte: 'Votre photo permet à l\'école de vous identifier en cas de problème avec le matériel.' },
            { icone: 'bell', texte: 'Chaque décision du gestionnaire vous est envoyée par e-mail.' },
            { icone: 'calendar', texte: 'Suivez vos réservations et votre calendrier en temps réel.' },
        ]"
    >
        <h2>Inscription</h2>
        <p class="sub">Compte demandeur (étudiant ou employé).</p>

        <form @submit.prevent="envoyer" novalidate>
            <div class="fld">
                <PhotoPicker v-model="form.photo" :erreur="form.errors.photo" titre="Votre photo (obligatoire)" aide="Obligatoire : elle permet à l'école de vous identifier en cas de problème avec le matériel emprunté. Vous pourrez la changer plus tard." />
            </div>

            <div class="fld">
                <label class="f" for="name">Nom complet</label>
                <div class="fx">
                    <Icon name="user" :size="18" class="lead" />
                    <input id="name" v-model="form.name" class="in" :class="{ bad: form.errors.name }" autocomplete="name" />
                </div>
                <div v-if="form.errors.name" class="err">{{ form.errors.name }}</div>
            </div>
            <div class="cols2">
                <div class="fld">
                    <label class="f" for="email">Adresse e-mail</label>
                    <input id="email" v-model="form.email" type="email" class="in" :class="{ bad: form.errors.email }" autocomplete="email" inputmode="email" />
                    <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
                </div>
                <div class="fld">
                    <label class="f" for="service">Classe ou service</label>
                    <input id="service" v-model="form.service" class="in" placeholder="Ex. Licence 3 Génie Logiciel" />
                </div>
            </div>
            <div class="cols2">
                <div class="fld">
                    <label class="f" for="mdp">Mot de passe</label>
                    <div class="fx">
                        <input id="mdp" v-model="form.password" :type="voir ? 'text' : 'password'" class="in pw" :class="{ bad: form.errors.password }" autocomplete="new-password" />
                        <button type="button" class="trail" :aria-label="voir ? 'Masquer les mots de passe' : 'Afficher les mots de passe'" @click="voir = !voir">
                            <Icon :name="voir ? 'eye-off' : 'eye'" :size="18" />
                        </button>
                    </div>
                    <div v-if="form.password" class="pw-meter" aria-hidden="true"><i v-for="n in 4" :key="n" :class="n <= force ? 'f' + force : ''" /></div>
                    <div v-if="form.password" class="hint">Solidité : <b>{{ LIBELLES_FORCE[force] }}</b></div>
                    <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
                </div>
                <div class="fld">
                    <label class="f" for="mdp2">Confirmation</label>
                    <input id="mdp2" v-model="form.password_confirmation" :type="voir ? 'text' : 'password'" class="in" autocomplete="new-password" />
                </div>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing">
                <span>{{ form.processing ? 'Création du compte…' : 'Créer mon compte' }}</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>

        <p class="small muted" style="margin-top: 20px; text-align: center">Déjà inscrit ? <Link href="/connexion" class="b">Se connecter</Link></p>
    </AuthShell>
</template>
