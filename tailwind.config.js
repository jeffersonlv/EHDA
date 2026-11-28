/** @type {import('tailwindcss').Config} */
// Tokens do protótipo EHDA (design/). As cores vêm de resources/design/tokens.json:
// a troca do azul pelo verde (ADR-0011, M7) muda só o objeto "brand" daquele arquivo.
import { readFileSync } from 'node:fs';

const { colors } = JSON.parse(readFileSync(new URL('./resources/design/tokens.json', import.meta.url), 'utf8'));

export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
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
            colors,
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
    plugins: [],
};
