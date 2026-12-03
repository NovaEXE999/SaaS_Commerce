<script setup lang="ts">
import { Moon } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { updateAppearance } = useAppearance();

updateAppearance('dark');
</script>

<template>
    <div
        class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2"
    >
        <Moon class="size-4 text-primary" />
        <span class="text-sm font-medium">Modo oscuro activo</span>
    </div>
</template>
