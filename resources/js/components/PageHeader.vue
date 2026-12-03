<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    description?: string;
    icon?: Component;
}>();
</script>

<template>
    <header class="flex flex-col gap-4 border-b border-border/80 pb-6 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <div class="flex items-center gap-2.5">
                <component v-if="icon" :is="icon" class="size-4 text-muted-foreground" />
                <h1 class="text-2xl font-semibold tracking-tight text-foreground sm:text-[28px]">{{ title }}</h1>
            </div>
            <p v-if="description" class="mt-1.5 max-w-2xl text-sm leading-6 text-muted-foreground">{{ description }}</p>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
