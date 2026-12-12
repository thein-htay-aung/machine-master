import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/cold-store-chart.js', 'resources/js/room-monitoring-chart.js', 'resources/js/fuel-rate-chart.js', 'resources/js/machine-usage-chart.js', 'resources/js/repair-form.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
