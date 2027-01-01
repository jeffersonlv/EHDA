/** @type {import('tailwindcss').Config} */
// Tokens do protótipo EHDA (design/). As cores vêm de resources/design/tokens.json:
// a troca do azul pelo verde (ADR-0011, M7) muda só o objeto "brand" daquele arquivo.
//
// Modo escuro: cada cor vira uma variável CSS (canal RGB) em :root, e o bloco "darkColors"
// sobrescreve essas variáveis sob a classe .dark no <html>. Assim as classes de sempre
// (bg-surface, text-ink, border-line…) trocam de tema sem classe "dark:" em cada tela.
import { readFileSync } from 'node:fs';
import plugin from 'tailwindcss/plugin';

const { colors, darkColors = {} } = JSON.parse(readFileSync(new URL('./resources/design/tokens.json', import.meta.url), 'utf8'));

const isToken = (value) => typeof value === 'string';
const varName = (path) => `--ehda-${path.filter((key) => key !== 'DEFAULT').join('-')}`;

// "#1A2B3C" -> "26 43 60", o formato que permite /opacidade no Tailwind.
const channels = (hex) => {
    const n = parseInt(hex.slice(1), 16);
    return `${(n >> 16) & 255} ${(n >> 8) & 255} ${n & 255}`;
};

// Árvore de cores do Tailwind: cada folha vira rgb(var(--ehda-…) / <alpha-value>).
const toTailwind = (tree, path = []) =>
    Object.fromEntries(
        Object.entries(tree).map(([key, value]) => [
            key,
            isToken(value) ? `rgb(var(${varName([...path, key])}) / <alpha-value>)` : toTailwind(value, [...path, key]),
        ]),
    );

// Valores das variáveis, achatados. Em modo escuro só entram as chaves sobrescritas.
const toVars = (tree, path = [], out = {}) => {
    for (const [key, value] of Object.entries(tree)) {
        if (key.startsWith('$')) continue;
        if (isToken(value)) out[varName([...path, key])] = channels(value);
        else toVars(value, [...path, key], out);
    }
    return out;
};

export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
        // Classes de selo devolvidas por enums (ex.: DocumentStatus::badgeClass()).
        './app/Enums/**/*.php',
    ],
    theme: {
        // Breakpoints do ADR-0009: celular < 600, tablet 600–1023, desktop ≥ 1024.
        screens: {
            sm: '600px',
            md: '768px',
            lg: '1024px',
            xl: '1280px',
            '2xl': '1440px',
        },
        extend: {
            colors: toTailwind(colors),
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
                display: ['"Space Grotesk"', 'Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
            minHeight: { touch: '2.75rem' },
            minWidth: { touch: '2.75rem' },
            maxWidth: { page: '1504px' },
            width: { sidebar: '232px' },
            boxShadow: {
                bar: '0 -4px 12px rgba(17,22,32,.05)',
                menu: '0 8px 24px rgba(17,22,32,.12)',
            },
        },
    },
    plugins: [
        plugin(({ addBase }) => {
            addBase({
                ':root': { ...toVars(colors), colorScheme: 'light' },
                '.dark': { ...toVars(darkColors), colorScheme: 'dark' },
            });
        }),
    ],
};
