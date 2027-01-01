// Padrões de UX para formulários de escrita (docs/modulos/UX-padroes-de-estado.md, 2.1, 2.6 e 2.7):
// 1) trava o envio duplo: um envio por vez, botões desabilitados e rótulo "Salvando…";
// 2) rascunho local em formulários de criação longos (sem senha e sem arquivo), restaurado
//    se a sessão expirar. O servidor continua decidindo tudo; aqui só se preserva o digitado;
// 3) envio sem recarregar a página (inline-submit.js): erros aparecem e a tela rola até o campo pendente.
//    Formulário com data-native mantém o envio normal.

import { buildBody, initInlineNavigation, sendInline } from './inline-submit.js';

const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
const SKIP_TYPES = ['password', 'file', 'hidden', 'submit', 'button', 'reset', 'image'];
const DRAFT_TTL_MS = 30 * 60 * 1000;
const SAFETY_UNLOCK_MS = 60 * 1000;
const PENDING_KEY = 'ehda:pending-draft';

export const isWriteForm = (form) => {
    const spoofed = form.querySelector?.('input[name="_method"]')?.value;
    return WRITE_METHODS.includes((spoofed || form.getAttribute?.('method') || 'GET').toUpperCase());
};

export const draftKey = (form) => `ehda:draft:${location.pathname}#${form.id || form.dataset.draft}`;

// Lê os campos que podem ser restaurados. Senha, arquivo e campos internos ficam de fora.
export const collectDraft = (form) => {
    const entries = [];
    for (const el of Array.from(form.elements)) {
        if (!el.name || SKIP_TYPES.includes(el.type) || el.name.startsWith('_') || /password/i.test(el.name)) {
            continue;
        }
        if (el.tagName === 'SELECT') {
            continue; // combos com busca são reconstruídos por JS; não restauramos seleção
        }
        if (el.type === 'checkbox' || el.type === 'radio') {
            entries.push({ n: el.name, v: el.value, c: Boolean(el.checked) });
        } else {
            entries.push({ n: el.name, v: el.value, c: null });
        }
    }
    return entries;
};

// Preenche só o que está vazio na página: o que o servidor reexibiu (old()) prevalece.
export const restoreDraft = (form, entries) => {
    let restored = 0;
    for (const { n, v, c } of entries) {
        for (const el of Array.from(form.elements)) {
            if (el.name !== n) {
                continue;
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (el.value === v && c !== null && el.checked !== c) {
                    el.checked = c;
                    restored++;
                }
            } else if (el.value === '' && v !== '') {
                el.value = v;
                restored++;
            }
        }
    }
    return restored;
};

const storage = {
    get(key) {
        try {
            return JSON.parse(sessionStorage.getItem(key) || 'null');
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            sessionStorage.setItem(key, JSON.stringify(value));
        } catch {
            // Armazenamento cheio ou bloqueado: o formulário continua funcionando sem rascunho.
        }
    },
    remove(key) {
        try {
            sessionStorage.removeItem(key);
        } catch {
            // Ignorado: nada foi gravado.
        }
    },
};

const busyLabel = () => document.querySelector('meta[name="busy-label"]')?.content || 'Salvando…';

const isSubmitControl = (el) => (el.tagName === 'INPUT'
    ? el.type === 'submit'
    : (el.getAttribute('type') || 'submit') === 'submit');

const lock = (form, submitter) => {
    form.querySelectorAll('button, input[type="submit"]').forEach((el) => {
        if (isSubmitControl(el)) {
            el.disabled = true;
        }
    });
    if (submitter && submitter.tagName === 'BUTTON' && submitter.dataset.label === undefined) {
        submitter.dataset.label = submitter.textContent;
        submitter.textContent = busyLabel();
    }
};

const unlock = (form) => {
    delete form.dataset.busy;
    form.removeAttribute('aria-busy');
    form.querySelectorAll('button, input[type="submit"]').forEach((el) => {
        if (isSubmitControl(el)) {
            el.disabled = false;
        }
        if (el.tagName === 'BUTTON' && el.dataset.label !== undefined) {
            el.textContent = el.dataset.label;
            delete el.dataset.label;
        }
    });
};

const showInlineError = (form) => {
    const notice = document.createElement('p');
    notice.className = 'alert alert-err mb-4';
    notice.setAttribute('role', 'alert');
    notice.textContent = document.querySelector('meta[name="inline-error"]')?.content || 'Não foi possível enviar. Tente de novo.';
    form.before(notice);
};

