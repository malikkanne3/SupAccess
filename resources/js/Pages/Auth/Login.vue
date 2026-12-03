<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthShell from '../../Components/AuthShell.vue';
import Icon from '../../Components/Icon.vue';

// Un portail par rôle : /connexion (demandeur) ; gestionnaire et admin ont une adresse secrète fournie par le serveur.
const props = defineProps({ portail: { type: String, default: 'demandeur' }, statut: { type: String, default: null }, action: { type: String, default: '/connexion' } });

const PORTAILS = {
    demandeur: {
        head: 'Connexion',
        titre: "Le matériel de l'école, réservé en deux minutes.",
        texte: 'Projecteurs, ordinateurs, switchs, salles de réunion : faites votre demande et suivez sa validation.',
        points: [
            { icone: 'calendar', texte: 'Votre calendrier de réservations' },
            { icone: 'check-circle', texte: 'Aucune double réservation possible' },
            { icone: 'bell', texte: 'Une notification à chaque décision' },
        ],
        planning: false,
        etiquette: '',
        icone: '',
        h2: 'Connexion',
        sous: 'Accédez à votre espace SUPDECO.',
        champ: 'prenom.nom@supdeco.sn',
        note: '',
    },
    gestionnaire: {
        head: 'Connexion gestionnaire',
        titre: "Gardez le parc d'équipements sous contrôle.",
        texte: 'Traitez les demandes, suivez les retours et déclarez les pannes depuis un seul espace.',
        points: [],
        planning: true,
        etiquette: 'Espace gestionnaire',
        icone: 'clipboard',
        h2: 'Connexion gestionnaire',
        sous: 'Réservé aux gestionnaires du matériel.',
        champ: 'gestionnaire@supdeco.sn',
        note: "Votre compte est créé par l'administration. En cas de problème d'accès, contactez la direction.",
    },
    admin: {
        head: 'Connexion administration',
        titre: "L'administration de SupAccess.",
        texte: "Gérez les comptes, les rôles et les règles de réservation, et suivez l'utilisation du matériel.",
        points: [
            { icone: 'users', texte: 'Comptes et rôles des utilisateurs' },
            { icone: 'chart', texte: "Rapports et statistiques d'utilisation" },
            { icone: 'sliders', texte: 'Règles de réservation de l\'école' },
        ],
        planning: false,
        etiquette: 'Espace administration',
        icone: 'shield',
        h2: 'Connexion administration',
        sous: "Accès réservé à l'administration de SUPDECO.",
        champ: 'admin@supdeco.sn',
        note: 'Les comptes administrateur sont créés par un autre administrateur.',
    },
};

const c = computed(() => PORTAILS[props.portail] || PORTAILS.demandeur);
const form = useForm({ email: '', password: '', remember: false });
const voir = ref(false);
const envoyer = () => form.post(props.action, { onFinish: () => form.reset('password') });
</script>

<template>
    <Head :title="c.head" />
    <AuthShell :variante="portail" :titre="c.titre" :texte="c.texte" :points="c.points" :planning="c.planning">
        <div v-if="c.etiquette" class="portal-tag"><Icon :name="c.icone" :size="16" /> {{ c.etiquette }}</div>
        <h2>{{ c.h2 }}</h2>
        <p class="sub">{{ c.sous }}</p>
        <div v-if="statut" class="banner blue" role="status"><Icon name="check-circle" :size="20" /><div>{{ statut }}</div></div>

        <form @submit.prevent="envoyer" novalidate>
            <div class="fld">
                <label class="f" for="email">Adresse e-mail</label>
                <div class="fx">
                    <Icon name="mail" :size="18" class="lead" />
                    <input id="email" v-model="form.email" type="email" class="in" :class="{ bad: form.errors.email }" autocomplete="username" :placeholder="c.champ" autofocus />
                </div>
                <div v-if="form.errors.email" class="err">{{ form.errors.email }}</div>
            </div>
            <div class="fld">
                <label class="f" for="mdp">Mot de passe</label>
                <div class="fx">
                    <Icon name="lock" :size="18" class="lead" />
                    <input id="mdp" v-model="form.password" :type="voir ? 'text' : 'password'" class="in pw" :class="{ bad: form.errors.password }" autocomplete="current-password" />
                    <button type="button" class="trail" :aria-label="voir ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" @click="voir = !voir">
                        <Icon :name="voir ? 'eye-off' : 'eye'" :size="18" />
                    </button>
                </div>
                <div v-if="form.errors.password" class="err">{{ form.errors.password }}</div>
            </div>
            <div class="row between wrap" style="margin-bottom: 20px">
                <label class="check"><input v-model="form.remember" type="checkbox" /> Rester connecté</label>
                <Link href="/mot-de-passe-oublie" class="small b">Mot de passe oublié ?</Link>
            </div>
            <button class="btn btn-lg btn-block" :disabled="form.processing">
                <span>Se connecter</span><Icon name="arrow-right" :size="18" class="arrow" />
            </button>
        </form>

        <!-- Le demandeur crée lui-même son compte ; gestionnaires et administrateurs sont créés par l'administration. -->
        <p v-if="portail === 'demandeur'" class="small muted" style="margin-top: 20px; text-align: center">
            Pas encore de compte ? <Link href="/inscription" class="b">Créer mon compte étudiant</Link>
        </p>
        <template v-else>
            <p class="small muted" style="margin-top: 20px; text-align: center">{{ c.note }}</p>
            <p class="small" style="margin-top: 10px; text-align: center"><Link href="/connexion" class="b">Vous êtes étudiant ? Connexion étudiant</Link></p>
        </template>
    </AuthShell>
</template>
