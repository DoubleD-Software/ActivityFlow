import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/upload.js',
                'resources/js/statistics.js',
                'resources/js/consent-scanner.js',
                'resources/js/pdf.js',
                'resources/js/sepa-qr.js',
                'resources/js/code-pattern.js',
                'resources/css/filament/admin/theme.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
