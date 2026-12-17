// ADR-0021: liga e desliga o Web Push deste navegador, sem Alpine (script simples, para não depender do ciclo do Alpine).
// Só vai ao serviço de push do próprio navegador; a inscrição vai só para o EHDA.

function base64UrlToUint8Array(value) {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64);
    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function initPushOptIn(root) {
    const el = {
        unsupported: root.querySelector('[data-push-unsupported]'),
        denied: root.querySelector('[data-push-denied]'),
        error: root.querySelector('[data-push-error]'),
        actions: root.querySelector('[data-push-actions]'),
        enable: root.querySelector('[data-push-enable]'),
        disable: root.querySelector('[data-push-disable]'),
        test: root.querySelector('[data-push-test]'),
    };
    const state = { unsupported: false, denied: false, subscribed: false, busy: false, error: '' };

    function render() {
        el.unsupported.hidden = !state.unsupported;
        el.denied.hidden = !state.denied;
        el.error.hidden = !state.error;
        el.error.textContent = state.error;
        el.actions.hidden = state.unsupported;
        el.enable.hidden = state.subscribed;
        el.disable.hidden = !state.subscribed;
        el.enable.disabled = state.busy;
        el.disable.disabled = state.busy;
        el.test.hidden = !state.subscribed;
    }

    function fail(message, reason) {
        console.error('[avisos de sessão]', reason);
        state.error = message;
    }

    async function currentSubscription() {
        const registration = await navigator.serviceWorker.getRegistration('/sw.js');
        return registration ? registration.pushManager.getSubscription() : null;
    }

    async function enable() {
        state.error = '';
        const key = root.dataset.vapid;

        if (!key) {
            return fail(root.dataset.notConfigured, 'chave VAPID vazia na página');
        }

        if (Notification.permission === 'denied') {
            state.denied = true;
            state.error = root.dataset.clickAgain;
            return render();
        }

        state.busy = true;
        render();

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                state.denied = permission === 'denied';
                state.error = state.denied ? root.dataset.clickAgain : root.dataset.dismissed;
                return;
            }

            const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            await navigator.serviceWorker.ready;
            const subscription = (await registration.pushManager.getSubscription()) ?? await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: base64UrlToUint8Array(key),
            });

            const response = await fetch(root.dataset.storeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify(subscription.toJSON()),
            });

            if (!response.ok) {
                throw new Error(`store-failed ${response.status}`);
            }

            state.subscribed = true;
        } catch (e) {
            fail(root.dataset.error, e);
        } finally {
            state.busy = false;
            render();
        }
    }

    async function disable() {
        state.error = '';
        state.busy = true;
        render();

        try {
            const subscription = await currentSubscription();

            if (subscription) {
                await fetch(root.dataset.destroyUrl, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: JSON.stringify({ endpoint: subscription.endpoint }),
                });
                await subscription.unsubscribe();
            }

            state.subscribed = false;
        } catch (e) {
            fail(root.dataset.error, e);
        } finally {
            state.busy = false;
            render();
        }
    }

    el.enable.addEventListener('click', enable);
    el.disable.addEventListener('click', disable);

    // Estado real deste navegador: a conta pode ter inscrição em outro aparelho.
    state.unsupported = !('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window);
    state.denied = !state.unsupported && Notification.permission === 'denied';

    if (!state.unsupported) {
        currentSubscription()
            .then((subscription) => { state.subscribed = !!subscription; })
            .catch((e) => console.error('[avisos de sessão]', e))
            .finally(render);
    }

    root.hidden = false;
    render();
}

document.querySelectorAll('[data-push-optin]').forEach(initPushOptIn);
