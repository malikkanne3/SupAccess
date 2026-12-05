<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Icon from '../Components/Icon.vue';
import EquipThumb from '../Components/EquipThumb.vue';
import Avatar from '../Components/Avatar.vue';
import StatusBadge from '../Components/StatusBadge.vue';
import Num from '../Components/Num.vue';
import { dans, depuis, fmtDate, fmtRange, fmtTime, jourDuMois, moisCourt, plur, restant, salutation } from '../utils';

const props = defineProps({ role: String, data: Object });
const user = computed(() => usePage().props.auth.user);
const prenom = computed(() => user.value.name.split(' ')[0]);
const q = ref('');
const chercher = () => router.get('/equipements', q.value ? { q: q.value } : {});
const lire = (n) => router.post(`/notifications/${n.id}/lire`);

/* ---------- Demandeur ---------- */
const phrase = computed(() => {
    const d = props.data;
    if (props.role !== 'demandeur') return '';
    if (d.a_rendre.length) return `Vous avez ${plur(d.a_rendre.length, 'équipement', 'équipements')} à rapporter au gestionnaire.`;
    if (d.en_cours.length) return `Vous utilisez ${plur(d.en_cours.length, 'équipement', 'équipements')} en ce moment.`;
    if (d.alternatives) return 'Le gestionnaire vous a fait une proposition : elle attend votre réponse.';
    if (d.en_attente) return `${plur(d.en_attente, 'demande attend', 'demandes attendent')} la validation du gestionnaire.`;
    if (d.prochaines.length) return 'Tout est en ordre : votre prochaine réservation arrive bientôt.';
    return "Prêt pour une nouvelle réservation ? Choisissez un équipement dans le catalogue.";
});
const progression = computed(() => (props.data.limite ? Math.min(100, (props.data.actives / props.data.limite) * 100) : 0));
const ICONES = { info: 'bell', success: 'check-circle', warning: 'alert', danger: 'alert' };

/* ---------- Gestionnaire ---------- */
const u = computed(() => props.data.unites || {});
const donut = computed(() => {
    const t = Math.max(1, u.value.total || 1);
    const a = (u.value.dispo / t) * 100;
    const b = a + (u.value.reserve / t) * 100;
    return { '--a': `${a}%`, '--b': `${b}%` };
});
const iaChip = { ACCEPTER: ['Accepter', 'green'], REFUSER: ['Refuser', 'red'], ALTERNATIVE: ['Alternative', 'purple'], ATTENTION: ['Vigilance', 'gold'] };
const retardTxt = (r) => { const h = Math.max(0, Math.round((Date.now() - new Date(r.date_fin.replace(' ', 'T')).getTime()) / 3600000)); return h >= 48 ? `${Math.round(h / 24)} jours` : `${h} h`; };
</script>

