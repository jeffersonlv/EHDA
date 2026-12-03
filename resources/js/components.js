import { awardedTotal, calculateTyped, explain, formatMilli, freightPerUnit, formatMoney, formatPercent, parseMoney, parsePercent, parseQuantity } from './pricing.js';

// Componentes Alpine do EHDA. Build CSP (@alpinejs/csp): sem eval/new Function, então
// toda a lógica fica aqui e o HTML só referencia propriedades e métodos.
// Exportados como fábricas para os testes de contrato (tests/js/app-contract.test.js).

// Mostrar/ocultar senha. Rótulos vêm de data-show / data-hide (traduzidos no Blade).
export const passwordToggle = () => ({
    show: false,
    toggle() {
        this.show = !this.show;
    },
    get inputType() {
        return this.show ? 'text' : 'password';
    },
    get label() {
        return this.show ? this.$root.dataset.hide : this.$root.dataset.show;
    },
    get pressed() {
        return this.show ? 'true' : 'false';
    },
});

// Confirmação antes de enviar formulários destrutivos (texto em data-confirm).
export const confirmSubmit = () => ({
    ask(event) {
        if (!window.confirm(this.$root.dataset.confirm)) {
            event.preventDefault();
        }
    },
});

// Gaveta de navegação (celular/tablet): abre pelo botão da barra superior ou pelo
// "Menu" da navegação inferior; fecha no Esc, no botão fechar e no fundo; devolve o foco.
export const navDrawer = () => ({
    open: false,
    opener: null,
    toggle() {
        if (this.open) {
            this.close();
        } else {
            this.show();
        }
    },
    show() {
        this.opener = typeof document !== 'undefined' ? document.activeElement : null;
        this.open = true;
        this.$nextTick(() => this.$refs.drawerClose?.focus());
    },
    close() {
        if (!this.open) {
            return;
        }
        this.open = false;
        const opener = this.opener;
        this.opener = null;
        this.$nextTick(() => opener?.focus?.());
    },
    get closed() {
        return !this.open;
    },
    get expanded() {
        return this.open ? 'true' : 'false';
    },
});

// Menu da conta na barra superior (desktop): nome, perfil e "Sair".
export const userMenu = () => ({
    open: false,
    toggle() {
        this.open = !this.open;
    },
    close() {
        if (this.open) {
            this.open = false;
            this.$refs.trigger?.focus();
        }
    },
    get closed() {
        return !this.open;
    },
    get expanded() {
        return this.open ? 'true' : 'false';
    },
});

// Vínculos N:M (produto ↔ fornecedor): itens com input hidden + botão remover, e um
// <select> com botão "Vincular" que clona o <template x-ref="template"> com os dados
// da opção (data-name, data-segment, data-type). Tudo por DOM, sem expressões inline (CSP).
export const linkPicker = () => ({
    count: 0,
    init() {
        this.refresh();
    },
    add() {
        const select = this.$refs.select;
        const option = select?.selectedOptions?.[0];
        if (!option || !option.value) {
            return;
        }
        const fragment = this.$refs.template.content.cloneNode(true);
        const item = fragment.firstElementChild;
        item.dataset.uuid = option.value;
        item.querySelectorAll('[data-field]').forEach((el) => {
            el.textContent = option.dataset[el.dataset.field] ?? '';
        });
        item.querySelectorAll('input[type="hidden"]').forEach((input) => {
            input.value = option.value;
        });
        item.querySelectorAll('[data-remove-label]').forEach((el) => {
            el.setAttribute('aria-label', el.dataset.removeLabel.replace(':name', option.dataset.name ?? ''));
        });
        this.$refs.list.appendChild(item);
        option.disabled = true;
        select.value = '';
        this.refresh();
    },
    remove(event) {
        const item = event.target.closest('[data-item]');
        if (!item) {
            return;
        }
        const uuid = item.dataset.uuid;
        item.remove();
        const option = this.$refs.select?.querySelector(`option[value="${uuid}"]`);
        if (option) {
            option.disabled = false;
        }
        this.refresh();
    },
    refresh() {
        this.count = this.$refs.list ? this.$refs.list.querySelectorAll('[data-item]').length : 0;
    },
    get empty() {
        return this.count === 0;
    },
    get filled() {
        return this.count > 0;
    },
});

