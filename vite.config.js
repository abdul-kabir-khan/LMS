import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            /*
             * No remote font provider here on purpose.
             *
             * `laravel-vite-plugin`'s font helpers (google/bunny) download the
             * font CSS and files during `vite build`, which made every image
             * build depend on an external host: a bunny.net timeout failed the
             * Docker build outright. The UI uses a system font stack instead,
             * so builds are hermetic and no third-party request is made at
             * runtime. Re-introduce a webfont with the `local()` or
             * `fontsource()` provider, which reads from node_modules.
             */
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
