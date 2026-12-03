<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-8 bg-background p-6 md:p-10"
    >
        <div class="flex w-full max-w-md flex-col gap-6">
            <Link
                :href="home()"
                class="flex items-center gap-2 self-center font-medium"
            >
                <div class="flex items-center justify-center">
                    <img src="/images/nova-logo.png" alt="NovaSaaS" class="h-12 w-auto drop-shadow" />
                </div>
            </Link>

            <div class="flex flex-col gap-6">
                <Card class="rounded-2xl border-border/80 bg-card/85 shadow-float">
                    <CardHeader class="px-8 pt-8 pb-0 text-left sm:px-10">
                        <CardTitle class="text-2xl font-semibold tracking-tight">{{ title }}</CardTitle>
                        <CardDescription>
                            {{ description }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="px-8 py-8 sm:px-10">
                        <slot />
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
