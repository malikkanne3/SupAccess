// Notifications push : abonnement de cet appareil (service worker /sw.js + API Push du navigateur).
const cookie = (nom) => decodeURIComponent(((document.cookie.split('; ').find((c) => c.startsWith(nom + '=')) || '').split('=').slice(1).join('=')));

async function api(url, corps) {
    const r = await fetch(url, {
        method: corps === undefined ? 'GET' : 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') },
        body: corps === undefined ? undefined : JSON.stringify(corps),
    });
    if (!r.ok) throw new Error('http-' + r.status);
    return r.json();
}

const cleVersOctets = (b64) => {
    const brut = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(brut, (c) => c.charCodeAt(0));
};

export const pushSupporte = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

/** 'non-supporte' | 'non-configure' | 'bloque' | 'inactif' | 'actif' */
export async function etatPush() {
    if (!pushSupporte()) return 'non-supporte';
    try {
        if (!(await api('/push/cle')).cle) return 'non-configure';
    } catch (e) {
        return 'non-configure';
    }
    if (Notification.permission === 'denied') return 'bloque';
    const reg = await navigator.serviceWorker.getRegistration();
    const abonnement = reg ? await reg.pushManager.getSubscription() : null;
    return abonnement ? 'actif' : 'inactif';
}

export async function activerPush() {
    const { cle } = await api('/push/cle');
    if (!cle) throw new Error('non-configure');
    if ((await Notification.requestPermission()) !== 'granted') throw new Error('refuse');
    await navigator.serviceWorker.register('/sw.js');
    const reg = await navigator.serviceWorker.ready;
    const abonnement = (await reg.pushManager.getSubscription())
        || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cleVersOctets(cle) }));
    await api('/push/abonner', abonnement.toJSON());
}

export async function desactiverPush() {
    const reg = await navigator.serviceWorker.getRegistration();
    const abonnement = reg ? await reg.pushManager.getSubscription() : null;
    if (abonnement) {
        await api('/push/desabonner', { endpoint: abonnement.endpoint });
        await abonnement.unsubscribe();
    }
}

export const testerPush = () => api('/push/test', {});
