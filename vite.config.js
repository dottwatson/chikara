import { readdirSync } from 'node:fs';
import { defineConfig } from 'vite';

const skins = readdirSync(new URL('./resources/css/skins', import.meta.url))
    .filter((file) => file.endsWith('.css'))
    .sort()
    .map((file) => `resources/css/skins/${file}`);

export default defineConfig({
    base: './',
    publicDir: false,
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        manifest: 'manifest.json',
        rollupOptions: {
            input: [
                'resources/css/chikara.css',
                'resources/js/chikara.js',
                'resources/css/datatables.css',
                'resources/js/datatables.js',
                'resources/css/bootstrap.css',
                ...skins,
            ],
        },
    },
});
