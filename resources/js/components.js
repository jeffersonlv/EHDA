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
