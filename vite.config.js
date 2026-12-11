import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/responsive.css',  // add this
                'resources/js/app.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        // Bind to all interfaces so the dev server is reachable
        // when running locally. On staging you should never run
        // `npm run dev` — use `npm run build` instead.
        host: '0.0.0.0',
        hmr: {
            host: '127.0.0.1',
        },
        // Allow CORS from your staging domain when dev server is used
        cors: {
            origin: [
                /https?:\/\/localhost(:\d+)?$/,
                /https?:\/\/127\.0\.0\.1(:\d+)?$/,
                /https?:\/\/.*\.staging-workhub\.com$/,
            ],
        },
    },
});