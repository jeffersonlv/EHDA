// Tema claro/escuro. Roda antes do CSS para não piscar o tema errado.
// Arquivo à parte (não inline) porque a CSP do EHDA só aceita script de 'self'.
// Escolha salva em localStorage 'ehda.theme' ("light" | "dark"); sem escolha segue o sistema.
(function () {
    var stored = null;
    try {
        stored = localStorage.getItem('ehda.theme');
    } catch (e) {
        stored = null;
    }
    var systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    var dark = stored === 'dark' || (stored !== 'light' && systemDark);
    document.documentElement.classList.toggle('dark', dark);
})();
