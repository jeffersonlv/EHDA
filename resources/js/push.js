// ADR-0021: liga e desliga o Web Push deste navegador. Nada aqui envia para serviço externo além do
// serviço de push do próprio navegador, escolhido pelo navegador, e a inscrição vai só para o EHDA.

function base64UrlToUint8Array(value) {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64);
    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

export function pushOptIn() {
    return {
        unsupported: false,
        subscribed: false,
        busy: false,
        denied: false,
        error: '',
        init() {
            this.unsupported = !('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window);
            this.denied = !this.unsupported && Notification.permission === 'denied';

            if (!this.unsupported) {
                // Estado real deste navegador: a conta pode ter inscrição em outro aparelho.
                navigator.serviceWorker.getRegistration('/sw.js')
                    .then((registration) => registration?.pushManager.getSubscription())
                    .then((subscription) => { this.subscribed = !!subscription; })
                    .catch(() => {});
            }

            // O bloco nasce escondido no HTML: só aparece quando este código roda de fato.
            this.$el.hidden = false;
        },
        async enable() {
            this.error = '';
            const key = this.$el.dataset.vapid;

            if (!key) {
                this.error = this.$el.dataset.notConfigured;
                return;
            }

            // Com a permissão já bloqueada, o navegador não mostra o pedido de novo: explica o que fazer.
            if (Notification.permission === 'denied') {
                this.denied = true;
                this.error = this.$el.dataset.clickAgain;
                return;
            }

            this.busy = true;
            try {
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    this.denied = permission === 'denied';
                    this.error = this.denied ? this.$el.dataset.clickAgain : this.$el.dataset.dismissed;
                    return;
                }

                const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
                await navigator.serviceWorker.ready;
                const existing = await registration.pushManager.getSubscription();
                const subscription = existing ?? await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: base64UrlToUint8Array(key),
                });

                const response = await fetch(this.$el.dataset.storeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: JSON.stringify(subscription.toJSON()),
                });

                if (!response.ok) {
                    throw new Error('store-failed');
                }

                this.subscribed = true;
            } catch (e) {
                console.error('Falha ao ativar o aviso de sessão', e);
                this.error = this.$el.dataset.error;
            } finally {
                this.busy = false;
            }
        },
        async disable() {
            this.error = '';
            this.busy = true;
            try {
                const registration = await navigator.serviceWorker.getRegistration('/sw.js');
                const subscription = await registration?.pushManager.getSubscription();

                if (subscription) {
                    await fetch(this.$el.dataset.destroyUrl, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                        body: JSON.stringify({ endpoint: subscription.endpoint }),
                    });
                    await subscription.unsubscribe();
                }

                this.subscribed = false;
            } catch (e) {
                this.error = this.$el.dataset.error;
            } finally {
                this.busy = false;
            }
        },
    };
}
