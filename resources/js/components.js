import { awardedTotal, calculateTyped, explain, displayComposition, formatMilli, formatMoney, shownMoney, totalOf, formatPercent, parseMoney, parsePercent, parseQuantity } from './pricing.js';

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

// Aviso "Desfazer" após apagar (P2 da UX): some sozinho depois de 8 s; o servidor ainda aceita o desfazer por 60 s.
export const undoToast = () => ({
    init() {
        setTimeout(() => this.$el.remove(), 8000);
    },
});

// Seleção de linhas da lista (exportar só os marcados): conta os checkboxes ids[] do formulário.
export const selectionCounter = () => ({
    count: 0,
    update() {
        this.count = this.$root.querySelectorAll('input[name="ids[]"]:checked').length;
    },
});

// Densidade das tabelas (desktop): compacta ou confortável, lembrada neste navegador.
export const densityToggle = () => ({
    compact: false,
    init() {
        this.compact = document.documentElement.dataset.density === 'compact';
    },
    toggle() {
        this.compact = !this.compact;
        const value = this.compact ? 'compact' : 'comfortable';
        document.documentElement.dataset.density = value;
        try {
            localStorage.setItem('ehda.density', value);
        } catch {
            // Sem armazenamento (navegação privada): a escolha vale só nesta página.
        }
    },
});

