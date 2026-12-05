/**
 * Générateur de QR code sans dépendance : mode octets (UTF-8), correction d'erreur M, versions 1 à 10
 * (jusqu'à 213 caractères : largement assez pour une adresse). Renvoie une matrice de booléens (true = module sombre).
 */
const VERSIONS = {
    1: { ec: 10, blocs: [[1, 16]] }, 2: { ec: 16, blocs: [[1, 28]] }, 3: { ec: 26, blocs: [[1, 44]] },
    4: { ec: 18, blocs: [[2, 32]] }, 5: { ec: 24, blocs: [[2, 43]] }, 6: { ec: 16, blocs: [[4, 27]] },
    7: { ec: 18, blocs: [[4, 31]] }, 8: { ec: 22, blocs: [[2, 38], [2, 39]] }, 9: { ec: 22, blocs: [[3, 36], [2, 37]] },
    10: { ec: 26, blocs: [[4, 43], [1, 44]] },
};
const ALIGN = { 1: [], 2: [6, 18], 3: [6, 22], 4: [6, 26], 5: [6, 30], 6: [6, 34], 7: [6, 22, 38], 8: [6, 24, 42], 9: [6, 26, 46], 10: [6, 28, 50] };

// Corps de Galois GF(256), polynôme 0x11D
const EXP = new Array(512);
const LOG = new Array(256);
(() => {
    let x = 1;
    for (let i = 0; i < 255; i++) { EXP[i] = x; LOG[x] = i; x <<= 1; if (x & 0x100) x ^= 0x11d; }
    for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
})();
const mul = (a, b) => (a && b ? EXP[LOG[a] + LOG[b]] : 0);

function generateur(deg) {
    let g = [1];
    for (let i = 0; i < deg; i++) {
        const n = new Array(g.length + 1).fill(0);
        for (let j = 0; j < g.length; j++) { n[j] ^= g[j]; n[j + 1] ^= mul(g[j], EXP[i]); }
        g = n;
    }
    return g;
}

function motsCorrection(data, deg) {
    const g = generateur(deg);
    const reste = new Array(deg).fill(0);
    for (const d of data) {
        const f = d ^ reste[0];
        reste.shift();
        reste.push(0);
        if (f) for (let i = 0; i < deg; i++) reste[i] ^= mul(g[i + 1], f);
    }
    return reste;
}

const totalDonnees = (v) => VERSIONS[v].blocs.reduce((s, [n, k]) => s + n * k, 0);

function motsDeDonnees(octets, version) {
    const total = totalDonnees(version);
    const bits = [];
    const pousser = (v, n) => { for (let i = n - 1; i >= 0; i--) bits.push((v >> i) & 1); };
    pousser(0b0100, 4);
    pousser(octets.length, version < 10 ? 8 : 16);
    octets.forEach((o) => pousser(o, 8));
    pousser(0, Math.min(4, total * 8 - bits.length));
    while (bits.length % 8) bits.push(0);
    const mots = [];
    for (let i = 0; i < bits.length; i += 8) { let v = 0; for (let j = 0; j < 8; j++) v = (v << 1) | bits[i + j]; mots.push(v); }
    for (let p = 0; mots.length < total; p++) mots.push(p % 2 ? 0x11 : 0xec);
    return mots;
}

function entrelacer(version, data) {
    const info = VERSIONS[version];
    const blocs = [];
    let pos = 0;
    for (const [n, k] of info.blocs) {
        for (let i = 0; i < n; i++) { const d = data.slice(pos, pos + k); pos += k; blocs.push({ d, e: motsCorrection(d, info.ec) }); }
    }
    const sortie = [];
    const maxK = Math.max(...blocs.map((b) => b.d.length));
    for (let i = 0; i < maxK; i++) for (const b of blocs) if (i < b.d.length) sortie.push(b.d[i]);
    for (let i = 0; i < info.ec; i++) for (const b of blocs) sortie.push(b.e[i]);
    return sortie;
}

const bit = (v, i) => ((v >>> i) & 1) !== 0;

function nouvelleGrille(version) {
    const n = 17 + 4 * version;
    return { n, m: Array.from({ length: n }, () => new Array(n).fill(false)), f: Array.from({ length: n }, () => new Array(n).fill(false)) };
}
const poser = (q, x, y, v) => { q.m[y][x] = v; q.f[y][x] = true; };

