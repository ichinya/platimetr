import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',
                'resources/css/cards.css',
                'resources/css/profiles.css',
                'resources/css/find.css',
                'resources/js/pages/find.js',
                'resources/js/pricing/renewals.js',
                'resources/js/pages/tools.js',
            ],
            refresh: true,
            fonts: [
                google('Manrope', {
                    weights: ['400..800'],
                    subsets: ['cyrillic', 'latin'],
                    optimizedFallbacks: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
