// Arrastar e soltar cartões do Kanban (ADR-0030). O servidor decide a ordem; aqui só se mostra na hora e,
// se ele recusar, o cartão volta para o lugar. Sem mouse (toque ou teclado), a coluna é trocada dentro do cartão.
// Os ouvintes ficam no document: o envio sem recarregar (inline-submit.js) troca o <body> inteiro.

// Cartão que fica logo abaixo do ponto solto: o primeiro cujo meio está abaixo do cursor. null = fim da coluna.
export const cardBelow = (cards, y) => cards.find((card) => {
    const box = card.getBoundingClientRect();
    return y < box.top + box.height / 2;
}) ?? null;

const cardsIn = (list) => Array.from(list.querySelectorAll('[data-kanban-card]'));

const refreshColumn = (column) => {
    const count = cardsIn(column).length;
    column.querySelector('[data-kanban-count]').textContent = String(count);
    const warning = column.querySelector('[data-kanban-over]');
    if (warning) {
        warning.hidden = count <= Number(column.dataset.limit);
    }
};

const place = (card, list, before) => {
    const origin = card.closest('[data-kanban-column]');
    list.insertBefore(card, before);
    refreshColumn(origin);
    refreshColumn(list.closest('[data-kanban-column]'));
};

const saveMove = async (card) => {
    const response = await fetch(card.dataset.moveUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            column: card.closest('[data-kanban-column]').dataset.kanbanColumn,
            before: card.nextElementSibling?.dataset.kanbanCard ?? null,
        }),
    });
    if (!response.ok) {
        throw new Error('move-refused');
    }
};

const drop = async (card, list, y) => {
    const origin = { list: card.parentElement, next: card.nextElementSibling };
    const before = cardBelow(cardsIn(list).filter((other) => other !== card), y);
    if (list === origin.list && before === origin.next) {
        return;
    }

    const error = document.querySelector('[data-kanban-error]');
    const status = document.querySelector('[data-kanban-status]');
    error.hidden = true;
    status.textContent = '';
    place(card, list, before);

    try {
        await saveMove(card);
        status.textContent = card.closest('[data-kanban]')?.dataset.moved ?? '';
    } catch {
        place(card, origin.list, origin.next?.parentElement === origin.list ? origin.next : null);
        error.hidden = false;
    }
};

// O envio sem recarregar volta o quadro para a primeira coluna: guarda a rolagem e a repõe no mesmo quadro.
const keepScroll = () => {
    let last = { board: null, left: 0 };
    document.addEventListener('scroll', (event) => {
        const board = event.target instanceof Element ? event.target.closest('[data-kanban]') : null;
        if (board) {
            last = { board: board.dataset.kanban, left: board.scrollLeft };
        }
    }, true);
    new MutationObserver(() => {
        const board = document.querySelector('[data-kanban]');
        if (board && board.dataset.kanban === last.board) {
            board.scrollLeft = last.left;
        }
    }).observe(document.documentElement, { childList: true });
};

export const initKanban = () => {
    let dragged = null;
    const columnOf = (event) => (dragged && event.target instanceof Element ? event.target.closest('[data-kanban-column]') : null);
    const clearTarget = () => document.querySelectorAll('[data-kanban-column][data-over]').forEach((el) => el.removeAttribute('data-over'));

    document.addEventListener('dragstart', (event) => {
        dragged = event.target instanceof Element ? event.target.closest('[data-kanban-card][draggable="true"]') : null;
        if (dragged) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', '');
            dragged.setAttribute('data-dragging', '');
        }
    });
    document.addEventListener('dragover', (event) => {
        const column = columnOf(event);
        if (column) {
            event.preventDefault();
            if (!column.hasAttribute('data-over')) {
                clearTarget();
                column.setAttribute('data-over', '');
            }
        }
    });
    document.addEventListener('drop', (event) => {
        const column = columnOf(event);
        if (column) {
            event.preventDefault();
            drop(dragged, column.querySelector('[data-kanban-list]'), event.clientY);
        }
    });
    document.addEventListener('dragend', () => {
        dragged?.removeAttribute('data-dragging');
        dragged = null;
        clearTarget();
    });
    keepScroll();
};
