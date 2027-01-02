// ADR-0021: service worker do aviso de sessão. Só mostra a notificação e abre o edital ao clicar.
// PWA: o handler de fetch existe só para o navegador reconhecer o app como instalável; não há cache (dados privados).

self.addEventListener('fetch', () => {});
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = {};
    }

    event.waitUntil(self.registration.showNotification(data.title || 'EHDA', {
        body: data.body || '',
        icon: data.icon || '/apple-touch-icon.png',
        tag: data.tag,
        data: data.data || {},
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/';

    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        for (const client of list) {
            if ('focus' in client) {
                return client.navigate(url).then(() => client.focus());
            }
        }
        return self.clients.openWindow(url);
    }));
});
