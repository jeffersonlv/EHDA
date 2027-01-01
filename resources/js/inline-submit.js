// Envio de formulários sem recarregar a página (pedido do Jef, 15/12/2026).
//
// O formulário é enviado por fetch com o mesmo POST de sempre (CSRF, _method e redirecionamentos do Laravel
// continuam valendo). A resposta já traz o que o servidor decidiu: a mesma tela com os erros, o aviso de sucesso
// ou a página de destino. Esse HTML substitui o <body>, sem voltar ao topo. Com erro, a tela rola até o primeiro
// campo pendente e o foco vai para ele. Formulários com data-native seguem com envio normal (ex.: aprovação OAuth,
// que redireciona para outro site, o que o fetch não consegue seguir).

const isVisible = (el) => el.getClientRects().length > 0;

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;

// Há erro quando o servidor devolveu um campo marcado ou um alerta de erro (regra de negócio).
export const hasFormErrors = (doc) => Boolean(doc.querySelector('[aria-invalid="true"], .field-error, .alert-err'));

// Monta os dados do envio. O botão que enviou entra junto (ex.: "Salvar e continuar").
export const buildBody = (form, submitter) => {
    try {
        return new FormData(form, submitter || undefined);
    } catch {
        return new FormData(form);
    }
};

// Rola até o primeiro campo pendente visível e põe o foco nele. Sem campo, vai para o alerta de erro.
export const focusFirstError = () => {
    const behavior = prefersReducedMotion() ? 'auto' : 'smooth';
    const control = Array.from(document.querySelectorAll('[aria-invalid="true"]')).find(isVisible);
    if (control) {
        control.focus({ preventScroll: true });
        (control.closest('.field, label') || control).scrollIntoView({ block: 'center', behavior });
        return true;
    }
    const alert = Array.from(document.querySelectorAll('.alert-err')).find(isVisible);
    if (alert) {
        alert.scrollIntoView({ block: 'center', behavior });
        return true;
    }
    return false;
};

// Troca o conteúdo da página pelo HTML recebido. Atualiza o token CSRF, o título e o endereço.
const applyDocument = (doc, url) => {
    const freshToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const currentToken = document.querySelector('meta[name="csrf-token"]');
    if (freshToken && currentToken) {
        currentToken.setAttribute('content', freshToken);
    }
    if (doc.title) {
        document.title = doc.title;
    }
    document.body.replaceWith(doc.body);
    if (url && url !== window.location.href) {
        window.history.pushState({ inline: true }, '', url);
    }
};

// Mesma tela (mesmo caminho, sem contar a query) quando o servidor devolve o usuário ao ponto de partida
// (ex.: salvar e ficar na edição). Redirecionamento para outra página, como a lista ou o detalhe, é outra tela.
export const isSamePage = (fromUrl, toUrl) => {
    try {
        return new URL(fromUrl, 'http://localhost').pathname === new URL(toUrl, 'http://localhost').pathname;
    } catch {
        return false;
    }
};

// Envia e aplica a resposta. Resolve com { errors } (true quando a tela voltou com erros).
// Ao salvar sem erro, a tela continua na mesma posição de rolagem; só vai ao topo quando o servidor
// redirecionou para outra página. Com erro, a tela rola até o primeiro campo pendente.
// Rejeita quando a resposta não é uma página HTML ou a conexão falha; nesse caso nada é trocado.
export const sendInline = async (form, body) => {
    const fromUrl = window.location.href;
    const scrollY = window.scrollY;
    const response = await fetch(form.action, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        redirect: 'follow',
    });
    if (!(response.headers.get('content-type') || '').includes('text/html')) {
        throw new Error('unexpected-response');
    }
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const errors = hasFormErrors(doc);
    applyDocument(doc, response.url);
    if (errors) {
        focusFirstError();
    } else if (isSamePage(fromUrl, response.url)) {
        window.scrollTo({ top: scrollY, behavior: 'auto' });
    } else {
        window.scrollTo({ top: 0, behavior: 'auto' });
    }
    return { errors };
};

// Voltar e avançar do navegador: a página recarrega para mostrar o conteúdo do endereço.
export const initInlineNavigation = () => {
    window.addEventListener('popstate', () => window.location.reload());
};
