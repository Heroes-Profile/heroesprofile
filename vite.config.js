import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from 'tailwindcss'
import flareSourcemapUploader from '@flareapp/vite';
import Components from 'unplugin-vue-components/vite';
import fs from 'fs';
import pagePieceMedia from './resources/css/pagePieceMedia.js';

// old.* hosts; present once `php artisan old-design:snapshot` has run
const oldDesign = fs.existsSync('resources/old/js/app.js')
    ? ['resources/old/css/app.css', 'resources/old/js/app.js']
    : [];

export default defineConfig({
    plugins: [
        laravel({
            input: [
                //resources/scss/style.scss',
                'resources/css/app.css',
                'resources/js/app.js',
                ...oldDesign,
            ],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        // Adds the imports for the component tags in each .vue file, so every page's chunk holds its own children.
        // Not resources/old: the old design has its own copies of the same names and registers them globally.
        Components({
            dirs: ['resources/js/components'],
            deep: true,
            directoryAsNamespace: false,
            directives: false,
            dts: false,
            exclude: [/[\\/]node_modules[\\/]/, /[\\/]resources[\\/]old[\\/]/],
        }),
        flareSourcemapUploader({
            key: 'zUKxLuLu568IhI1XL3uJDprYdM74p2Wk'
        }),
    ],
    // The old design's entries are named old-*, so CI's chunk size check can leave that frozen bundle out
    build: {
        rollupOptions: {
            output: {
                entryFileNames: (chunk) => /[\\/]resources[\\/]old[\\/]/.test(chunk.facadeModuleId ?? '')
                    ? 'assets/old-[name]-[hash].js'
                    : 'assets/[name]-[hash].js',
                // The language files (lang/*.json, loaded by app.js) are named lang-*, so CI's chunk size check can
                // leave them out
                chunkFileNames: (chunk) => /[\\/]lang[\\/][^\\/]+\.json$/.test(chunk.facadeModuleId ?? '')
                    ? 'assets/lang-[name]-[hash].js'
                    : 'assets/[name]-[hash].js',
            },
        },
    },
    // Only the Dashboard's lazy chunk imports these, so the dev server would find them late and restart mid-load
    optimizeDeps: {
        include: ['@vue-flow/core', '@vue-flow/background', '@vue-flow/minimap'],
    },
    resolve: {
        alias: [
            { find: 'vue', replacement: 'vue/dist/vue.esm-bundler.js' },
            // Zone data for 1970-2030 only (134 kB, not 732 kB); every date the site shows is 2014 or later
            { find: /^moment-timezone$/, replacement: 'moment-timezone/builds/moment-timezone-with-data-1970-2030.min.js' },
        ],
    },
    css: {
        postcss: {
            plugins: [tailwindcss, pagePieceMedia],
        },
    },
    server: {
        hmr: {
            host: 'localhost',
        },
        // Nothing the frontend imports; the tests rewrite storage's compiled views on every run
        watch: {
            ignored: ['**/vendor/**', '**/storage/**', '**/tests/**', '**/docker-compose/**', '**/public/build/**'],
        },
    }
});
