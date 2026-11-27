import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/fonts.css', 'resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    test: {
        environment: 'node',
        include: ['tests/js/**/*.test.js'],
    },
});