// Tema claro/escuro: "system" segue o sistema; "light"/"dark" ficam salvos neste navegador.
// A classe .dark no <html> é posta pelo public/js/theme-init.js antes do CSS; aqui só trocamos.
const THEME_KEY = 'ehda.theme';
const systemQuery = () => window.matchMedia('(prefers-color-scheme: dark)');
const storedTheme = () => {
    try {
        const value = localStorage.getItem(THEME_KEY);
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
};
const applyTheme = (mode) => {
    const dark = mode === 'dark' || (mode === 'system' && systemQuery().matches);
    document.documentElement.classList.toggle('dark', dark);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#0E1217' : '#151A23');
};

export const initTheme = () => {
    // Sem escolha salva, acompanha a troca de tema do sistema (ex.: entardecer no celular).
    systemQuery().addEventListener?.('change', () => {
        if (storedTheme() === 'system') applyTheme('system');
    });
};

export const themeMode = () => ({
    mode: 'system',
    init() {
        this.mode = storedTheme();
    },
    choose(mode) {
        this.mode = mode;
        try {
            if (mode === 'system') localStorage.removeItem(THEME_KEY);
            else localStorage.setItem(THEME_KEY, mode);
        } catch {
            // Sem armazenamento (navegação privada): vale só nesta página.
        }
        applyTheme(mode);
    },
    chooseSystem() {
        this.choose('system');
    },
    chooseLight() {
        this.choose('light');
    },
    chooseDark() {
        this.choose('dark');
    },
    get systemPressed() {
        return this.mode === 'system' ? 'true' : 'false';
    },
    get lightPressed() {
        return this.mode === 'light' ? 'true' : 'false';
    },
    get darkPressed() {
        return this.mode === 'dark' ? 'true' : 'false';
    },
});

// Ordenação de tabela por coluna (desktop). Cada célula ordenável traz data-sort-value quando o texto
// não serve (valor, data ISO); senão usa o texto visível. Ordena só as linhas no navegador.
const sortCellValue = (row, index) => {
    const cell = row.cells[index];
    return cell ? (cell.dataset.sortValue ?? cell.textContent.trim()) : '';
};

export const sortableTable = () => ({
    sortKey: null,
    sortDir: 'asc',
    sort(th) {
        const index = [...th.parentElement.children].indexOf(th);
        const dir = this.sortKey === index && this.sortDir === 'asc' ? 'desc' : 'asc';
        const body = this.$root.tBodies[0];
        const rows = [...body.rows];
        rows.sort((a, b) => {
            const result = sortCellValue(a, index).localeCompare(sortCellValue(b, index), 'pt-BR', { numeric: true, sensitivity: 'base' });
            return dir === 'asc' ? result : -result;
        });
        rows.forEach((row) => body.appendChild(row));
        this.sortKey = index;
        this.sortDir = dir;
        [...th.parentElement.children].forEach((header) => header.removeAttribute('aria-sort'));
        th.setAttribute('aria-sort', dir === 'asc' ? 'ascending' : 'descending');
    },
});

// Confirmação antes de enviar formulários destrutivos (texto em data-confirm).
// Abre um diálogo na própria página (no lugar do window.confirm): o envio só segue se o usuário confirmar.
export const confirmSubmit = () => ({
    asking: false,
    confirmed: false,
    message: '',
    ask(event) {
        if (this.confirmed) {
            this.confirmed = false;
            return;
        }
        event.preventDefault();
        this.message = this.$root.dataset.confirm;
        this.asking = true;
        this.$nextTick(() => this.$refs.accept?.focus());
    },
    accept() {
        this.asking = false;
        this.confirmed = true;
        this.$root.requestSubmit();
    },
    cancel() {
        this.asking = false;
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
        last?.querySelector('select')?.focus();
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

// Seleção com busca (A02), em todo <select> com o atributo x-picker (diretiva do Alpine CSP, sem eval).
// Aprimoramento progressivo: o <select> nativo continua no HTML e é o que o formulário envia; sem JS ele
// funciona como sempre. Com JS ele sai da tela (fica acessível só ao formulário) e entra um campo com lista
// (combobox/listbox ARIA) que filtra as mesmas opções sem acento nem caixa. Escolher dispara input/change
// no <select> (filtros com envio automático e cálculos continuam funcionando). Mudanças nas opções, no
// disabled ou no valor do <select> (opções dependentes, cadastro rápido) são observadas e refletidas.
// Opcionais por <option>: data-label (texto mostrado), data-meta (2ª linha, também pesquisável).
const PICKER_LIMIT = 100;
let pickerSeq = 0;
const fold = (text) => String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();
const optionLabel = (option) => String(option.dataset?.label ?? option.textContent ?? '').trim();
const optionGroup = (option) => (option.parentElement?.tagName === 'OPTGROUP' ? (option.parentElement.label ?? '') : '');

export const selectPicker = (select, doc = globalThis.document) => ({
    select,
    isOpen: false,
    active: -1,
    results: [],
    more: 0,
    uid: '',
    input: null,
    list: null,
    wrap: null,
    status: null,
    formReset: null,
    observer: null,
    reposition: null,
    mount() {
        if (!select || select.multiple || select.dataset.pickerReady === '1') {
            return false;
        }
        this.uid = `picker-${++pickerSeq}`;
        const wrap = doc.createElement('div');
        wrap.className = 'relative';
        const input = doc.createElement('input');
        input.type = 'text';
        input.id = `${this.uid}-input`;
        input.className = `${select.className.replace(/\bhidden\b/, '')} pr-9 truncate`;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', `${this.uid}-list`);
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('spellcheck', 'false');
        const list = doc.createElement('ul');
        list.id = `${this.uid}-list`;
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        list.className = 'fixed z-50 max-h-60 overflow-auto rounded-md border border-line bg-surface py-1 shadow-lg';
        const caret = doc.createElement('span');
        caret.setAttribute('aria-hidden', 'true');
        caret.className = 'pointer-events-none absolute right-3 top-[calc(50%+0.1875rem)] -translate-y-1/2 text-xs text-ink-muted';
        caret.textContent = '▾';
        const status = doc.createElement('div');
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.className = 'sr-only';
        wrap.append(input, caret, list, status);
        this.status = status;
        select.after(wrap);
        this.input = input;
        this.list = list;
        this.wrap = wrap;

        if (select.id) {
            const label = doc.querySelector(`label[for="${select.id}"]`);
            if (label) {
                label.htmlFor = input.id;
            }
        }
        // Fora da tela, mas ainda no formulário (o servidor valida igual); required/invalid levam ao campo.
        select.classList.add('sr-only');
        select.setAttribute('tabindex', '-1');
        select.setAttribute('aria-hidden', 'true');
        select.dataset.pickerReady = '1';
        select.focus = () => input.focus();
        select.addEventListener('change', () => this.sync());
        select.addEventListener('invalid', () => input.focus());
        input.addEventListener('focus', (event) => this.show(event));
        input.addEventListener('click', (event) => (this.isOpen ? null : this.show(event)));
        input.addEventListener('input', (event) => this.typed(event));
        input.addEventListener('keydown', (event) => this.keydown(event));
        input.addEventListener('blur', () => this.leave());
        // O campo de busca é só do componente: seus input/change não podem subir (filtros com envio automático
        // e outros x-on:change de ancestrais só reagem ao <select> de verdade).
        ['input', 'change'].forEach((type) => input.addEventListener(type, (event) => event.stopPropagation()));
        // Arrastar a barra de rolagem da lista não pode tirar o foco do campo (fecharia a lista).
        list.addEventListener('mousedown', (event) => event.preventDefault());
        // form.reset() restaura o <select> sem evento: o campo acompanha.
        if (select.form) {
            this.formReset = () => setTimeout(() => this.sync());
            select.form.addEventListener('reset', this.formReset);
        }
        this.reposition = () => this.place();
        if (typeof MutationObserver !== 'undefined') {
            this.observer = new MutationObserver(() => this.refresh());
            this.observer.observe(select, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['disabled', 'required', 'aria-invalid', 'aria-describedby', 'data-effect'] });
        }
        this.sync();

        return true;
    },
    destroy() {
        this.observer?.disconnect?.();
        if (this.formReset) {
            this.select.form?.removeEventListener?.('reset', this.formReset);
        }
        this.closeList();
        this.wrap?.remove?.();
    },
    emptyOption() {
        return Array.from(this.select.options).find((option) => option.value === '') ?? null;
    },
    entries() {
        const hidePlaceholder = this.select.required;
        return Array.from(this.select.options).filter((option) => !(hidePlaceholder && option.value === ''));
    },
    currentLabel() {
        const option = this.select.selectedOptions?.[0];
        if (!option || (option.value === '' && this.select.required)) {
            return '';
        }
        return optionLabel(option);
    },
    // Reflete o <select> no campo: texto, placeholder, disabled e estado de erro.
    sync() {
        const input = this.input;
        if (!input) {
            return;
        }
        input.value = this.currentLabel();
        input.placeholder = this.emptyOption() ? optionLabel(this.emptyOption()) : '';
        input.disabled = Boolean(this.select.disabled);
        ['aria-invalid', 'aria-describedby', 'data-effect'].forEach((attr) => {
            const value = this.select.getAttribute(attr);
            if (value === null || value === undefined) {
                input.removeAttribute(attr);
            } else {
                input.setAttribute(attr, value);
            }
        });
        const aria = this.select.getAttribute('aria-label');
        if (aria) {
            input.setAttribute('aria-label', aria);
        }
    },
    refresh() {
        this.sync();
        if (this.isOpen) {
            this.results = this.search(this.input.value === this.currentLabel() ? '' : this.input.value);
            this.render();
        }
    },
    search(term) {
        const needle = fold(term);
        const label = this.currentLabel();
        // Campo igual à opção escolhida (ao abrir/focar): lista tudo, não só a escolhida.
        const all = needle === '' || (label !== '' && fold(label) === needle);
        const found = this.entries().filter((option) => all || fold(`${optionLabel(option)} ${option.dataset?.meta ?? ''} ${optionGroup(option)}`).includes(needle));
        this.more = Math.max(0, found.length - PICKER_LIMIT);
        return found.slice(0, PICKER_LIMIT);
    },
    enabled(index) {
        return index >= 0 && index < this.results.length && !this.results[index].disabled;
    },
    firstEnabled(from = 0, step = 1) {
        for (let i = from; i >= 0 && i < this.results.length; i += step) {
            if (this.enabled(i)) {
                return i;
            }
        }
        return -1;
    },
    render() {
        const list = this.list;
        list.replaceChildren();
        const empty = doc.documentElement?.dataset?.pickerEmpty ?? 'Nenhum resultado';
        const note = (text) => {
            // Visível, mas fora da semântica de opções; o anúncio vai pela região aria-live.
            const item = doc.createElement('li');
            item.setAttribute('role', 'presentation');
            item.setAttribute('aria-hidden', 'true');
            item.className = 'px-3 py-2 text-sm text-ink-muted';
            item.textContent = text;
            list.appendChild(item);
        };
        if (this.results.length === 0) {
            note(empty);
            this.status.textContent = empty;
            this.input.removeAttribute('aria-activedescendant');
            return;
        }
        let group = '';
        let container = list;
        this.results.forEach((option, index) => {
            const name = optionGroup(option);
            if (name !== group) {
                group = name;
                container = list;
                if (name !== '') {
                    container = doc.createElement('ul');
                    container.setAttribute('role', 'group');
                    container.id = `${this.uid}-grp-${index}`;
                    const header = doc.createElement('li');
                    header.id = `${container.id}-label`;
                    header.setAttribute('role', 'presentation');
                    header.className = 'px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-ink-muted';
                    header.textContent = name;
                    container.setAttribute('aria-labelledby', header.id);
                    container.append(header);
                    list.appendChild(container);
                }
            }
            const item = doc.createElement('li');
            item.id = `${this.uid}-opt-${index}`;
            item.setAttribute('role', 'option');
            // aria-selected = a opção escolhida (valor do <select>); a ativa vai em aria-activedescendant.
            item.setAttribute('aria-selected', option.value === this.select.value ? 'true' : 'false');
            if (option.disabled) {
                item.setAttribute('aria-disabled', 'true');
            }
            const base = 'px-3 py-2 text-sm';
            item.className = option.disabled ? `${base} cursor-not-allowed text-ink-muted` : (index === this.active ? `${base} cursor-pointer bg-brand-50` : `${base} cursor-pointer hover:bg-surface-alt`);
            const text = doc.createElement('span');
            text.className = option.dataset?.meta ? 'block font-medium' : 'block';
            text.textContent = optionLabel(option);
            item.append(text);
            if (option.dataset?.meta) {
                const meta = doc.createElement('span');
                meta.className = 'block text-xs text-ink-muted';
                meta.textContent = option.dataset.meta;
                item.append(meta);
            }
            // mousedown (não click): escolhe antes de o campo perder o foco.
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                this.choose(index);
            });
            container.appendChild(item);
        });
        this.status.textContent = '';
        if (this.more > 0) {
            const text = (doc.documentElement?.dataset?.pickerMore ?? 'Há mais :count opções: digite para refinar.').replace(':count', String(this.more));
            note(text);
            this.status.textContent = text;
        }
        if (this.active >= 0) {
            this.input.setAttribute('aria-activedescendant', `${this.uid}-opt-${this.active}`);
            list.querySelector?.(`#${this.uid}-opt-${this.active}`)?.scrollIntoView?.({ block: 'nearest' });
        } else {
            this.input.removeAttribute('aria-activedescendant');
        }
    },
    place() {
        if (!this.isOpen) {
            return;
        }
        const rect = this.input.getBoundingClientRect();
        const room = (globalThis.innerHeight ?? 800) - rect.bottom;
        const style = this.list.style;
        style.left = `${rect.left}px`;
        style.width = `${rect.width}px`;
        if (room < 200 && rect.top > room) {
            style.top = 'auto';
            style.bottom = `${(globalThis.innerHeight ?? 800) - rect.top + 4}px`;
        } else {
            style.bottom = 'auto';
            style.top = `${rect.bottom + 4}px`;
        }
    },
    openList(term) {
        this.results = this.search(term);
        const current = this.results.findIndex((option) => option.value === this.select.value && !option.disabled);
        this.active = current >= 0 ? current : this.firstEnabled();
        this.isOpen = true;
        this.list.hidden = false;
        this.input.setAttribute('aria-expanded', 'true');
        this.place();
        globalThis.addEventListener?.('scroll', this.reposition, true);
        globalThis.addEventListener?.('resize', this.reposition);
        this.render();
    },
    show(event) {
        this.sync();
        event.target.select?.();
        this.openList(event.target.value);
    },
    typed(event) {
        this.openList(event.target.value);
        this.active = this.firstEnabled();
        this.render();
    },
    move(step, edge = false) {
        if (!this.isOpen) {
            this.openList(this.input.value);
            return;
        }
        if (this.results.length === 0) {
            return;
        }
        let next;
        if (edge) {
            next = step > 0 ? this.firstEnabled(0, 1) : this.firstEnabled(this.results.length - 1, -1);
        } else {
            next = this.active;
            for (let i = 0; i < this.results.length; i += 1) {
                next = (next + step + this.results.length) % this.results.length;
                if (this.enabled(next)) {
                    break;
                }
            }
        }
        this.active = next;
        this.render();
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
            case 'Home':
            case 'End':
                if (this.isOpen) {
                    event.preventDefault();
                    this.move(event.key === 'Home' ? 1 : -1, true);
                }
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
        if (!option || option.disabled) {
            return;
        }
        this.setValue(option.value);
        this.closeList();
    },
    setValue(value) {
        const changed = this.select.value !== value;
        this.select.value = value;
        this.sync();
        if (changed) {
            this.select.dispatchEvent(new Event('input', { bubbles: true }));
            this.select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    },
    leave() {
        this.closeList();
        // Campo limpo = opção vazia, quando existe e não é obrigatória (o servidor valida igual).
        if (this.input.value.trim() === '' && this.select.value !== '' && this.emptyOption() && !this.emptyOption().disabled) {
            this.setValue('');
        }
        this.sync();
    },
    closeList() {
        if (this.isOpen) {
            globalThis.removeEventListener?.('scroll', this.reposition, true);
            globalThis.removeEventListener?.('resize', this.reposition);
        }
        this.isOpen = false;
        this.active = -1;
        if (this.list) {
            this.list.hidden = true;
            this.input.setAttribute('aria-expanded', 'false');
            this.input.removeAttribute('aria-activedescendant');
        }
    },
});

// Máscara do CNPJ (x-cnpj-mask): 00.000.000/0000-00, em maiúsculas (CNPJ alfanumérico). Só formata;
// a validação e o aviso de CNPJ repetido ficam no servidor (Cnpj::isValid), que não bloqueia o cadastro.
export const formatCnpjMask = (value) => {
    const clean = String(value).toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 14);
    let out = clean.slice(0, 2);
    if (clean.length > 2) out += '.' + clean.slice(2, 5);
    if (clean.length > 5) out += '.' + clean.slice(5, 8);
    if (clean.length > 8) out += '/' + clean.slice(8, 12);
    if (clean.length > 12) out += '-' + clean.slice(12, 14);
    return out;
};

export const cnpjMaskDirective = (el, _value, { cleanup }) => {
    const apply = () => {
        const masked = formatCnpjMask(el.value);
        if (el.value !== masked) el.value = masked;
    };
    apply();
    el.addEventListener('input', apply);
    cleanup(() => el.removeEventListener('input', apply));
};

// Máscara de moeda e porcentagem enquanto digita (campos com inputmode="decimal", ligada por empresa).
// Padrão pt-BR: "." é milhar e "," é decimal. Um "." seguido de 1 a 2 dígitos no fim vira decimal ("12.5" → "12,5").
// Casas decimais: 2 por padrão; campos de quantidade trazem data-decimals="3". Só formata; o servidor valida tudo.
export const formatDecimalTyping = (raw, decimals = 2) => {
    const text = String(raw ?? '').replace(/\s+/g, '');
    const negative = text.startsWith('-');
    const digits = text.replace(/[^0-9.,]/g, '');
    if (digits === '') {
        return negative ? '-' : '';
    }
    let intPart;
    let fracPart = null;
    const comma = digits.lastIndexOf(',');
    if (comma !== -1) {
        intPart = digits.slice(0, comma).replace(/[.,]/g, '');
        fracPart = digits.slice(comma + 1).replace(/[.,]/g, '');
    } else {
        const dot = digits.lastIndexOf('.');
        const frac = dot === -1 ? '' : digits.slice(dot + 1);
        const isDecimal = dot !== -1 && digits.indexOf('.') === dot && frac.length <= decimals && (frac.length > 0 || dot === digits.length - 1);
        if (isDecimal) {
            intPart = digits.slice(0, dot).replace(/\./g, '');
            fracPart = frac;
        } else {
            intPart = digits.replace(/\./g, '');
        }
    }
    intPart = intPart.replace(/^0+(?=\d)/, '');
    if (intPart === '' && fracPart !== null) {
        intPart = '0';
    }
    let out = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    if (fracPart !== null) {
        out += ',' + fracPart.slice(0, decimals);
    }
    return (negative ? '-' : '') + out;
};

// Liga a máscara a todos os campos decimais. Ouve na fase de captura, antes dos x-on:input das telas
// (a calculadora lê o valor já formatado). Só age se o <body> trouxer data-input-formatting="1".
export const initDecimalMask = (doc = document) => {
    doc.addEventListener('input', (event) => {
        const el = event.target;
        if (!(el instanceof HTMLInputElement) || el.getAttribute('inputmode') !== 'decimal') {
            return;
        }
        if (doc.body?.dataset.inputFormatting !== '1') {
            return;
        }
        const decimals = Number.parseInt(el.dataset.decimals ?? '2', 10);
        const masked = formatDecimalTyping(el.value, decimals);
        if (masked !== el.value) {
            el.value = masked;
        }
    }, true);
};

// Diretiva do Alpine: <select x-picker>. Não cria escopo, então x-ref/x-on do select seguem valendo.
export const pickerDirective = (el, _value, { cleanup }) => {
    const picker = selectPicker(el);
    if (picker.mount()) {
        cleanup(() => picker.destroy());
    }
};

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
            const result = await send();
            // 419: a sessão expirou. Recarrega a página: o login lembra a página de origem e o rascunho
            // do formulário é restaurado depois (forms.js). Não mostra "não foi possível salvar".
            if (result?.status === 419) {
                window.location.reload();
                return null;
            }
            return result;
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
        const dataset = { unit: product.unit, label: product.name, meta: [product.type_label, product.segment].filter(Boolean).join(' · ') };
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
        target?.focus();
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
// Sanfona de bloco (CSS em app.css): data-collapsed recolhe tudo após o cabeçalho.
// reveal() abre o bloco pedido por uma badge antes de a tela rolar até ele.
export const collapsible = (key) => ({
    key,
    expanded: true,
    isExpanded() {
        return this.expanded;
    },
    isCollapsed() {
        return !this.expanded;
    },
    toggle() {
        this.expanded = !this.expanded;
    },
    reveal(event) {
        if (event.detail === this.key) {
            this.expanded = true;
        }
    },
});

// Filtros recolhíveis (celular): a barra <form class="filter-bar"> começa recolhida; o
// botão mostra quantos filtros estão aplicados (um campo preenchido = 1; campos com
// data-filter-group="date" contam juntos, como "de" + "até"). Checkbox conta só quando marcado.
// Valor igual a data-filter-default (padrão da tela, ex.: mês corrente) não conta.
// Campos com data-filter-ignore não contam.
export const countActiveFilters = (form) => {
    const groups = new Set();
    form.querySelectorAll('input[name], select[name]').forEach((field) => {
        if (['submit', 'button', 'hidden'].includes(field.type) || field.hasAttribute('data-filter-ignore')) {
            return;
        }
        const isChoice = field.type === 'checkbox' || field.type === 'radio';
        const filled = isChoice
            ? field.checked
            : field.type === 'select-multiple'
              ? Array.from(field.options).some((option) => option.selected)
              : field.value.trim() !== '';
        if (!filled || (field.dataset.filterDefault !== undefined && field.value === field.dataset.filterDefault)) {
            return;
        }
        groups.add(field.dataset.filterGroup || field.name);
    });
    return groups.size;
};

// Barra de filtros recolhível. Começa sempre recolhida, em qualquer largura; o botão "Filtros"
// (com a contagem de filtros ativos) fica visível o tempo todo, em celular e desktop.
export const filterBar = () => ({
    expanded: false,
    count: 0,
    init() {
        this.count = countActiveFilters(this.$el);
    },
    isExpanded() {
        return this.expanded;
    },
    isCollapsed() {
        return !this.expanded;
    },
    toggle() {
        this.expanded = !this.expanded;
    },
});

// Badges do pós-venda: abrem o bloco e rolam até ele (com reduce-motion respeitado).
export const postSaleStepper = () => ({
    jump(event) {
        const link = event.currentTarget;
        const id = link.hash.slice(1);
        if (id === '' || document.getElementById(id) === null) {
            return;
        }
        event.preventDefault();
        window.dispatchEvent(new CustomEvent('post-sale-reveal', { detail: id }));
        requestAnimationFrame(() => {
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            document.getElementById(id)?.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
        });
        history.replaceState(null, '', link.hash);
    },
});

export const documentPicker = () => ({
    ...collapsible('documents-general'),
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
        this.netPercentText = this.netTotalText = '—';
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
        const q = r.quantityMilli;
        const parts = displayComposition(r);
        const part = (key) => (parts === null ? '—' : formatMoney(parts[key]));
        this.costLegend = part('cost');
        this.freightLegend = part('freight');
        this.taxLegend = `${part('tax')} · ${formatPercent(r.taxBp)}`;
        this.marginLegend = margins ? `${part('margin')} · ${formatPercent(r.marginBp)}` : formatPercent(r.marginBp);
        this.referenceText = r.referenceCents === null ? '—' : shownMoney(totalOf(r.referenceCents, q));
        this.costFreightText = r.referenceCents === null ? '—' : shownMoney(totalOf(r.costCents, q) + r.freightCents);
        this.taxReferenceText = r.referenceCents === null ? '—' : shownMoney(totalOf(r.taxAtReferenceCents, q));
        this.netPercentText = formatPercent(r.netMarginBp);
        this.netTotalText = shownMoney(r.netMarginTotalCents);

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
        this.bars = [Number(r.costCents) / total, (Number(r.freightCents) * 1000) / (Number(q) * total), Number(r.taxAtFinalCents) / total, Number(r.marginAtFinalCents) / total].map((share) => Math.max(0, Math.min(100, share * 100)));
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

// Nota fiscal (A03a): "Aplicar a todos" copia o tributo real do primeiro item para os demais. Só conveniência (o botão nasce
// escondido e aparece com JS); o servidor valida tudo ao salvar.
export const invoiceForm = () => ({
    init() {
        if (this.$refs.apply) {
            this.$refs.apply.hidden = false;
            this.$refs.apply.classList.remove('hidden');
        }
    },
    applyAll() {
        const fields = Array.from(this.$root.querySelectorAll('input[data-tax]'));
        const first = fields[0]?.value ?? '';
        fields.slice(1).forEach((field) => {
            field.value = first;
        });
    },
});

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

/**
 * Catálogo do fornecedor: escolhe "arquivo" ou "link" e mostra só o campo do tipo escolhido.
 * Os painéis ficam visíveis sem script (o servidor já trata a escolha pelo valor enviado).
 */
export const catalogKind = () => ({
    kind: 'file',
    init() {
        this.kind = this.$el.dataset.kind === 'link' ? 'link' : 'file';
    },
    get isFile() {
        return this.kind === 'file';
    },
    get isLink() {
        return this.kind === 'link';
    },
});

// Ajuda da página (ícone "i" ao lado do título): modal com o que dá para fazer na tela.
// Fecha no Esc, no botão fechar e no fundo; devolve o foco ao ícone.
export const pageHelp = () => ({
    open: false,
    opener: null,
    show() {
        this.opener = typeof document !== 'undefined' ? document.activeElement : null;
        this.open = true;
        this.$nextTick(() => this.$refs.close?.focus());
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
    get expanded() {
        return this.open ? 'true' : 'false';
    },
});

// Botão "Copiar" de uma dica de prompt: copia o texto do <p x-ref="text"> e mostra confirmação.
export const promptCopy = () => ({
    done: false,
    async copy() {
        const text = this.$refs.text?.textContent?.trim() ?? '';
        try {
            await navigator.clipboard.writeText(text);
            this.done = true;
            setTimeout(() => {
                this.done = false;
            }, 2000);
        } catch {
            this.done = false;
        }
    },
    get label() {
        return this.done ? this.$root.dataset.copied : this.$root.dataset.copy;
    },
});

// Ícone "i" das análises do painel (ADR-0022): abre e fecha com toque, clique ou Esc, sem depender de hover.
export function infoTip() {
    return {
        open: false,
        toggle() { this.open = !this.open; },
        close() { this.open = false; },
    };
}

// Painel do usuário (ADR-0031). Arrastar e soltar no desktop; em celular e teclado, os botões "Subir" e "Descer"
// do menu do widget fazem o mesmo. A ordem é salva no servidor; os dados são atualizados sem recarregar a página.
export const widgetBoard = () => ({
    dragging: null,
    timer: null,
    startDrag(event) {
        this.dragging = event.currentTarget.dataset.widget;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.dragging);
    },
    overDrag(event) {
        event.dataTransfer.dropEffect = 'move';
    },
    dropOn(event) {
        const target = event.currentTarget;
        const from = this.dragging;
        this.dragging = null;

        if (!from || target.dataset.widget === from) {
            return;
        }

        const dragged = this.$root.querySelector(`[data-widget="${from}"]`);

        if (!dragged) {
            return;
        }

        const rect = target.getBoundingClientRect();
        const after = event.clientY > rect.top + rect.height / 2;
        target.parentNode.insertBefore(dragged, after ? target.nextSibling : target);
        this.save();
    },
    save() {
        const body = new FormData();
        this.$root.querySelectorAll('[data-board-widget]').forEach((el) => body.append('keys[]', el.dataset.widget));
        body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content ?? '');

        fetch(this.$root.dataset.reorderUrl, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'text/html' } })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('reorder failed');
                }
            })
            .catch(() => this.refresh());
    },
    // Busca a página atual e troca só a grade dos widgets (sem recarregar o painel inteiro).
    refresh() {
        const url = this.$root.dataset.refreshUrl;

        if (!url) {
            return;
        }

        fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
            .then((response) => (response.ok ? response.text() : Promise.reject(new Error('refresh failed'))))
            .then((html) => {
                const next = new DOMParser().parseFromString(html, 'text/html').getElementById('widget-board');

                if (next) {
                    this.$root.replaceChildren(...next.childNodes);
                }
            })
            .catch(() => {});
    },
    init() {
        // Atualização automática a cada 5 minutos, só com a aba visível.
        this.timer = setInterval(() => {
            if (document.visibilityState === 'visible' && !this.dragging) {
                this.refresh();
            }
        }, 5 * 60 * 1000);
    },
    destroy() {
        clearInterval(this.timer);
    },
});
