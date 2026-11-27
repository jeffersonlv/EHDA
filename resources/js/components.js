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