// Envio sem recarregar. Com sucesso, o rascunho do formulário é descartado. Com erro, ele fica.
const sendInlineForm = (form, submitter) => {
    const draft = form.dataset.draft ? draftKey(form) : null;
    const body = buildBody(form, submitter);
    setTimeout(() => lock(form, submitter), 0);
    sendInline(form, body)
        .then(({ errors }) => {
            if (!errors && draft) {
                storage.remove(draft);
            }
        })
        .catch(() => {
            unlock(form);
            showInlineError(form);
        });
};

const onSubmit = (event) => {
    const form = event.target;
    // defaultPrevented: confirmação cancelada ou envio por JS (cadastro rápido) já tratado.
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || !isWriteForm(form)) {
        return;
    }
    if (form.dataset.busy === '1') {
        event.preventDefault();
        return;
    }
    form.dataset.busy = '1';
    form.setAttribute('aria-busy', 'true');
    if (form.dataset.native === undefined) {
        event.preventDefault();
        sendInlineForm(form, event.submitter);
        return;
    }
    if (form.dataset.draft) {
        storage.set(PENDING_KEY, draftKey(form));
    }
    const submitter = event.submitter;
    // Desabilita depois do envio: o navegador já montou os dados (inclusive o botão que enviou).
    setTimeout(() => lock(form, submitter), 0);
    setTimeout(() => {
        if (form.dataset.busy === '1') {
            unlock(form);
        }
    }, SAFETY_UNLOCK_MS);
};

const onChange = (event) => {
    const form = event.target?.form;
    if (form instanceof HTMLFormElement && form.dataset.draft) {
        storage.set(draftKey(form), { t: Date.now(), e: collectDraft(form) });
    }
};

// Se a página de sucesso mostrou o aviso, o rascunho daquele formulário já cumpriu o papel.
const reconcilePending = () => {
    const key = storage.get(PENDING_KEY);
    if (key && document.querySelector('[data-flash="ok"]')) {
        storage.remove(key);
        storage.remove(PENDING_KEY);
    }
};

const restoreAll = () => {
    document.querySelectorAll('form[data-draft]').forEach((form) => {
        const stored = storage.get(draftKey(form));
        if (!stored || Date.now() - stored.t > DRAFT_TTL_MS || !Array.isArray(stored.e)) {
            return;
        }
        if (restoreDraft(form, stored.e) > 0 && form.dataset.draftNotice) {
            const notice = document.createElement('p');
            notice.className = 'alert alert-ok mb-4';
            notice.setAttribute('role', 'status');
            notice.textContent = form.dataset.draftNotice;
            form.before(notice);
        }
    });
};

// Filtro de lista (GET): enquanto a página nova chega, a tabela da lista (data-list) fica esmaecida
// com aria-busy. A troca da página remove o estado; o pageshow limpa se o usuário voltar pelo histórico.
// Linhas de esqueleto (placeholders com barras) no lugar das linhas da lista enquanto o filtro carrega.
// Recebe o documento para poder ser testado sem navegador.
export const buildSkeletonRows = (doc, columns, count = 5) => Array.from({ length: count }, () => {
    const row = doc.createElement('tr');
    row.setAttribute('aria-hidden', 'true');
    for (let i = 0; i < columns; i += 1) {
        const cell = doc.createElement('td');
        const bar = doc.createElement('span');
        bar.className = 'skeleton-bar';
        cell.appendChild(bar);
        row.appendChild(cell);
    }
    return row;
});

const skeletonSaved = new WeakMap();

const onListFilterSubmit = (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.method !== 'get') {
        return;
    }
    const table = document.querySelector('[data-list]');
    if (!table) {
        return;
    }
    table.setAttribute('aria-busy', 'true');
    const body = table.tBodies[0];
    if (body && !skeletonSaved.has(body)) {
        const columns = table.tHead?.rows[0]?.cells.length || 4;
        const saved = Array.from(body.childNodes);
        skeletonSaved.set(body, saved);
        body.replaceChildren(...buildSkeletonRows(document, columns));
    }
};

const clearListBusy = () => {
    document.querySelectorAll('[data-list][aria-busy="true"]').forEach((list) => {
        list.removeAttribute('aria-busy');
        const body = list.tBodies[0];
        const saved = body && skeletonSaved.get(body);
        if (saved) {
            body.replaceChildren(...saved);
            skeletonSaved.delete(body);
        }
    });
};

export const initFormGuards = () => {
    document.addEventListener('submit', onSubmit);
    document.addEventListener('submit', onListFilterSubmit);
    document.addEventListener('input', onChange);
    document.addEventListener('change', onChange);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            document.querySelectorAll('form[data-busy="1"]').forEach(unlock);
            clearListBusy();
        }
    });
    reconcilePending();
    restoreAll();
    initInlineNavigation();
};
