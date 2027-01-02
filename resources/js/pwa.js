// PWA instalável: registra o service worker em toda página para o navegador oferecer "Instalar app" (Android).
// O service worker não guarda nada em cache: páginas têm dados privados de cada empresa, então nada é servido offline.

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch((error) => {
            console.error('[PWA]', error);
        });
    });
}
