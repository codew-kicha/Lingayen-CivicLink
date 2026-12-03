import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    // The on-device AI's worker (resources/js/vision.worker.js) is a module, so Transformers.js can
    // load its parts on demand inside it.
    worker: {
        format: 'es',
    },
    build: {
        rollupOptions: {
            output: {
                // pdf.js's worker ships as .mjs, which some hosts (Hostinger among them) serve as
                // text/plain; browsers then refuse to run it and every PDF pre-check fails. Named
                // .js, it is served as JavaScript everywhere.
                assetFileNames: (asset) => (asset.names?.[0] ?? asset.name ?? '').endsWith('.mjs')
                    ? 'assets/[name]-[hash].js'
                    : 'assets/[name]-[hash][extname]',
            },
        },
    },
});
