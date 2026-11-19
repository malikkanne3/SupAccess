<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Icon from './Icon.vue';

/**
 * Choix d'une photo de profil : clic, glisser-déposer ou appareil photo du téléphone.
 * L'image est recadrée au carré et réduite à 512 px dans le navigateur avant l'envoi (envoi rapide, même en 4G).
 */
const props = defineProps({
    modelValue: { type: Object, default: null }, // File
    actuelle: { type: String, default: null }, // URL de la photo déjà enregistrée
    erreur: { type: String, default: '' },
    titre: { type: String, default: 'Photo de profil' },
    aide: { type: String, default: 'Visage visible, de face, bien éclairé. JPG, PNG ou WebP.' },
    supprimable: { type: Boolean, default: false }, // affiche « Supprimer » pour une photo déjà enregistrée
    petit: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'supprimer']);

const apercu = ref(null);
const message = ref('');
const survol = ref(false);
const occupe = ref(false);
const entree = ref(null);
const camera = ref(null);

const affichee = computed(() => apercu.value || props.actuelle);
const mobile = typeof window !== 'undefined' && ('ontouchstart' in window || navigator.maxTouchPoints > 0);

const lire = (fichier) => new Promise((ok, ko) => {
    const url = URL.createObjectURL(fichier);
    const img = new Image();
    img.onload = () => { URL.revokeObjectURL(url); ok(img); };
    img.onerror = () => { URL.revokeObjectURL(url); ko(new Error('illisible')); };
    img.src = url;
});

async function carre(fichier) {
    const img = await lire(fichier);
    const c = Math.min(img.naturalWidth, img.naturalHeight);
    const cote = Math.min(512, c);
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = cote;
    canvas.getContext('2d').drawImage(img, (img.naturalWidth - c) / 2, (img.naturalHeight - c) / 2, c, c, 0, 0, cote, cote);
    const blob = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.9));
    if (!blob) throw new Error('canvas');
    return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
}

async function choisir(fichier) {
    message.value = '';
    if (!fichier) return;
    if (!fichier.type.startsWith('image/')) { message.value = 'Ce fichier n\'est pas une image.'; return; }
    occupe.value = true;
    try {
        const pret = await carre(fichier);
        if (apercu.value) URL.revokeObjectURL(apercu.value);
        apercu.value = URL.createObjectURL(pret);
        emit('update:modelValue', pret);
    } catch {
        // Format que le navigateur ne sait pas lire (ex. HEIC) : on n'envoie que les formats acceptés par le serveur.
        if (['image/jpeg', 'image/png', 'image/webp'].includes(fichier.type) && fichier.size <= 3 * 1024 * 1024) {
            if (apercu.value) URL.revokeObjectURL(apercu.value);
            apercu.value = URL.createObjectURL(fichier);
            emit('update:modelValue', fichier);
        } else {
            message.value = 'Format non pris en charge. Utilisez une photo JPG, PNG ou WebP.';
        }
    } finally {
        occupe.value = false;
    }
}

const surChoix = (e) => { choisir(e.target.files?.[0]); e.target.value = ''; };
const surDepot = (e) => { survol.value = false; choisir(e.dataTransfer?.files?.[0]); };
const retirer = () => {
    if (apercu.value) URL.revokeObjectURL(apercu.value);
    apercu.value = null;
    message.value = '';
    emit('update:modelValue', null);
};
// Quand le formulaire parent remet la valeur à zéro (après un envoi réussi), on efface aussi l'aperçu local.
watch(() => props.modelValue, (v) => {
    if (!v && apercu.value) { URL.revokeObjectURL(apercu.value); apercu.value = null; }
});
const ouvrir = () => entree.value && entree.value.click();
defineExpose({ ouvrir });
onBeforeUnmount(() => apercu.value && URL.revokeObjectURL(apercu.value));
</script>

<template>
    <div class="picker" :class="{ sm: petit }">
        <div class="picker-drop" :class="{ has: affichee, over: survol }" @dragover.prevent="survol = true" @dragleave="survol = false" @drop.prevent="surDepot">
            <img v-if="affichee" :src="affichee" alt="Aperçu de la photo" />
            <span v-else class="ph-tx"><Icon name="camera" :size="30" />Ajouter<br />une photo</span>
            <span v-if="affichee" class="shade"><Icon name="camera" :size="22" />Changer</span>
            <input ref="entree" type="file" accept="image/jpeg,image/png,image/webp,image/*" :aria-label="titre" @change="surChoix" />
        </div>

        <div class="picker-side">
            <div class="b">{{ titre }}</div>
            <div class="row" style="margin-top: 10px">
                <button type="button" class="btn btn-soft btn-sm" :disabled="occupe" @click="entree.click()"><Icon name="upload" :size="15" /> {{ affichee ? 'Changer' : 'Choisir une photo' }}</button>
                <button v-if="mobile" type="button" class="btn btn-soft btn-sm" :disabled="occupe" @click="camera.click()"><Icon name="camera" :size="15" /> Prendre une photo</button>
                <button v-if="apercu" type="button" class="btn btn-ghost btn-sm" @click="retirer"><Icon name="x" :size="15" /> Annuler le choix</button>
                <button v-else-if="supprimable && actuelle" type="button" class="btn btn-ghost btn-sm" style="color: var(--red)" @click="emit('supprimer')"><Icon name="trash" :size="15" /> Supprimer</button>
            </div>
            <div class="hint">{{ aide }}</div>
            <div v-if="message || erreur" class="err">{{ message || erreur }}</div>
            <input ref="camera" type="file" accept="image/*" capture="user" class="pf-photo-input" tabindex="-1" aria-hidden="true" @change="surChoix" />
        </div>
    </div>
</template>
