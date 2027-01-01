// Favoritos de licitações sem recarregar a página (pedido do Jef, 01/01/2027).
// O formulário é enviado por fetch; o servidor devolve só o trecho marcado com data-favorite-region
// (o painel da empresa ou o coração do cartão), e só esse trecho é trocado. A rolagem e a posição ficam.

const regionOf = (form) => form.closest('[data-favorite-region]');

const showError = (region) => {
    let message = region.querySelector('[data-favorite-error]');
    if (!message) {
        message = document.createElement('p');
        message.setAttribute('role', 'alert');
        message.setAttribute('data-favorite-error', '');
        message.className = 'alert alert-err mt-3';
        region.prepend(message);
    }
    message.textContent = region.dataset.favoriteError || 'Não foi possível salvar agora. Tente de novo.';
};

const send = async (form, submitter) => {
    const region = regionOf(form);
    // Monta o envio antes de desativar os botões: um botão desativado não entra como "submitter" (ex.: "Favoritar para todos").
    let body;
    try {
        body = new FormData(form, submitter || undefined);
    } catch {
        body = new FormData(form);
    }
    const buttons = Array.from(form.querySelectorAll('button'));
    buttons.forEach((button) => {
        button.disabled = true;
    });

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body,
            headers: { Accept: 'text/html', 'X-Partial': '1' },
            credentials: 'same-origin',
        });
        const fresh = response.ok
            ? new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-favorite-region]')
            : null;

        if (!fresh || !region) {
            throw new Error('unexpected-response');
        }

        region.replaceWith(fresh);
    } catch {
        buttons.forEach((button) => {
            button.disabled = false;
        });
        if (region) {
            showError(region);
        }
    }
};

export const initPublicNoticeFavorites = () => {
    // Marcar ou desmarcar um nome já salva: não precisa de botão.
    document.addEventListener('change', (event) => {
        const box = event.target instanceof HTMLInputElement ? event.target : null;
        const form = box?.form;
        if (box?.type === 'checkbox' && box.name === 'audience[]' && form?.hasAttribute('data-favorite-form')) {
            send(form, null);
        }
    });

    // Captura: roda antes do envio inline de forms.js, que trocaria o <body> inteiro pela resposta.
    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (form?.hasAttribute('data-favorite-form')) {
            event.preventDefault();
            send(form, event.submitter);
        }
    }, true);
};
