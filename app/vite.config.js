import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/a11y-fast.css',
                'resources/js/fast-ui.js',
            ],
            refresh: true,
        }),
    ],
});
