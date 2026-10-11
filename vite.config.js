import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                local('Anthropic Sans', {
                    variants: [
                        { src: 'resources/css/anthropic-sans.woff2', weight: 400 },
                        { src: 'resources/css/anthropic-sans-italic.woff2', weight: 400, style: 'italic' },
                    ],
                    preload: false,
                    optimizedFallbacks: false,
                }),
                local('Anthropic Serif', {
                    variants: [
                        { src: 'resources/css/anthropic-serif.woff2', weight: 400 },
                        { src: 'resources/css/anthropic-serif-italic.woff2', weight: 400, style: 'italic' },
                    ],
                    preload: [{ weight: 400 }],
                    optimizedFallbacks: false,
                }),
                local('Anthropic Mono', {
                    variants: [{ src: 'resources/css/anthropic-mono.woff2', weight: 400 }],
                    preload: false,
                    optimizedFallbacks: false,
                }),
            ],
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
