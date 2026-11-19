<script setup>
import Icon from './Icon.vue';

defineProps({
    titre: String,
    texte: String,
    variante: { type: String, default: 'demandeur' }, // demandeur | gestionnaire | admin : une apparence par portail
    points: { type: Array, default: () => [] }, // [{ icone, texte }]
    planning: { type: Boolean, default: false }, // aperçu animé du planning (portail gestionnaire)
});

const jours = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven'];
const lignes = [
    { nom: 'Vidéoprojecteur', cases: ['', 'pris', 'pris', '', ''] },
    { nom: 'PC portable HP', cases: ['pris', '', '', 'attente', ''] },
    { nom: 'Salle de réunion A', cases: ['', 'pris', '', 'pris', 'pris'] },
];
</script>

<template>
    <div class="auth" :class="`v-${variante}`">
        <section class="auth-hero">
            <img src="/brand/logo-complet-fond-bleu.png" alt="SupAccess, SUPDECO Dakar" class="auth-logo-hero" />

            <div class="auth-copy">
                <h1>{{ titre }}</h1>
                <p>{{ texte }}</p>
            </div>

            <ul v-if="points.length" class="auth-points">
                <li v-for="p in points" :key="p.texte"><span><Icon :name="p.icone" :size="18" /></span>{{ p.texte }}</li>
            </ul>

            <div v-if="planning" class="plan" aria-hidden="true">
                <div class="plan-h"><span>Planning de la semaine</span><span class="chip gold">Aperçu</span></div>
                <div class="plan-grid">
                    <span />
                    <span v-for="j in jours" :key="j" class="plan-day">{{ j }}</span>
                    <template v-for="(l, r) in lignes" :key="l.nom">
                        <span class="plan-name">{{ l.nom }}</span>
                        <span v-for="(c, i) in l.cases" :key="i" class="cell" :class="c" :style="{ '--d': 0.45 + (r * 5 + i) * 0.05 + 's' }" />
                    </template>
                </div>
                <div class="plan-note">
                    <span><i style="background: #1565d8" />Réservé</span>
                    <span><i style="background: transparent; border: 1.5px dashed #f6c21c" />En attente</span>
                    <span><i style="background: #0e9f5e" />Acceptée par le gestionnaire</span>
                </div>
            </div>

            <p class="auth-foot">Un service de SUPDECO Dakar.</p>
        </section>

        <section class="auth-pane">
            <div class="auth-card">
                <img src="/brand/logo-supaccess.png" alt="SupAccess, SUPDECO Dakar" class="auth-logo-card" />
                <slot />
            </div>
        </section>
    </div>
</template>