<template>
    <Head title="Tableau de bord" />

    <!-- ===================== DEMANDEUR ===================== -->
    <template v-if="role === 'demandeur'">
        <div v-if="data.bloque" class="banner red">
            <Icon name="alert" :size="20" />
            <div><b>Vos nouvelles réservations sont bloquées.</b> Vous avez cumulé trop de retards récents : rapportez le matériel en retard et contactez le gestionnaire pour être débloqué.</div>
        </div>
        <section class="hello">
            <Avatar :photo="user.photo_url" :nom="user.name" :initiales="user.initiales" :size="68" />
            <div class="grow">
                <h1>{{ salutation() }}, {{ prenom }}</h1>
                <p>{{ phrase }}</p>
            </div>
            <div class="actions">
                <Link href="/reservations/nouvelle" class="btn btn-gold btn-lg"><Icon name="plus" :size="18" /> Nouvelle réservation</Link>
                <Link href="/equipements" class="btn btn-glass btn-lg"><Icon name="box" :size="18" /> Parcourir le catalogue</Link>
            </div>
        </section>

        <Link v-if="data.a_rendre.length" href="/mes-reservations?statut=TERMINEE" class="banner red">
            <Icon name="alert" />
            <div>
                <b>{{ plur(data.a_rendre.length, 'équipement à rendre', 'équipements à rendre') }} au gestionnaire</b>
                <div class="small">{{ data.a_rendre.map((r) => r.equipement.nom).join(', ') }}. Tant qu'ils ne sont pas marqués « rendus », ils comptent dans votre limite.</div>
            </div>
            <Icon name="right" :size="18" class="chev" />
        </Link>
        <Link v-if="data.alternatives" href="/mes-reservations?statut=ALTERNATIVE" class="banner">
            <Icon name="swap" />
            <div><b>Le gestionnaire vous propose un autre équipement</b><div class="small">Acceptez ou refusez depuis « Mes réservations ».</div></div>
            <Icon name="right" :size="18" class="chev" />
        </Link>
        <Link v-if="data.photo_manquante" href="/profil" class="banner blue">
            <Icon name="id" />
            <div><b>Ajoutez votre photo de profil</b><div class="small">Elle permet à l'école de vous identifier en cas de problème avec le matériel que vous empruntez.</div></div>
            <Icon name="right" :size="18" class="chev" />
        </Link>

        <Link v-for="r in data.en_cours" :key="r.id" href="/mes-reservations?statut=ACCEPTEE" class="now">
            <span class="live" aria-hidden="true" />
            <div class="grow">
                <div class="b">À utiliser en ce moment : <EquipThumb :photo="r.equipement.vignette" :taille="28" />{{ r.equipement.nom }} <span class="muted">×{{ r.quantite }}</span></div>
                <div class="small muted">Jusqu'au {{ fmtDate(r.date_fin) }} à {{ fmtTime(r.date_fin) }} (il reste {{ restant(r.date_fin) }}). Rapportez-le au gestionnaire à la fin.</div>
            </div>
            <Icon name="right" :size="18" class="chev" />
        </Link>

        <nav class="qa" aria-label="Actions rapides">
            <Link href="/reservations/nouvelle"><span class="qi"><Icon name="plus" :size="20" /></span><span class="qt">Réserver<small>Nouvelle demande</small></span></Link>
            <Link href="/equipements"><span class="qi"><Icon name="box" :size="20" /></span><span class="qt">Catalogue<small>{{ data.nb_catalogue }} équipement(s)</small></span></Link>
            <Link href="/calendrier"><span class="qi"><Icon name="calendar" :size="20" /></span><span class="qt">Calendrier<small>Mes dates</small></span></Link>
            <Link href="/mes-reservations"><span class="qi"><Icon name="clipboard" :size="20" /></span><span class="qt">Mes réservations<small>Suivi et historique</small></span></Link>
        </nav>

        <div class="grid g4 stagger">
            <Link href="/mes-reservations" class="tile hero">
                <div class="ic"><Icon name="clipboard" /></div>
                <div style="flex: 1; min-width: 0">
                    <strong><Num :v="data.actives" /> / {{ data.limite }}</strong><span>Réservations actives</span>
                    <div class="progress"><i :style="{ width: progression + '%' }" /></div>
                </div>
            </Link>
            <Link href="/mes-reservations?statut=EN_ATTENTE" class="tile gold"><div class="ic"><Icon name="clock" /></div><div><strong><Num :v="data.en_attente" /></strong><span>En attente de validation</span></div></Link>
            <Link href="/mes-reservations?statut=ACCEPTEE" class="tile green"><div class="ic"><Icon name="check-circle" /></div><div><strong><Num :v="data.acceptees" /></strong><span>Acceptées</span></div></Link>
            <Link href="/mes-reservations?statut=TERMINEE" class="tile purple"><div class="ic"><Icon name="return" /></div><div><strong><Num :v="data.a_rendre.length" /></strong><span>À rendre</span></div></Link>
        </div>

        <div class="grid g-main mt">
            <div style="display: grid; gap: 18px; align-content: start">
                <div v-reveal class="card">
                    <div class="card-h"><h3>Mes prochaines réservations</h3><Link href="/mes-reservations" class="small b see-all">Tout voir <Icon name="right" :size="15" /></Link></div>
                    <div v-if="!data.prochaines.length" class="empty">
                        <Icon name="calendar" :size="38" /><b>Aucune réservation à venir</b>
                        Choisissez un équipement et envoyez votre première demande.
                        <div class="mt-s"><Link href="/equipements" class="btn btn-sm">Parcourir les équipements</Link></div>
                    </div>
                    <div v-else class="list">
                        <Link v-for="(r, i) in data.prochaines" :key="r.id" :href="`/mes-reservations?statut=${r.statut}`" class="link-row rise" :style="{ '--i': i }">
                            <div class="dbox"><b>{{ jourDuMois(r.date_debut) }}</b><small>{{ moisCourt(r.date_debut) }}</small></div>
                            <div class="grow">
                                <div class="b" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap"><EquipThumb :photo="r.equipement.vignette" :taille="28" />{{ r.equipement.nom }} <span class="muted">×{{ r.quantite }}</span></div>
                                <div class="small muted">{{ fmtRange(r.date_debut, r.date_fin) }} · {{ dans(r.date_debut) }}</div>
                            </div>
                            <StatusBadge :s="r.statut" />
                            <Icon name="right" :size="17" class="chev" />
                        </Link>
                    </div>
                </div>

                <div v-reveal class="card">
                    <div class="card-h"><h3>Dernières notifications</h3><Link href="/notifications" class="small b see-all">Tout voir <Icon name="right" :size="15" /></Link></div>
                    <div v-if="!data.notifications.length" class="empty"><Icon name="bell" :size="34" /><b>Rien de nouveau</b>Vous serez prévenu ici à chaque décision du gestionnaire.</div>
                    <div v-else class="list">
                        <button v-for="(n, i) in data.notifications" :key="n.id" type="button" class="link-row rise" :style="{ '--i': i, border: 0, background: 'none', font: 'inherit', textAlign: 'left', width: 'calc(100% + 20px)' }" @click="lire(n)">
                            <span class="nmini" :class="n.type" style="flex: 1; min-width: 0">
                                <span class="ic"><Icon :name="ICONES[n.type] || 'bell'" :size="17" /></span>
                                <span style="min-width: 0"><span class="t" :class="{ b: !n.lu }">{{ n.message }}</span><span class="small muted" style="display: block; margin-top: 2px">{{ depuis(n.date) }}</span></span>
                            </span>
                            <i v-if="!n.lu" class="dot-new" aria-label="Non lue" />
                            <Icon name="right" :size="17" class="chev" />
                        </button>
                    </div>
                </div>
            </div>

            <div style="display: grid; gap: 18px; align-content: start">
                <div v-if="data.favoris.length" v-reveal class="card">
                    <div class="card-h"><h3><Icon name="heart" :size="18" class="coeur-btn" /> Mes favoris</h3><Link href="/equipements?favoris=1" class="small b see-all">Tout voir <Icon name="right" :size="15" /></Link></div>
                    <div class="list">
                        <div v-for="e in data.favoris" :key="e.id" class="row between">
                            <Link :href="`/equipements/${e.id}`" class="nm"><div class="b"><EquipThumb :photo="e.vignette" :taille="28" />{{ e.nom }}</div><div class="small muted">{{ e.categorie?.nom || 'Sans catégorie' }}</div></Link>
                            <Link :href="`/reservations/nouvelle?equipement=${e.id}`" class="btn btn-soft btn-sm">Réserver</Link>
                        </div>
                    </div>
                </div>
                <div v-reveal class="card">
                    <div class="card-h"><h3>Catalogue</h3><Link href="/equipements" class="small b see-all">Tout voir <Icon name="right" :size="15" /></Link></div>
                    <form class="search quick-search" @submit.prevent="chercher"><Icon name="search" :size="18" /><input v-model="q" class="in" placeholder="Rechercher un équipement…" aria-label="Rechercher un équipement" /></form>
                    <div v-if="!data.catalogue.length" class="empty">Aucun équipement au catalogue pour le moment.</div>
                    <div class="list">
                        <div v-for="(e, i) in data.catalogue" :key="e.id" class="item rise" :style="{ '--i': i }">
                            <Link :href="`/equipements/${e.id}`" class="nm"><div class="b"><EquipThumb :photo="e.vignette" :taille="28" />{{ e.nom }}</div><div class="small muted">{{ e.categorie?.nom || 'Sans catégorie' }}</div></Link>
                            <Link :href="`/reservations/nouvelle?equipement=${e.id}`" class="btn btn-soft btn-sm">Réserver</Link>
                        </div>
                    </div>
                </div>

                <div v-reveal class="card">
                    <h3>Mon activité</h3>
                    <div class="mini-kv">
                        <Link href="/mes-reservations?onglet=historique"><span>Demandes effectuées</span><b>{{ data.total }}</b></Link>
                        <Link href="/mes-reservations?onglet=historique&statut=RENDUE"><span>Équipements rendus</span><b>{{ data.rendues }}</b></Link>
                        <Link href="/mes-reservations"><span>Réservations autorisées</span><b>{{ data.actives }} / {{ data.limite }}</b></Link>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <!-- ===================== GESTIONNAIRE ===================== -->
    <template v-else-if="role === 'gestionnaire'">
        <section class="hello">
            <Avatar :photo="user.photo_url" :nom="user.name" :initiales="user.initiales" :size="68" />
            <div class="grow">
                <h1>{{ salutation() }}, {{ prenom }}</h1>
                <p v-if="data.nb_attente">{{ plur(data.nb_attente, 'demande attend', 'demandes attendent') }} votre décision.</p>
                <p v-else-if="data.nb_retours">{{ plur(data.nb_retours, 'équipement est attendu', 'équipements sont attendus') }} au retour.</p>
                <p v-else>L'activité du parc d'équipements en un coup d'œil.</p>
            </div>
            <div class="actions">
                <Link href="/demandes" class="btn btn-gold btn-lg"><Icon name="clipboard" :size="18" /> Traiter les demandes</Link>
                <Link href="/equipements/creer" class="btn btn-glass btn-lg"><Icon name="plus" :size="18" /> Nouvel équipement</Link>
            </div>
        </section>

        <div class="grid g4 stagger">
            <Link href="/demandes" class="tile hero"><div class="ic"><Icon name="clock" /></div><div><strong><Num :v="data.nb_attente" /></strong><span>Demandes en attente</span></div></Link>
            <Link href="/demandes?vue=cours" class="tile green"><div class="ic"><Icon name="check-circle" /></div><div><strong><Num :v="data.nb_cours" /></strong><span>Réservations en cours</span></div></Link>
            <Link href="/demandes?vue=retours" class="tile purple"><div class="ic"><Icon name="return" /></div><div><strong><Num :v="data.nb_retours" /></strong><span>Retours attendus</span></div></Link>
            <Link href="/pannes" class="tile red"><div class="ic"><Icon name="alert" /></div><div><strong><Num :v="data.nb_pannes" /></strong><span>Pannes en cours</span></div></Link>
        </div>

        <div class="grid g-main mt">
            <div v-reveal class="card">
                <div class="card-h"><h3>Demandes à traiter</h3><Link href="/demandes" class="small b see-all">Tout voir <Icon name="right" :size="15" /></Link></div>
                <div v-if="!data.attente.length" class="empty"><Icon name="check-circle" :size="38" /><b>Tout est à jour</b>Aucune demande en attente de validation.</div>
                <div v-else class="list">
                    <div v-for="(r, i) in data.attente" :key="r.id" class="item rise" :style="{ '--i': i }">
                        <Avatar :photo="r.photo_url" :nom="r.demandeur" :size="42" zoom :sous="r.service || ''" />
                        <Link :href="`/demandes?q=${encodeURIComponent(r.demandeur)}`" class="nm">
                            <div class="b"><EquipThumb :photo="r.equipement.vignette" :taille="28" />{{ r.equipement.nom }} <span class="muted">×{{ r.quantite }}</span></div>
                            <div class="small muted" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap">{{ r.demandeur }}<span v-if="r.service"> ({{ r.service }})</span> — {{ fmtRange(r.date_debut, r.date_fin) }}</div>
                        </Link>
                        <span class="chip" :class="iaChip[r.ia][1]" style="flex: none"><Icon name="sparkle" :size="13" /> IA : {{ iaChip[r.ia][0] }}</span>
                    </div>
                </div>
            </div>

            <Link v-reveal href="/equipements" class="card card-link">
                <h3>Répartition du parc</h3>
                <div class="row" style="gap: 22px; flex-wrap: wrap">
                    <div class="donut" :style="donut"><span><div><b>{{ u.total }}</b>unités</div></span></div>
                    <div class="small" style="display: grid; gap: 10px">
                        <div><i class="dot" style="background: var(--green)" /><b>{{ u.dispo }}</b> disponibles</div>
                        <div><i class="dot" style="background: var(--gold)" /><b>{{ u.reserve }}</b> réservées</div>
                        <div><i class="dot" style="background: var(--red)" /><b>{{ u.panne }}</b> en panne</div>
                    </div>
                </div>
                <div class="muted small mt-s">{{ data.etats.DISPO }} équipement(s) disponible(s), {{ data.etats.RESERVE }} réservé(s), {{ data.etats.PANNE }} en panne.</div>
            </Link>
        </div>

        <div v-reveal class="card mt">
            <div class="card-h"><h3>Retours attendus</h3><Link href="/demandes?vue=retours" class="small b see-all">Gérer les retours <Icon name="right" :size="15" /></Link></div>
            <div v-if="!data.retours.length" class="empty">Aucun équipement en attente de retour.</div>
            <div v-else class="list">
                <div v-for="(r, i) in data.retours" :key="r.id" class="item rise" :style="{ '--i': i }">
                    <Avatar :photo="r.photo_url" :nom="r.demandeur" :size="42" zoom :sous="r.email" />
                    <Link href="/demandes?vue=retours" class="nm">
                        <div class="b"><EquipThumb :photo="r.equipement.vignette" :taille="28" />{{ r.equipement.nom }} <span class="muted">×{{ r.quantite }}</span></div>
                        <div class="small muted">{{ r.demandeur }} — devait être rendu le {{ fmtDate(r.date_fin) }} (retard : {{ retardTxt(r) }})</div>
                    </Link>
                    <StatusBadge :s="r.statut" />
                </div>
            </div>
        </div>
    </template>

    <!-- ===================== ADMIN ===================== -->
    <template v-else>
        <section class="hello">
            <Avatar :photo="user.photo_url" :nom="user.name" :initiales="user.initiales" :size="68" />
            <div class="grow">
                <h1>{{ salutation() }}, {{ prenom }}</h1>
                <p>Vue d'ensemble de l'utilisation de SupAccess sur les 30 derniers jours.</p>
            </div>
            <div class="actions">
                <Link href="/admin/rapports" class="btn btn-gold btn-lg"><Icon name="chart" :size="18" /> Voir les rapports</Link>
                <Link href="/admin/utilisateurs" class="btn btn-glass btn-lg"><Icon name="users" :size="18" /> Utilisateurs</Link>
            </div>
        </section>

        <Link v-if="data.retards.length" href="/admin/utilisateurs?statut=retard" class="banner red">
            <Icon name="alert" />
            <div><b>{{ plur(data.retards.length, 'équipement non rendu', 'équipements non rendus') }}</b><div class="small">Voir les utilisateurs concernés. Un compte est désactivé automatiquement après 3 jours de retard.</div></div>
            <Icon name="right" :size="18" class="chev" />
        </Link>
        <Link v-if="data.sans_photo" href="/admin/utilisateurs?statut=sans_photo" class="banner blue">
            <Icon name="id" />
            <div><b>{{ plur(data.sans_photo, 'demandeur n\'a', 'demandeurs n\'ont') }} pas de photo de profil</b><div class="small">Sans photo, il est plus difficile de les identifier en cas de problème avec le matériel.</div></div>
            <Icon name="right" :size="18" class="chev" />
        </Link>

        <div class="grid g4 stagger">
            <Link href="/admin/rapports" class="tile hero"><div class="ic"><Icon name="clipboard" /></div><div><strong><Num :v="data.resume.demandes" /></strong><span>Demandes (30 jours)</span></div></Link>
            <Link href="/admin/rapports" class="tile green"><div class="ic"><Icon name="check-circle" /></div><div><strong>{{ data.resume.taux_acceptation }} %</strong><span>Taux d'acceptation</span></div></Link>
            <Link href="/admin/utilisateurs" class="tile gold"><div class="ic"><Icon name="users" /></div><div><strong><Num :v="data.utilisateurs.demandeur + data.utilisateurs.gestionnaire + data.utilisateurs.admin" /></strong><span>Comptes utilisateurs</span></div></Link>
            <Link href="/admin/rapports" class="tile purple"><div class="ic"><Icon name="box" /></div><div><strong><Num :v="data.nb_equipements" /></strong><span>Équipements au catalogue</span></div></Link>
        </div>

        <div class="grid g-main mt">
            <div style="display: grid; gap: 18px; align-content: start">
                <div v-reveal class="card">
                    <div class="card-h"><h3>Équipements les plus utilisés</h3><Link href="/admin/rapports" class="small b see-all">Détail <Icon name="right" :size="15" /></Link></div>
                    <div v-if="!data.top.length" class="empty">Pas encore de données.</div>
                    <div v-for="e in data.top" :key="e.id" class="bar-row">
                        <span>{{ e.nom }}</span>
                        <div class="meter"><i :style="{ width: Math.max(2, e.taux_utilisation) + '%' }" /></div>
                        <span class="v">{{ e.reservations }}</span>
                    </div>
                    <div class="hint">Nombre de réservations sur la période.</div>
                </div>

                <div v-reveal class="card">
                    <div class="card-h"><h3>Retours en retard</h3><Link href="/admin/utilisateurs?statut=retard" class="small b see-all">Voir <Icon name="right" :size="15" /></Link></div>
                    <div v-if="!data.retards.length" class="empty"><Icon name="check-circle" :size="34" /><b>Aucun retard</b>Tous les équipements ont été rendus à temps.</div>
                    <div v-else class="list">
                        <div v-for="(r, i) in data.retards" :key="r.id" class="item rise" :style="{ '--i': i }">
                            <Avatar :photo="r.photo_url" :nom="r.demandeur" :initiales="r.initiales" :size="42" zoom :off="!r.actif" :sous="r.email" />
                            <Link :href="`/admin/utilisateurs?q=${encodeURIComponent(r.email)}`" class="nm">
                                <div class="b">{{ r.demandeur }} <span v-if="!r.actif" class="chip gray">Compte désactivé</span></div>
                                <div class="small muted" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap"><EquipThumb :photo="r.equipement.vignette" :taille="28" />{{ r.equipement.nom }} ×{{ r.quantite }} — retard : {{ retardTxt(r) }}</div>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display: grid; gap: 18px; align-content: start">
                <div v-reveal class="card">
                    <div class="card-h"><h3>Derniers inscrits</h3><Link href="/admin/utilisateurs" class="small b see-all">Tous <Icon name="right" :size="15" /></Link></div>
                    <div class="list">
                        <div v-for="(p, i) in data.recents" :key="p.id" class="item rise" :style="{ '--i': i }">
                            <Avatar :photo="p.photo_url" :nom="p.name" :initiales="p.initiales" :size="42" zoom :off="!p.actif" :sous="p.email" />
                            <Link :href="`/admin/utilisateurs?q=${encodeURIComponent(p.email)}`" class="nm"><div class="b">{{ p.name }}</div><div class="small muted" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap">{{ p.service || p.email }}</div></Link>
                            <span class="chip" :class="p.role === 'demandeur' ? '' : p.role === 'gestionnaire' ? 'green' : 'purple'">{{ p.role === 'admin' ? 'Admin' : p.role === 'gestionnaire' ? 'Gestionnaire' : 'Demandeur' }}</span>
                        </div>
                    </div>
                </div>

                <div v-reveal class="card">
                    <div class="card-h"><h3>Règles en vigueur</h3><Link href="/admin/parametres" class="small b see-all">Modifier <Icon name="right" :size="15" /></Link></div>
                    <div class="mini-kv">
                        <Link href="/admin/parametres"><span>Réservations actives</span><b>{{ data.limite }} max</b></Link>
                        <Link href="/admin/parametres"><span>Durée d'un emprunt</span><b>{{ data.duree_max }} jour(s) max</b></Link>
                        <Link href="/admin/utilisateurs?role=demandeur"><span>Demandeurs</span><b>{{ data.utilisateurs.demandeur }}</b></Link>
                        <Link href="/admin/utilisateurs?role=gestionnaire"><span>Gestionnaires</span><b>{{ data.utilisateurs.gestionnaire }}</b></Link>
                        <Link href="/admin/utilisateurs?role=admin"><span>Administrateurs</span><b>{{ data.utilisateurs.admin }}</b></Link>
                        <Link href="/admin/utilisateurs?statut=inactif"><span>Comptes désactivés</span><b>{{ data.utilisateurs.inactifs }}</b></Link>
                    </div>
                </div>
            </div>
        </div>
    </template>
</template>
