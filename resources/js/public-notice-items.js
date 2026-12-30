// Busca dos itens de uma licitação do PNCP sem recarregar a página (pedido do Jef, 30/12/2026).
// O clique só põe a licitação na fila do coletor: a API do PNCP é chamada pelo cron, nunca pela tela (ADR-0023, D10).
// Depois a seção se atualiza sozinha, a cada 15 s, por no máximo cinco minutos.

const POLL_MS = 15000;
const MAX_POLLS = 20;

const parseSection = (html) => new DOMParser().parseFromString(html, 'text/html').querySelector('[data-pn-items]');

const showError = (section) => {
    section.querySelector('[data-pn-items-error]')?.removeAttribute('hidden');
};

const hideError = (section) => {
    section.querySelector('[data-pn-items-error]')?.setAttribute('hidden', '');
};

// Troca a seção pela versão atual do servidor e segue atualizando enquanto a coleta estiver na fila.
const poll = (section, tries = 0) => {
    if (!section.hasAttribute('data-pn-items-poll') || tries >= MAX_POLLS) {
        return;
    }
    window.setTimeout(async () => {
        try {
            const response = await fetch(section.dataset.pnItemsUrl, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
            });
            const fresh = response.ok ? parseSection(await response.text()) : null;
            if (!fresh) {
                throw new Error('unexpected-response');
            }
            section.replaceWith(fresh);
            poll(fresh, tries + 1);
        } catch {
            poll(section, tries + 1);
        }
    }, POLL_MS);
};

const request = async (button) => {
    const form = button.form;
    const section = button.closest('[data-pn-items]');
    if (!form || !section) {
        return;
    }
    button.disabled = true;
    hideError(section);
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'text/html', 'X-Partial': '1' },
            credentials: 'same-origin',
        });
        const fresh = response.ok ? parseSection(await response.text()) : null;
        if (!fresh) {
            throw new Error('unexpected-response');
        }
        section.replaceWith(fresh);
        poll(fresh);
    } catch {
        button.disabled = false;
        showError(section);
    }
};

// Consulta a seção agora (botão "Atualizar agora"). Se ainda estiver na fila, volta a atualizar sozinha.
const refresh = async (button) => {
    const section = button.closest('[data-pn-items]');
    if (!section) {
        return;
    }
    button.disabled = true;
    try {
        const response = await fetch(section.dataset.pnItemsUrl, {
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
        });
        const fresh = response.ok ? parseSection(await response.text()) : null;
        if (!fresh) {
            throw new Error('unexpected-response');
        }
        section.replaceWith(fresh);
        poll(fresh);
    } catch {
        button.disabled = false;
        showError(section);
    }
};

// Contador "aguardando há mm:ss" a partir da hora em que o pedido entrou na fila (data-since, vinda do servidor).
const formatElapsed = (totalSeconds) => {
    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;
    const pad = (value) => String(value).padStart(2, '0');
    return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${pad(minutes)}:${pad(seconds)}`;
};

// Depois de 20 s na fila, aparece o botão "Reportar demora" (o relato guarda o tempo, para o admin ver a demora).
const REPORT_AFTER_SECONDS = 20;

const tickCounters = () => {
    const now = Date.now();
    document.querySelectorAll('[data-pn-items-elapsed][data-since]').forEach((counter) => {
        const since = Date.parse(counter.dataset.since);
        if (Number.isNaN(since)) {
            return;
        }
        const elapsed = Math.max(0, Math.floor((now - since) / 1000));
        counter.textContent = formatElapsed(elapsed);
        const section = counter.closest('[data-pn-items]');
        const reportForm = section?.querySelector('[data-pn-items-report-form]');
        if (reportForm && elapsed >= REPORT_AFTER_SECONDS) {
            reportForm.removeAttribute('hidden');
            reportForm.querySelector('[data-pn-items-elapsed-input]').value = String(elapsed);
        }
    });
};

// Envia o relato sem recarregar a página e confirma na própria seção.
const report = async (form) => {
    const section = form.closest('[data-pn-items]');
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
        });
        if (!response.ok) {
            throw new Error('unexpected-response');
        }
        form.setAttribute('hidden', '');
        section?.querySelector('[data-pn-items-reported]')?.removeAttribute('hidden');
    } catch {
        button.disabled = false;
        showError(section);
    }
};

export const initPublicNoticeItems = () => {
    tickCounters();
    window.setInterval(tickCounters, 1000);
    // Captura: roda antes do envio inline de forms.js, que trocaria a página por uma resposta HTML (este relato responde sem corpo).
    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (form?.hasAttribute('data-pn-items-report-form')) {
            event.preventDefault();
            report(form);
        }
    }, true);
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const button = target?.closest('[data-pn-items-request]');
        if (button) {
            event.preventDefault();
            request(button);
            return;
        }
        const refreshButton = target?.closest('[data-pn-items-refresh]');
        if (refreshButton) {
            event.preventDefault();
            refresh(refreshButton);
        }
    });
    document.querySelectorAll('[data-pn-items][data-pn-items-poll]').forEach((section) => poll(section));
};
