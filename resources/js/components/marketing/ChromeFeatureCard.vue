<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Tarjeta de valor con acabado cromo translúcido.
 *
 * Reimplementa la superficie de la referencia de marca: grafito
 * translúcido con brillo diagonal, filas separadas por hairlines muy
 * tenues e iconos de plata. El brillo no es decorativo: es lo que hace
 * que un gris se lea como metal pulido en vez de como rectángulo.
 */
defineProps<{
    icon?: Component;
    title: string;
    description: string;
    /** Filas de la lista, con icono opcional por fila. */
    items: Array<{ icon?: Component; label: string }>;
}>();
</script>

<template>
    <div
        class="glass-chrome chrome-edge flex flex-col overflow-hidden rounded-2xl"
    >
        <!-- Encabezado -->
        <div class="flex items-start gap-3 p-6 pb-5">
            <div
                v-if="icon"
                class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white/90"
            >
                <component :is="icon" class="size-[18px]" />
            </div>

            <div class="flex flex-col gap-1.5">
                <h3
                    class="text-[19px] font-semibold tracking-[-0.02em] text-white"
                >
                    {{ title }}
                </h3>
                <p class="text-[14px] leading-snug text-white/55">
                    {{ description }}
                </p>
            </div>
        </div>

        <!-- Filas: el separador va en cada fila, no en el contenedor, para
             que la última quede limpia sin depender de utilidades de hijo. -->
        <ul>
            <li
                v-for="(item, index) in items"
                :key="index"
                class="chrome-divider flex items-center gap-3 px-6 py-3.5 transition-colors duration-300 last:border-b-0 hover:bg-white/[0.04]"
            >
                <component
                    :is="item.icon"
                    v-if="item.icon"
                    class="size-[18px] shrink-0 text-white/70"
                />
                <span class="text-[14px] leading-snug text-white/85">
                    {{ item.label }}
                </span>
            </li>
        </ul>
    </div>
</template>