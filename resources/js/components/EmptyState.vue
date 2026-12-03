<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    description: string;
    icon?: Component;
}>();
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div v-if="icon" class="mb-4 flex size-10 items-center justify-center rounded-xl bg-muted text-muted-foreground">
            <component :is="icon" class="size-5" />
        </div>
        <h2 class="text-base font-semibold tracking-tight text-foreground">{{ title }}</h2>
        <p class="mt-1 max-w-sm text-sm leading-6 text-muted-foreground">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5"><slot name="action" /></div>
    </div>
</template>
