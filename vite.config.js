import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from 'tailwindcss'
import flareSourcemapUploader from '@flareapp/vite';
import fs from 'fs';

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
        flareSourcemapUploader({
            key: 'zUKxLuLu568IhI1XL3uJDprYdM74p2Wk'
        }),
    ],
    resolve: {
        alias: {
            vue: 'vue/dist/vue.esm-bundler.js',
        },
    },
    css: {
        postcss: {
            plugins: [tailwindcss],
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
