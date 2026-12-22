import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/store.css', 'resources/css/housekeeping.css', 'resources/css/auth.css', 'resources/js/store.js', 'resources/js/housekeeping-install.js', 'resources/js/gift-card-scanner.js'],
            refresh: true,
        }),
    ],
});
