<script setup>
import { onMounted, ref } from 'vue';
import Icon from './Icon.vue';
import { activerPush, desactiverPush, etatPush, testerPush } from '../push';

const etat = ref('chargement');
const occupe = ref(false);
const message = ref('');
const erreur = ref('');
const iphone = /iPhone|iPad|iPod/.test(navigator.userAgent);

const ERREURS = {
    refuse: 'Notifications refusées. Autorisez-les dans les réglages du navigateur pour ce site, puis réessayez.',
    'non-configure': 'Les notifications push ne sont pas encore configurées sur ce serveur.',
};

const rafraichir = async () => { etat.value = await etatPush(); };
onMounted(rafraichir);

async function agir(action, succes = '') {
    occupe.value = true; erreur.value = ''; message.value = '';
    try {
        const r = await action();
        message.value = typeof succes === 'function' ? succes(r) : succes;
    } catch (e) {
        erreur.value = ERREURS[e.message] || 'Une erreur est survenue. Réessayez dans un instant.';
    } finally {
        occupe.value = false;
        await rafraichir();
    }
}
const activer = () => agir(activerPush, 'Notifications activées sur cet appareil.');
const desactiver = () => agir(desactiverPush, 'Notifications désactivées sur cet appareil.');
const tester = () => agir(testerPush, (r) => (r.envoyes > 0 ? 'Notification envoyée : elle arrive dans quelques secondes.' : "Aucun appareil n'a reçu la notification. Réactivez les notifications puis réessayez."));
</script>

<template>
    <div class="card">
        <div class="pf-sec"><span class="ic"><Icon name="bell" :size="19" /></span><div><h3>Notifications sur cet appareil</h3><p>Recevez les alertes SupAccess même quand l'application est fermée</p></div></div>

        <p v-if="etat === 'chargement'" class="small muted">Vérification…</p>
        <p v-else-if="etat === 'non-supporte'" class="small muted">Ce navigateur ne permet pas les notifications push.<span v-if="iphone"> Sur iPhone, ouvrez SupAccess dans Safari, touchez « Partager » puis « Sur l'écran d'accueil », et ouvrez l'application depuis l'écran d'accueil.</span></p>
        <p v-else-if="etat === 'non-configure'" class="small muted">Les notifications push ne sont pas encore activées sur ce serveur. Contactez l'administrateur.</p>
        <p v-else-if="etat === 'bloque'" class="small muted">Les notifications sont bloquées pour ce site. Autorisez-les dans les réglages du navigateur, puis revenez sur cette page.</p>
        <template v-else>
            <p class="small muted">{{ etat === 'actif' ? 'Les notifications sont activées sur cet appareil.' : 'Les notifications sont désactivées sur cet appareil.' }}</p>
            <div class="btns" style="margin-top: 12px">
                <button v-if="etat === 'inactif'" type="button" class="btn" :disabled="occupe" @click="activer"><Icon name="bell" :size="17" /> Activer sur cet appareil</button>
                <template v-else>
                    <button type="button" class="btn btn-soft" :disabled="occupe" @click="tester">Envoyer une notification de test</button>
                    <button type="button" class="btn btn-ghost" :disabled="occupe" @click="desactiver">Désactiver</button>
                </template>
            </div>
        </template>
        <p v-if="message" class="small" style="margin-top: 10px; color: var(--green)">{{ message }}</p>
        <div v-if="erreur" class="err" style="margin-top: 10px">{{ erreur }}</div>
    </div>
</template>
