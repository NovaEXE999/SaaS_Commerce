<script setup lang="ts">
/**
 * Encabezado de sección para landings: eyebrow + título + descripción.
 *
 * Apple usa títulos muy grandes con tracking tightness y un solo
 * párrafo de apoyo. Este componente fija esa proporción en los tres
 * landings para que no se desalineen entre sí.
 */
type Props = {
    eyebrow?: string;
    title: string;
    description?: string;
    /** Alineación del bloque. */
    align?: 'left' | 'center';
};

const props = withDefaults(defineProps<Props>(), {
    eyebrow: '',
    description: '',
    align: 'center',
});
</script>

<template>
    <div
        class="flex flex-col gap-4"
        :class="
            props.align === 'center'
                ? 'mx-auto max-w-2xl text-center items-center'
                : 'items-start max-w-2xl'
        "
    >
        <p
            v-if="props.eyebrow"
            class="eyebrow text-[11px] tracking-[0.16em] text-primary"
        >
            {{ props.eyebrow }}
        </p>
        <h2
            class="text-[32px] font-semibold leading-[1.1] tracking-[-0.025em] sm:text-[40px] lg:text-[48px]"
        >
            {{ props.title }}
        </h2>
        <p
            v-if="props.description"
            class="text-[17px] leading-relaxed text-muted-foreground sm:text-[19px]"
        >
            {{ props.description }}
        </p>
    </div>
</template>