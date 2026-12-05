/* Service worker SupAccess : affiche les notifications push, même quand l'application n'est pas ouverte. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let d = {};
    try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
    event.waitUntil(self.registration.showNotification(d.title || 'SupAccess', {
        body: d.body || '',
        icon: '/brand/apple-touch-icon.png',
        badge: '/brand/badge-notification.png',   // silhouette blanche sur fond transparent : Android n'affiche que la forme dans la barre d'état
        data: { url: d.url || '/notifications' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((fenetres) => {
        for (const f of fenetres) { if (f.url === url && 'focus' in f) return f.focus(); }
        for (const f of fenetres) { if ('navigate' in f && 'focus' in f) return f.navigate(url).then((c) => c && c.focus()); }
        return self.clients.openWindow(url);
    }));
});