// Contatos do fornecedor (ADR-0005): adicionar/remover linhas a partir de um <template>
// (nomes com __INDEX__) e manter sempre um rádio "principal" marcado quando houver contatos.
export const contactList = () => ({
    count: 0,
    next: 0,
    init() {
        this.count = this.rows().length;
        this.next = Number(this.$root.dataset.next ?? this.count);
    },
    rows() {
        return Array.from(this.$refs.list.querySelectorAll('[data-contact]'));
    },
    add() {
        const index = String(this.next++);
        const fragment = this.$refs.template.content.cloneNode(true);
        fragment.querySelectorAll('[name], [id], [for], [value], [aria-describedby]').forEach((el) => {
            ['name', 'id', 'for', 'value', 'aria-describedby'].forEach((attr) => {
                const value = el.getAttribute(attr);
                if (value && value.includes('__INDEX__')) {
                    el.setAttribute(attr, value.replaceAll('__INDEX__', index));
                }
            });
        });
        this.$refs.list.appendChild(fragment);
        this.count = this.rows().length;
        if (this.count === 1) {
            this.ensurePrimary();
        }
        const rows = this.rows();
        rows[rows.length - 1]?.querySelector('input[type="text"]')?.focus();
    },
    remove(event) {
        const row = event.target.closest('[data-contact]');
        if (!row) {
            return;
        }
        row.remove();
        this.count = this.rows().length;
        this.ensurePrimary();
    },
    ensurePrimary() {
        const radios = Array.from(this.$refs.list.querySelectorAll('input[type="radio"]'));
        if (radios.length > 0 && !radios.some((radio) => radio.checked)) {
            radios[0].checked = true;
        }
    },
    get empty() {
        return this.count === 0;
    },
});

// Itens do edital (M2): adicionar/remover linhas a partir de um <template> (nomes com
// __INDEX__), numerar o novo item como o maior nº + 1 e preencher a unidade com a do
// produto escolhido (data-unit da opção) quando o campo estiver vazio ou ainda tiver a
// unidade preenchida automaticamente. Itens travados (resultado informado) não têm "remover".
export const tenderItems = () => ({
    count: 0,
    next: 0,
    init() {
        this.count = this.rows().length;
        this.next = Number(this.$root.dataset.next ?? this.count);
    },
    rows() {
        return Array.from(this.$refs.list.querySelectorAll('[data-item]'));
    },
    nextNumber() {
        const numbers = this.rows()
            .map((row) => Number(row.querySelector('[data-number]')?.value ?? 0))
            .filter((n) => Number.isFinite(n));
        return numbers.length === 0 ? 1 : Math.max(...numbers) + 1;
    },
    add() {
        const index = String(this.next++);
        const number = this.nextNumber();
        const fragment = this.$refs.template.content.cloneNode(true);
        fragment.querySelectorAll('[name], [id], [for], [aria-describedby]').forEach((el) => {
            ['name', 'id', 'for', 'aria-describedby'].forEach((attr) => {
                const value = el.getAttribute(attr);
                if (value && value.includes('__INDEX__')) {
                    el.setAttribute(attr, value.replaceAll('__INDEX__', index));
                }
            });
        });
        const numberInput = fragment.querySelector('[data-number]');
        if (numberInput) {
            numberInput.value = String(number);
        }
        this.$refs.list.appendChild(fragment);
        this.count = this.rows().length;
        const rows = this.rows();
        const last = rows[rows.length - 1];
        (last?.querySelector('[data-product-input]:not([hidden])') ?? last?.querySelector('select'))?.focus();
    },
    remove(event) {
        const row = event.target.closest('[data-item]');
        if (!row || row.dataset.locked === '1') {
            return;
        }
        row.remove();
        this.count = this.rows().length;
    },
    fillUnit(event) {
        const select = event.target;
        const row = select.closest('[data-item]');
        const unit = row?.querySelector('[data-unit-input]');
        const option = select.selectedOptions?.[0];
        if (!unit || !option) {
            return;
        }
        const productUnit = option.dataset.unit ?? '';
        if (unit.value === '' || unit.value === unit.dataset.auto) {
            unit.value = productUnit;
            unit.dataset.auto = productUnit;
        }
    },
    get empty() {
        return this.count === 0;
    },
    get filled() {
        return this.count > 0;
    },
});

// Aviso de sessão no passado (P1 do diretor): compara a data/hora digitadas com "agora" no
// fuso da empresa (data-now = "AAAA-MM-DDTHH:MM", data-saved = valor salvo na edição) e
// mostra o aviso com a confirmação. Só apresentação: o servidor exige a confirmação.
export const sessionWarning = () => ({
    past: false,
    init() {
        this.check();
    },
    check() {
        const date = this.$refs.date?.value ?? '';
        const time = this.$refs.time?.value ?? '';
        if (date === '' || time === '') {
            this.past = false;
            return;
        }
        const value = `${date}T${time}`;
        const saved = this.$root.dataset.saved ?? '';
        this.past = value <= (this.$root.dataset.now ?? '') && value !== saved;
    },
    get future() {
        return !this.past;
    },
});

// Busca de produto no item do edital (A01). O <select> nativo continua no HTML (sem JS ele
// funciona); com JS ele fica oculto e um campo com lista (combobox ARIA) filtra as mesmas
// opções por nome, tipo e segmento (sem acento/caixa). O <select> segue sendo o valor enviado.
let pickerSeq = 0;
const fold = (text) => String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();

