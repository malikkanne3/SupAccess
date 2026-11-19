// Les dates arrivent du serveur au format « 2026-11-03 09:00:00 » (heure locale, sans fuseau).
export const parse = (s) => (s ? new Date(String(s).replace(' ', 'T')) : null);

export const fmtDate = (s) => (s ? parse(s).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');
export const fmtTime = (s) => (s ? parse(s).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : '');
export const fmtDT = (s) => (s ? `${fmtDate(s)} à ${fmtTime(s)}` : '—');
export const fmtRange = (a, b) => {
    const d1 = parse(a), d2 = parse(b);
    if (d1.toDateString() === d2.toDateString()) return `${fmtDate(a)}, de ${fmtTime(a)} à ${fmtTime(b)}`;
    return `Du ${fmtDT(a)} au ${fmtDT(b)}`;
};
export const toInput = (s) => (s ? String(s).slice(0, 16).replace(' ', 'T') : '');
export const pad = (n) => String(n).padStart(2, '0');
export const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
export const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
export const startOfWeek = (d) => { const x = new Date(d); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; };
export const depuis = (s) => {
    const min = Math.round((Date.now() - parse(s).getTime()) / 60000);
    if (min < 1) return "à l'instant";
    if (min < 60) return `il y a ${min} min`;
    if (min < 1440) return `il y a ${Math.round(min / 60)} h`;
    return `il y a ${Math.round(min / 1440)} j`;
};
export const ROLES = { demandeur: 'Demandeur', gestionnaire: 'Gestionnaire', admin: 'Administration' };

export const salutation = () => (new Date().getHours() >= 18 ? 'Bonsoir' : 'Bonjour');
export const jourDuMois = (s) => (s ? parse(s).getDate() : '');
export const moisCourt = (s) => (s ? parse(s).toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '') : '');
export const plur = (n, un, plusieurs) => `${n} ${n > 1 ? plusieurs : un}`;

/** Temps restant avant une date de fin : « 3 h 20 », « 2 jours »… */
export const restant = (fin) => {
    const min = Math.round((parse(fin).getTime() - Date.now()) / 60000);
    if (min <= 0) return 'terminée';
    if (min < 60) return `${min} min`;
    if (min < 1440) { const h = Math.floor(min / 60), m = min % 60; return m ? `${h} h ${pad(m)}` : `${h} h`; }
    const j = Math.round(min / 1440);
    return `${j} jour${j > 1 ? 's' : ''}`;
};

/** Délai avant un début : « dans 3 h », « demain », « dans 4 jours ». */
export const dans = (debut) => {
    const min = Math.round((parse(debut).getTime() - Date.now()) / 60000);
    if (min <= 0) return 'en cours';
    if (min < 60) return `dans ${min} min`;
    if (min < 1440) return `dans ${Math.round(min / 60)} h`;
    const j = Math.round(min / 1440);
    return j === 1 ? 'demain' : `dans ${j} jours`;
};

/** Solidité d'un mot de passe : 0 (vide) à 4. */
export const forceMotDePasse = (p) => {
    if (!p) return 0;
    let n = 0;
    if (p.length >= 8) n++;
    if (/[a-z]/.test(p) && /[A-Z]/.test(p)) n++;
    if (/\d/.test(p)) n++;
    if (/[^A-Za-z0-9]/.test(p) || p.length >= 12) n++;
    return Math.max(1, n);
};
export const LIBELLES_FORCE = ['', 'Faible', 'Moyen', 'Bon', 'Excellent'];

/** Texte sans accents ni majuscules : recherche tolérante côté navigateur. */
export const norm = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
