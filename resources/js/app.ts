import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { configureEcho } from '@laravel/echo-vue';

import VueApexCharts from 'vue3-apexcharts';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'NovaSaaS';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // Landings públicas a ancho completo, sin sidebar de la app
            case name === 'Welcome' || name === 'WelcomePlatform' || name === 'WelcomeBusiness':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.use(VueApexCharts);
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        // Grafito para que la barra de carga no introduzca un color
        // distinto al de la paleta.
        color: '#6E6E73',
    },
});

// Marca el documento comoJavascript activo. Las animaciones `reveal`
// empiezan ocultas en CSS, así que sin esta clase el contenido sería
// invisible para quien navega sin JS o si el bundle falla al cargar.
document.documentElement.classList.add('js');

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