export const productPicker = () => ({
    isOpen: false,
    active: -1,
    results: [],
    more: 0,
    uid: '',
    init() {
        const { pickSelect: select, pickInput: input, pickSearch: wrap, pickList: list } = this.$refs;
        if (!select || !input || !wrap || !list) {
            return;
        }
        this.uid = `product-picker-${++pickerSeq}`;
        input.id = `${this.uid}-input`;
        list.id = `${this.uid}-list`;
        input.setAttribute('aria-controls', list.id);
        const label = this.$root.querySelector(`label[for="${select.id}"]`);
        if (label) {
            label.htmlFor = input.id;
        }
        input.required = select.required;
        input.disabled = select.disabled;
        wrap.classList.remove('hidden');
        select.classList.add('hidden');
        select.addEventListener('change', () => this.sync());
        this.sync();
    },
    options() {
        return Array.from(this.$refs.pickSelect?.options ?? []).filter((option) => option.value !== '');
    },
    selectedLabel() {
        const option = this.$refs.pickSelect?.selectedOptions?.[0];
        return option && option.value !== '' ? (option.dataset.name ?? option.textContent.trim()) : '';
    },
    sync() {
        if (this.$refs.pickInput) {
            this.$refs.pickInput.value = this.selectedLabel();
        }
    },
    search(term) {
        const needle = fold(term);
        const label = this.selectedLabel();
        // Campo igual ao produto escolhido (ao abrir/focar): lista tudo, não só o escolhido.
        const all = needle === '' || (label !== '' && fold(label) === needle);
        const found = this.options().filter((option) => all || fold(`${option.dataset.name ?? option.textContent} ${option.dataset.type ?? ''} ${option.dataset.segment ?? ''}`).includes(needle));
        // REV10-12: a lista mostra 100; o resto vira um aviso "refine a busca".
        this.more = Math.max(0, found.length - 100);
        return found.slice(0, 100);
    },
    render() {
        const list = this.$refs.pickList;
        list.replaceChildren();
        if (this.results.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'px-3 py-2 text-sm text-ink-muted';
            empty.textContent = this.$root.dataset.emptyLabel ?? '';
            list.appendChild(empty);
            return;
        }
        this.results.forEach((option, index) => {
            const item = document.createElement('li');
            item.id = `${this.uid}-opt-${index}`;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', index === this.active ? 'true' : 'false');
            item.className = index === this.active ? 'cursor-pointer bg-brand-50 px-3 py-2 text-sm' : 'cursor-pointer px-3 py-2 text-sm hover:bg-surface-alt';
            const name = document.createElement('span');
            name.className = 'block font-medium';
            name.textContent = option.dataset.name ?? option.textContent;
            const meta = document.createElement('span');
            meta.className = 'block text-xs text-ink-muted';
            meta.textContent = [option.dataset.type, option.dataset.segment].filter(Boolean).join(' · ');
            item.append(name, meta);
            // mousedown (não click): escolhe antes de o campo perder o foco.
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                this.choose(index);
            });
            this.$refs.pickList.appendChild(item);
        });
        if (this.more > 0) {
            const note = document.createElement('li');
            note.setAttribute('role', 'presentation');
            note.className = 'px-3 py-2 text-xs text-ink-muted';
            note.textContent = (this.$root.dataset.moreLabel ?? '').replace(':count', String(this.more));
            list.appendChild(note);
        }
    },
    openList(term) {
        this.results = this.search(term);
        const current = this.results.findIndex((option) => option.value === this.$refs.pickSelect.value);
        this.active = this.results.length === 0 ? -1 : Math.max(current, 0);
        this.isOpen = true;
        this.render();
        this.$refs.pickList.querySelector('[aria-selected="true"]')?.scrollIntoView?.({ block: 'nearest' });
    },
    show(event) {
        event.target.select?.();
        this.openList(event.target.value);
    },
    typed(event) {
        this.openList(event.target.value);
        this.active = this.results.length === 0 ? -1 : 0;
        this.render();
    },
    move(step) {
        if (!this.isOpen) {
            this.openList(this.$refs.pickInput.value);
            return;
        }
        if (this.results.length === 0) {
            return;
        }
        this.active = (this.active + step + this.results.length) % this.results.length;
        this.render();
        this.$refs.pickList.querySelector('[aria-selected="true"]')?.scrollIntoView?.({ block: 'nearest' });
    },
    keydown(event) {
        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                this.move(1);
                break;
            case 'ArrowUp':
                event.preventDefault();
                this.move(-1);
                break;
            case 'Enter':
                if (this.isOpen) {
                    event.preventDefault();
                    if (this.active >= 0) {
                        this.choose(this.active);
                    }
                }
                break;
            case 'Escape':
                if (this.isOpen) {
                    event.preventDefault();
                    event.stopPropagation();
                    this.closeList();
                    this.sync();
                }
                break;
            default:
        }
    },
    choose(index) {
        const option = this.results[index];
        if (!option) {
            return;
        }
        const select = this.$refs.pickSelect;
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        this.closeList();
    },
    leave() {
        this.closeList();
        const input = this.$refs.pickInput;
        if (input.value.trim() === '' && this.$refs.pickSelect.value !== '') {
            // Campo limpo = sem produto (o servidor exige escolher).
            this.$refs.pickSelect.value = '';
            this.$refs.pickSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
        this.sync();
    },
    closeList() {
        this.isOpen = false;
        this.active = -1;
    },
    get closed() {
        return !this.isOpen;
    },
    get expanded() {
        return this.isOpen ? 'true' : 'false';
    },
    get activeId() {
        return this.isOpen && this.active >= 0 ? `${this.uid}-opt-${this.active}` : '';
    },
});

