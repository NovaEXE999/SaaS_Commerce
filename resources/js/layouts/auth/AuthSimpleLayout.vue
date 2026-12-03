<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Check } from '@lucide/vue';
import { home } from '@/routes';

/**
 * Layout de las pantallas de autenticación.
 *
 * Apple pone el producto en pantalla completa al lado del formulario: la
 * persona aterriza en login y ve el software, no solo un formulario. El
 * panel de la izquierda es fijo; en móvil se colapsa para dar todo el
 * ancho al formulario, que es lo que se usa en ese tamaño.
 */
defineProps<{
    title?: string;
    description?: string;
}>();

const highlights = [
    'Ventas, inventario y agenda en un solo panel',
    'Alertas de stock antes de quedarte sin nada',
    'Cada negocio con sus datos aislados',
];

const year = computed(() => new Date().getFullYear());
</script>

<template>
    <div class="grid min-h-svh lg:grid-cols-2">
        <!-- Panel de marca -->
        <aside class="relative hidden overflow-hidden bg-zinc-950 lg:flex lg:flex-col">
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_70%_50%_at_30%_0%,hsl(0_0%_100%/0.14),transparent_70%)]"
            ></div>
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_60%_45%_at_85%_85%,hsl(0_0%_100%/0.07),transparent_70%)]"
            ></div>

            <div class="relative flex h-full flex-col justify-between p-12">
                <!-- Marca -->
                <Link href="/" class="flex items-center gap-2.5">
                    <img
                        src="/images/nova-logo.png"
                        alt="NovaSaaS"
                        class="h-9 w-auto brightness-0 invert"
                    />
                    <span class="text-[15px] font-semibold tracking-tight text-white">
                        NovaSaaS
                    </span>
                </Link>

                <!-- Mensaje -->
                <div class="flex flex-col gap-6">
                    <h2 class="max-w-sm text-[40px] font-semibold leading-[1.08] tracking-[-0.028em] text-white">
                        Tu negocio, con todo bajo control.
                    </h2>

                    <ul class="flex flex-col gap-3">
                        <li
                            v-for="item in highlights"
                            :key="item"
                            class="flex items-start gap-3 text-[15px] leading-snug text-white/70"
                        >
                            <span
                                class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full bg-white/15 text-white"
                            >
                                <Check class="size-2.5" :stroke-width="3" />
                            </span>
                            {{ item }}
                        </li>
                    </ul>
                </div>

                <!-- Pie -->
                <p class="text-[13px] text-white/40">
                    © {{ year }} NovaSaaS
                </p>
            </div>
        </aside>

        <!-- Formulario -->
        <main class="relative flex flex-col items-center justify-center gap-8 overflow-hidden bg-background px-6 py-12 md:px-10">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_65%_45%_at_55%_0%,hsl(233_82%_70%/0.1),transparent_72%)]"></div>
            <div class="flex w-full max-w-sm flex-col gap-8">
                <!-- Marca en móvil -->
                <Link
                    href="/"
                    class="flex flex-col items-center gap-3 md:hidden"
                >
                    <img
                        src="/images/nova-logo.png"
                        alt="NovaSaaS"
                        class="h-11 w-auto"
                    />
                </Link>

                <div class="relative flex flex-col gap-2 text-center">
                    <h1
                        v-if="title"
                        class="text-[26px] font-semibold tracking-tight"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-[15px] leading-relaxed text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>

                <div class="relative rounded-2xl border border-border/80 bg-card/85 p-6 shadow-float sm:p-8">
                    <slot />
                </div>
            </div>

            <!-- Volver al inicio -->
            <Link
                href="/"
                class="relative inline-flex items-center gap-1.5 text-[13px] text-muted-foreground transition-colors duration-300 hover:text-foreground"
            >
                <ArrowLeft class="size-3.5" />
                Volver al inicio
            </Link>
        </main>
    </div>
</template>