function dessinerMotifs(q, version) {
    const n = q.n;
    for (const [cx, cy] of [[0, 0], [n - 7, 0], [0, n - 7]]) {
        for (let dy = -1; dy <= 7; dy++) {
            for (let dx = -1; dx <= 7; dx++) {
                const x = cx + dx; const y = cy + dy;
                if (x < 0 || y < 0 || x >= n || y >= n) continue;
                const dedans = dx >= 0 && dx <= 6 && dy >= 0 && dy <= 6;
                poser(q, x, y, dedans && (dx === 0 || dx === 6 || dy === 0 || dy === 6 || (dx >= 2 && dx <= 4 && dy >= 2 && dy <= 4)));
            }
        }
    }
    for (let i = 8; i < n - 8; i++) { poser(q, i, 6, i % 2 === 0); poser(q, 6, i, i % 2 === 0); }
    const c = ALIGN[version];
    const dernier = c[c.length - 1];
    for (const cy of c) {
        for (const cx of c) {
            if ((cx === 6 && cy === 6) || (cx === 6 && cy === dernier) || (cx === dernier && cy === 6)) continue;
            for (let dy = -2; dy <= 2; dy++) for (let dx = -2; dx <= 2; dx++) poser(q, cx + dx, cy + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1);
        }
    }
    dessinerFormat(q, 0);   // réserve les zones (réécrites pour chaque masque)
    if (version >= 7) {
        let rem = version;
        for (let i = 0; i < 12; i++) rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25);
        const bits = (version << 12) | rem;
        for (let i = 0; i < 18; i++) {
            const a = n - 11 + (i % 3); const b = Math.floor(i / 3);
            poser(q, a, b, bit(bits, i));
            poser(q, b, a, bit(bits, i));
        }
    }
}

function dessinerFormat(q, masque) {
    const n = q.n;
    const donnees = masque; // niveau de correction M = 00
    let rem = donnees;
    for (let i = 0; i < 10; i++) rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
    const bits = ((donnees << 10) | rem) ^ 0x5412;
    for (let i = 0; i <= 5; i++) poser(q, 8, i, bit(bits, i));
    poser(q, 8, 7, bit(bits, 6));
    poser(q, 8, 8, bit(bits, 7));
    poser(q, 7, 8, bit(bits, 8));
    for (let i = 9; i < 15; i++) poser(q, 14 - i, 8, bit(bits, i));
    for (let i = 0; i < 8; i++) poser(q, n - 1 - i, 8, bit(bits, i));
    for (let i = 8; i < 15; i++) poser(q, 8, n - 15 + i, bit(bits, i));
    poser(q, 8, n - 8, true);
}

function placerDonnees(q, mots) {
    const n = q.n;
    let i = 0;
    for (let droite = n - 1; droite >= 1; droite -= 2) {
        if (droite === 6) droite = 5;
        for (let vert = 0; vert < n; vert++) {
            for (let j = 0; j < 2; j++) {
                const x = droite - j;
                const montant = ((droite + 1) & 2) === 0;
                const y = montant ? n - 1 - vert : vert;
                if (!q.f[y][x] && i < mots.length * 8) { q.m[y][x] = bit(mots[i >>> 3], 7 - (i & 7)); i++; }
            }
        }
    }
}

const MASQUES = [
    (x, y) => (x + y) % 2 === 0,
    (x, y) => y % 2 === 0,
    (x, y) => x % 3 === 0,
    (x, y) => (x + y) % 3 === 0,
    (x, y) => (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0,
    (x, y) => ((x * y) % 2) + ((x * y) % 3) === 0,
    (x, y) => (((x * y) % 2) + ((x * y) % 3)) % 2 === 0,
    (x, y) => (((x + y) % 2) + ((x * y) % 3)) % 2 === 0,
];

function appliquerMasque(q, masque) {
    for (let y = 0; y < q.n; y++) for (let x = 0; x < q.n; x++) if (!q.f[y][x] && MASQUES[masque](x, y)) q.m[y][x] = !q.m[y][x];
}

function penalite(m) {
    const n = m.length;
    let score = 0;
    const lignes = [m, Array.from({ length: n }, (_, x) => m.map((l) => l[x]))];
    for (const L of lignes) {
        for (const ligne of L) {
            let run = 1;
            for (let i = 1; i < n; i++) {
                if (ligne[i] === ligne[i - 1]) { run++; if (run === 5) score += 3; else if (run > 5) score++; } else run = 1;
            }
            const s = ligne.map((v) => (v ? '1' : '0')).join('');
            for (const motif of ['10111010000', '00001011101']) { let p = s.indexOf(motif); while (p !== -1) { score += 40; p = s.indexOf(motif, p + 1); } }
        }
    }
    for (let y = 0; y < n - 1; y++) for (let x = 0; x < n - 1; x++) if (m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) score += 3;
    const sombres = m.reduce((s, l) => s + l.filter(Boolean).length, 0);
    score += Math.floor(Math.abs((sombres * 20) / (n * n) - 10)) * 10;   // équilibre clair / sombre

    return score;
}

export function qrMatrix(texte) {
    const octets = Array.from(new TextEncoder().encode(String(texte)));
    let version = 1;
    while (version <= 10 && 4 + (version < 10 ? 8 : 16) + octets.length * 8 > totalDonnees(version) * 8) version++;
    if (version > 10) throw new Error('Texte trop long pour le QR code (213 caractères maximum).');

    const mots = entrelacer(version, motsDeDonnees(octets, version));
    let meilleure = null;
    let meilleurScore = Infinity;
    for (let masque = 0; masque < 8; masque++) {
        const q = nouvelleGrille(version);
        dessinerMotifs(q, version);
        placerDonnees(q, mots);
        appliquerMasque(q, masque);
        dessinerFormat(q, masque);
        const s = penalite(q.m);
        if (s < meilleurScore) { meilleurScore = s; meilleure = q.m; }
    }

    return meilleure;
}