// Cadastro rápido no formulário do edital (A01): modais (<dialog>) de órgão e de produto
// (este com segmento na hora). Enviam por fetch (JSON) às rotas normais, que reaproveitam
// Form Request, policy e auditoria; ao salvar, a opção nova entra nos <select> e já vem
// escolhida, sem recarregar a página (o que foi digitado no edital fica).
const quickHeaders = (form) => ({
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]')?.value ?? document.querySelector('meta[name="csrf-token"]')?.content ?? '',
});

const quickPost = async (form, url, data) => {
    try {
        const response = await fetch(url, { method: 'POST', headers: quickHeaders(form), body: data, credentials: 'same-origin' });
        const body = await response.json().catch(() => ({}));
        return { ok: response.ok, status: response.status, body };
    } catch {
        return { ok: false, status: 0, body: {} };
    }
};

const addOption = (select, value, label, dataset = {}) => {
    if (!select || Array.from(select.options).some((option) => option.value === value)) {
        return;
    }
    const option = document.createElement('option');
    option.value = value;
    option.textContent = label;
    Object.entries(dataset).forEach(([key, val]) => {
        option.dataset[key] = val ?? '';
    });
    select.appendChild(option);
};

export const quickCreate = () => ({
    row: null,
    segmentOpen: false,
    busy: false,
    // REV10-08: um envio por vez; os botões do formulário ficam desabilitados enquanto a requisição roda.
    async lock(form, send) {
        if (this.busy) {
            return null;
        }
        this.busy = true;
        const buttons = Array.from(form.querySelectorAll('button'));
        buttons.forEach((button) => {
            button.disabled = true;
        });
        try {
            return await send();
        } finally {
            buttons.forEach((button) => {
                button.disabled = false;
            });
            this.busy = false;
        }
    },
    clearErrors(form) {
        form.querySelectorAll('[data-error-for], [data-error-general], [data-segment-error]').forEach((el) => {
            el.hidden = true;
            el.textContent = '';
        });
        form.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    },
    showErrors(form, result) {
        const errors = result.status === 422 ? (result.body.errors ?? {}) : {};
        let shown = false;
        Object.entries(errors).forEach(([field, messages]) => {
            const target = form.querySelector(`[data-error-for="${field}"]`);
            if (target) {
                target.textContent = messages[0];
                target.hidden = false;
                form.querySelector(`[name="${field}"]`)?.setAttribute('aria-invalid', 'true');
                shown = true;
            }
        });
        if (!shown) {
            const general = form.querySelector('[data-error-general]');
            if (general) {
                general.textContent = result.status === 422 ? (result.body.message ?? '') : (this.$root.dataset.failed ?? '');
                general.hidden = false;
            }
        }
        form.querySelector('[aria-invalid="true"]')?.focus();
    },
    openDialog(dialog) {
        const form = dialog?.querySelector('form');
        if (!dialog || !form) {
            return;
        }
        form.reset();
        this.clearErrors(form);
        this.segmentOpen = false;
        const box = dialog.querySelector('#quick-segment-box');
        if (box) {
            box.hidden = true;
        }
        dialog.showModal?.();
        form.querySelector('input[type="text"]')?.focus();
    },
    openBody(event) {
        event.preventDefault();
        this.openDialog(this.$refs.bodyDialog);
    },
    openProduct(event) {
        event.preventDefault();
        this.row = event.target.closest('[data-item]');
        this.openDialog(this.$refs.productDialog);
    },
    close(event) {
        event.target.closest('dialog')?.close();
    },
    cancelled() {
        this.segmentOpen = false;
    },
    async submitBody(event) {
        const form = event.target;
        this.clearErrors(form);
        const result = await this.lock(form, () => quickPost(form, form.action, new FormData(form)));
        if (!result) {
            return;
        }
        if (!result.ok) {
            this.showErrors(form, result);
            return;
        }
        const select = document.getElementById('public_body');
        addOption(select, result.body.uuid, result.body.name);
        if (select) {
            select.value = result.body.uuid;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        form.closest('dialog').close();
        select?.focus();
    },
    async submitProduct(event) {
        const form = event.target;
        this.clearErrors(form);
        const result = await this.lock(form, () => quickPost(form, form.action, new FormData(form)));
        if (!result) {
            return;
        }
        if (!result.ok) {
            this.showErrors(form, result);
            return;
        }
        const product = result.body;
        const dataset = { unit: product.unit, name: product.name, type: product.type_label, segment: product.segment };
        const label = `${product.name} · ${product.type_label}`;
        // A opção entra em todos os itens, inclusive no modelo das linhas novas.
        const selects = Array.from(this.$root.querySelectorAll('select[data-product-select]'));
        this.$root.querySelectorAll('template').forEach((template) => {
            selects.push(...template.content.querySelectorAll('select[data-product-select]'));
        });
        selects.forEach((select) => addOption(select, product.uuid, label, dataset));
        const target = this.row?.querySelector('select[data-product-select]');
        if (target) {
            target.value = product.uuid;
            target.dispatchEvent(new Event('change', { bubbles: true }));
        }
        form.closest('dialog').close();
        (this.row?.querySelector('[data-product-input]:not([hidden])') ?? target)?.focus();
    },
    toggleSegment() {
        this.segmentOpen = !this.segmentOpen;
        this.$refs.segmentBox.hidden = !this.segmentOpen;
        if (this.segmentOpen) {
            this.$refs.segmentName.focus();
        }
    },
    async createSegment(event) {
        const form = event.target.closest('form');
        const input = this.$refs.segmentName;
        const error = form.querySelector('[data-segment-error]');
        error.hidden = true;
        const data = new FormData();
        data.append('name', input.value);
        data.append('_token', form.querySelector('input[name="_token"]')?.value ?? '');
        const result = await this.lock(form, () => quickPost(form, form.dataset.segmentUrl, data));
        if (!result) {
            return;
        }
        if (!result.ok) {
            error.textContent = result.status === 422 ? ((result.body.errors?.name ?? [])[0] ?? result.body.message ?? '') : (this.$root.dataset.failed ?? '');
            error.hidden = false;
            input.focus();
            return;
        }
        const select = form.querySelector('[data-segment-select]');
        addOption(select, result.body.uuid, result.body.name);
        select.value = result.body.uuid;
        input.value = '';
        this.segmentOpen = false;
        this.$refs.segmentBox.hidden = true;
        select.focus();
    },
    get segmentExpanded() {
        return this.segmentOpen ? 'true' : 'false';
    },
});

// Gaveta "Anexar documentos gerais" (<dialog>): abre/fecha, busca local pelo texto de
// cada item (data-search) e conta os selecionados para o botão "Vincular N documentos"
// (rótulos em data-label-none / data-label-one / data-label-count com ":count").
export const documentPicker = () => ({
    selected: 0,
    term: '',
    open() {
        this.$refs.dialog?.showModal?.();
        this.$nextTick(() => this.$refs.search?.focus());
    },
    close() {
        this.$refs.dialog?.close?.();
    },
    filter() {
        const term = (this.$refs.search?.value ?? '').trim().toLocaleLowerCase('pt-BR');
        this.term = term;
        let visible = 0;
        this.items().forEach((item) => {
            const match = term === '' || (item.dataset.search ?? '').toLocaleLowerCase('pt-BR').includes(term);
            item.hidden = !match;
            visible += match ? 1 : 0;
        });
        if (this.$refs.none) {
            this.$refs.none.hidden = visible > 0;
        }
    },
    items() {
        return Array.from(this.$refs.list?.querySelectorAll('[data-option]') ?? []);
    },
    count() {
        this.selected = this.items().filter((item) => item.querySelector('input[type="checkbox"]')?.checked).length;
    },
    get submitLabel() {
        const dataset = this.$root.dataset;
        if (this.selected === 0) {
            return dataset.labelNone;
        }
        return this.selected === 1 ? (dataset.labelOne ?? dataset.labelNone) : (dataset.labelCount ?? '').replace(':count', String(this.selected));
    },
    get nothingSelected() {
        return this.selected === 0;
    },
});

// Envia o formulário GET ao mudar o campo (ex.: "Carregar fornecedores" ao trocar o produto).
// Sem JS o botão do formulário faz o mesmo.
export const autoSubmit = () => ({
    submit() {
        this.$root.requestSubmit?.();
    },
});

// Solicitar orçamento: conta os fornecedores marcados para o botão "Criar N solicitações"
// (rótulos em data-label-none / data-label-one / data-label-count com ":count"). O servidor decide.
export const quoteSuppliers = () => ({
    selected: 0,
    init() {
        this.count();
    },
    count() {
        this.selected = Array.from(this.$root.querySelectorAll('input[data-supplier]')).filter((input) => input.checked).length;
    },
    get submitLabel() {
        const dataset = this.$root.dataset;
        if (this.selected === 0) {
            return dataset.labelNone;
        }
        return this.selected === 1 ? (dataset.labelOne ?? dataset.labelNone) : (dataset.labelCount ?? '').replace(':count', String(this.selected));
    },
});

// Calculadora de precificação (M4): prévia ao vivo com pricing.js (BigInt, mesmas regras e vetores do PHP).
// Só conveniência: o HTML já nasce com o resultado do servidor e o POST é sempre revalidado e recalculado.
// Textos traduzidos em data-texts (JSON); data-show-margins="0|1": sem Margens os elementos de margem nem existem no HTML.
const BADGES = { worth_it: 'badge badge-success', not_worth_it: 'badge badge-danger' };
const BAR_PARTS = ['Cost', 'Freight', 'Tax', 'Margin'];

export const priceCalculator = () => ({
    error: '',
    finalText: '',
    totalLabel: '',
    totalText: '',
    costLegend: '',
    freightLegend: '',
    taxLegend: '',
    marginLegend: '',
    referenceText: '',
    costFreightText: '',
    taxReferenceText: '',
    netMarginText: '',
    netPercentText: '',
    netTotalText: '',
    verdictLabel: '',
    verdictClass: 'badge badge-neutral',
    verdictText: '',
    step1Text: '',
    step2Text: '',
    step3Text: '',
    bars: [0, 0, 0, 0],
    init() {
        this.recalc();
    },
    get texts() {
        return JSON.parse(this.$root.dataset.texts ?? '{}');
    },
    get showMargins() {
        return this.$root.dataset.showMargins === '1';
    },
    // "Salvar" fica desabilitado enquanto houver erro (o servidor revalida de qualquer forma).
    get blocked() {
        return this.error !== '';
    },
    get noError() {
        return this.error === '';
    },
    field(name) {
        return this.$root.elements[name]?.value ?? '';
    },
    recalc() {
        const input = {
            cost: this.field('cost'),
            freight: this.field('freight'),
            taxPct: this.field('tax_pct'),
            marginPct: this.field('margin_pct'),
            referencePrice: this.field('reference_price'),
            quantity: this.field('quantity'),
        };

        // Campo obrigatório ainda vazio: sem resultado e sem erro (a pessoa está digitando).
        if (['cost', 'freight', 'taxPct', 'marginPct', 'quantity'].some((key) => input[key].trim() === '')) {
            this.error = '';
            this.reset();

            return;
        }

        if (this.overLimit(input)) {
            this.error = this.texts.js_too_many;
            this.reset();

            return;
        }

        try {
            this.show(calculateTyped(input));
            this.error = '';
        } catch (e) {
            this.error = e.code === 'price_out_of_range' ? this.texts.out_of_range : e.field === 'margin_pct' && parsePercent(input.marginPct) !== null && parsePercent(input.taxPct) !== null ? this.texts.sum : this.texts.js_invalid;
            this.reset();
        }
    },
    // Mesmos limites do Form Request (cadastro): custo, frete e referência ≤ 99.999.999,99; % ≤ 99,99; quantidade ≤ 9.999.999.999,999.
    overLimit(input) {
        const money = [parseMoney(input.cost), parseMoney(input.freight), input.referencePrice.trim() === '' ? null : parseMoney(input.referencePrice)];
        const percent = [parsePercent(input.taxPct), parsePercent(input.marginPct)];
        const quantity = parseQuantity(input.quantity);

        return money.some((value) => value !== null && value > 9999999999n) || percent.some((value) => value !== null && value > 9999n) || (quantity !== null && quantity > 9999999999999n);
    },
    reset() {
        this.finalText = this.totalText = this.referenceText = this.costFreightText = this.taxReferenceText = '—';
        this.netMarginText = this.netPercentText = this.netTotalText = '—';
        this.costLegend = this.freightLegend = this.taxLegend = this.marginLegend = '';
        this.totalLabel = this.texts.total_for?.replace(':quantity :unit', '').trim() ?? '';
        this.verdictLabel = this.texts.no_verdict;
        this.verdictClass = 'badge badge-neutral';
        this.verdictText = this.texts.verdict_none_text;
        this.step1Text = this.step3Text = '';
        this.step2Text = this.showMargins ? this.texts.how_reference_needed : '';
        this.bars = [0, 0, 0, 0];
        this.paint();
        this.paintBadge();
    },
    show(r) {
        const texts = this.texts;
        const margins = this.showMargins;
        const labels = { worth_it: texts.worth_it, not_worth_it: texts.not_worth_it };
        const unit = this.$root.dataset.unit ?? '';

        this.finalText = formatMoney(r.finalCents);
        this.totalLabel = (texts.total_for ?? '').replace(':quantity', formatMilli(r.quantityMilli)).replace(':unit', unit).trim();
        // Total acima de 2^53 é aproximado (igual ao servidor): a tela mostra "—".
        this.totalText = r.finalTotalCents > 9007199254740991n ? '—' : formatMoney(r.finalTotalCents);
        const freightUnit = freightPerUnit(r);
        this.costLegend = formatMoney(r.costCents);
        this.freightLegend = formatMoney(freightUnit);
        this.taxLegend = `${formatMoney(r.taxAtFinalCents)} · ${formatPercent(r.taxBp)}`;
        this.marginLegend = margins ? `${formatMoney(r.marginAtFinalCents)} · ${formatPercent(r.marginBp)}` : formatPercent(r.marginBp);
        this.referenceText = r.referenceCents === null ? '—' : formatMoney(r.referenceCents);
        this.costFreightText = r.referenceCents === null ? '—' : formatMoney(r.referenceCents - r.taxAtReferenceCents - r.netMarginCents);
        this.taxReferenceText = formatMoney(r.taxAtReferenceCents);
        this.netMarginText = formatMoney(r.netMarginCents);
        this.netPercentText = formatPercent(r.netMarginBp);
        this.netTotalText = formatMoney(r.netMarginTotalCents);

        if (r.verdict === null) {
            this.verdictLabel = texts.no_verdict;
            this.verdictClass = 'badge badge-neutral';
            this.verdictText = texts.verdict_none_text;
        } else {
            this.verdictLabel = labels[r.verdict];
            this.verdictClass = BADGES[r.verdict];
            this.verdictText = (r.verdict === 'worth_it' ? texts.verdict_worth_text : texts.verdict_not_worth_text).replace(':margin', formatPercent(r.marginBp));
        }

        const steps = explain(r, margins, labels);
        this.step1Text = steps.step1;
        this.step2Text = steps.step2 ?? (margins ? texts.how_reference_needed : '');
        this.step3Text = steps.step3 ?? texts.how_reference_needed;

        const total = Number(r.finalCents);
        this.bars = [r.costCents, freightUnit, r.taxAtFinalCents, r.marginAtFinalCents].map((part) => Math.max(0, Math.min(100, (Number(part) / total) * 100)));
        this.paint();
        this.paintBadge();
    },
    // Selo do veredito: className direto (o x-bind:class somaria à classe de tom renderizada pelo servidor).
    paintBadge() {
        if (this.$refs.verdictBadge) {
            this.$refs.verdictBadge.className = this.verdictClass;
        }
    },
    // Larguras da barra de composição por CSSOM (compatível com style-src 'self').
    paint() {
        BAR_PARTS.forEach((part, index) => {
            const element = this.$refs[`bar${part}`];
            if (element) {
                element.style.width = `${this.bars[index].toFixed(2)}%`;
            }
        });
    },
});

// Informar resultado (M5a): total adjudicado ao vivo por item, resumo e "Aplicar a todos" com pricing.js (BigInt, mesmas
// regras e vetores do PHP). Só conveniência: o servidor decide tudo ao salvar (total, posição padrão, campos que não se aplicam).
// Sem JS o formulário funciona igual (o botão "Aplicar a todos" reenvia a tela). Textos em data-texts (JSON).
const RESULT_ORDER = ['lost', 'disqualified', 'ineligible', 'challenged'];
const plural = (parts, count) => (count === 1 ? parts.one : parts.many.replace('2', String(count)));

export const resultForm = () => ({
    init() {
        this.refresh();
    },
    get texts() {
        return JSON.parse(this.$root.dataset.texts ?? '{}');
    },
    rows() {
        return Array.from(this.$root.querySelectorAll('[data-row]'));
    },
    applyAll() {
        const value = this.$refs.applyAll?.value ?? '';
        if (value === '') {
            this.$refs.applyAll?.focus();

            return;
        }
        this.rows().forEach((row) => {
            const select = row.querySelector('select[data-result]');
            if (row.dataset.locked !== '1' && select) {
                select.value = value;
            }
        });
        this.refresh();
    },
    refresh() {
        const texts = this.texts;
        const counts = {};
        let totalCents = 0n;
        const rows = this.rows();

        rows.forEach((row) => {
            const result = row.querySelector('[data-result]')?.value ?? 'pending';
            const won = result === 'won';
            counts[result] = (counts[result] ?? 0) + 1;

            const na = row.querySelector('[data-na]');
            const field = row.querySelector('[data-won-field]');
            const total = row.querySelector('[data-total]');
            if (na) {
                na.hidden = won;
            }
            if (field) {
                field.hidden = !won;
            }
            if (!total) {
                return;
            }
            if (!won) {
                total.textContent = texts.na ?? '';

                return;
            }
            try {
                const cents = awardedTotal(row.querySelector('[data-price]')?.value ?? '', row.dataset.quantity ?? '');
                totalCents += cents;
                total.textContent = formatMoney(cents);
            } catch {
                total.textContent = '—';
            }
        });

        const won = counts.won ?? 0;
        const parts = RESULT_ORDER.filter((key) => (counts[key] ?? 0) > 0).map((key) => plural(texts.parts[key], counts[key]));
        const head = (texts.won_of ?? '').replace(':won', String(won)).replace(':total', String(rows.length));
        const summary = this.$root.querySelector('[data-summary]');
        if (summary) {
            summary.textContent = [head, ...parts, (texts.total ?? '').replace(':value', formatMoney(totalCents))].join(' · ');
        }
        const note = this.$root.querySelector('[data-note]');
        if (note) {
            note.textContent = won === 0 ? texts.note.zero : won === 1 ? texts.note.one : texts.note.many.replace('2', String(won));
        }
    },
});

// Itens da nota de empenho (M5a): adicionar/remover linhas a partir de um <template> (nomes com __INDEX__), preencher o
// valor unitário com o adjudicado e mostrar "pode empenhar até X" ao escolher o item, e total por linha e do empenho ao vivo.
// O servidor recalcula tudo (R2, R3) e confere a quantidade acumulada (R13) ao salvar.
export const commitmentItems = () => ({
    count: 0,
    next: 0,
    init() {
        this.count = this.rows().length;
        this.next = Number(this.$root.dataset.next ?? this.count);
        this.recalc();
    },
    rows() {
        return Array.from(this.$refs.list.querySelectorAll('[data-line]'));
    },
    add() {
        const index = String(this.next++);
        const fragment = this.$refs.template.content.cloneNode(true);
        fragment.querySelectorAll('[name], [id], [for], [aria-describedby]').forEach((el) => {
            ['name', 'id', 'for', 'aria-describedby'].forEach((attr) => {
                const value = el.getAttribute(attr);
                if (value && value.includes('__INDEX__')) {
                    el.setAttribute(attr, value.replaceAll('__INDEX__', index));
                }
            });
        });
        this.$refs.list.appendChild(fragment);
        this.count = this.rows().length;
        const rows = this.rows();
        rows[rows.length - 1]?.querySelector('select')?.focus();
        this.recalc();
    },
    remove(event) {
        const row = event.target.closest('[data-line]');
        if (!row) {
            return;
        }
        row.remove();
        this.count = this.rows().length;
        this.recalc();
    },
    pick(event) {
        const select = event.target;
        const row = select.closest('[data-line]');
        const option = select.selectedOptions?.[0];
        const hint = row?.querySelector('[data-hint]');
        if (!row || !option) {
            return;
        }
        if (hint) {
            hint.textContent = option.value === '' ? '' : (option.dataset.hint ?? '');
        }
        const price = row.querySelector('[data-price]');
        if (price && option.value !== '' && (price.value === '' || price.value === price.dataset.auto)) {
            price.value = option.dataset.price ?? '';
            price.dataset.auto = price.value;
        }
        this.recalc();
    },
    recalc() {
        let sum = 0n;
        this.rows().forEach((row) => {
            const out = row.querySelector('[data-total]');
            let text = '—';
            try {
                const cents = awardedTotal(row.querySelector('[data-price]')?.value ?? '', row.querySelector('[data-quantity]')?.value ?? '');
                sum += cents;
                text = formatMoney(cents);
            } catch {
                text = '—';
            }
            if (out) {
                out.textContent = text;
            }
        });
        if (this.$refs.sum) {
            this.$refs.sum.textContent = formatMoney(sum);
        }
    },
    get empty() {
        return this.count === 0;
    },
    get filled() {
        return this.count > 0;
    },
});

// Matriz de permissões do perfil (M6b): marcar uma ação liga o "Ver" da linha; desmarcar o "Ver"
// com outra ação marcada o religa (o servidor aplica a mesma regra em PermissionManager::normalize).
export const permissionMatrix = () => ({
    changed(event) {
        const box = event.target;
        const row = box?.closest?.('tr');
        if (!row || box.type !== 'checkbox') {
            return;
        }
        const view = row.querySelector('input[data-action="view"]');
        if (!view) {
            return;
        }
        const others = [...row.querySelectorAll('input[type="checkbox"]')].filter((el) => el !== view);
        if (box !== view && box.checked) {
            view.checked = true;
        } else if (box === view && !view.checked && others.some((el) => el.checked)) {
            view.checked = true;
        }
    },
    checkAll() {
        this.$root.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((el) => {
            el.checked = true;
        });
    },
    clearAll() {
        this.$root.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((el) => {
            el.checked = false;
        });
    },
});

// Ajuste individual (Herdar/Permitir/Negar): só colore o select; o efeito final vem do servidor.
export const overrideSelect = () => ({
    paint() {
        this.$root.dataset.effect = this.$root.value;
    },
});

// Copiar a senha provisória (navigator.clipboard, sem biblioteca).
export const credentialCopy = () => ({
    done: false,
    status: '',
    async copy() {
        const text = this.$refs.secret?.textContent?.trim() ?? '';
        try {
            await navigator.clipboard.writeText(text);
            this.done = true;
            this.status = this.$root.dataset.copied;
        } catch {
            this.done = false;
            this.status = '';
            const range = document.createRange();
            range.selectNodeContents(this.$refs.secret);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        }
    },
    get label() {
        return this.done ? this.$root.dataset.copied : this.$root.dataset.copy;
    },
});
