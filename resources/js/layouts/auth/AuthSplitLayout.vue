<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { home } from '@/routes';

const page = usePage();
const name = page.props.name;

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="grid min-h-dvh bg-background lg:grid-cols-[minmax(0,0.9fr)_minmax(420px,0.7fr)]"
    >
        <div
            class="relative hidden overflow-hidden border-r border-white/10 bg-[#1d1d1f] p-12 text-white lg:flex"
        >
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top_left,_rgba(255,255,255,0.12),_transparent_52%)]" />
            <Link
                :href="home()"
                class="relative z-20 flex items-center text-sm font-semibold tracking-tight"
            >
                <img src="/images/nova-logo.png" alt="NovaSaaS" class="mr-2 h-8 w-auto drop-shadow-sm" />
                {{ name }}
            </Link>
            <div class="relative z-20 mt-auto max-w-md pb-8">
                <p class="text-sm font-medium text-white/70">Operación diaria, sin fricción.</p>
                <p class="mt-3 text-3xl font-semibold leading-tight tracking-tight">Ventas, agenda y caja en un solo lugar.</p>
                <p class="mt-5 text-sm leading-6 text-white/65">Mantén tu negocio en movimiento con información clara y herramientas diseñadas para el trabajo real.</p>
            </div>
        </div>
        <div class="flex items-center px-6 py-10 sm:px-10 lg:px-16">
            <div
                class="mx-auto flex w-full max-w-[420px] flex-col justify-center gap-8"
            >
                <div class="flex flex-col gap-2">
                    <h1 class="text-2xl font-semibold tracking-tight" v-if="title">
                        {{ title }}
                    </h1>
                    <p class="text-sm text-muted-foreground" v-if="description">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
