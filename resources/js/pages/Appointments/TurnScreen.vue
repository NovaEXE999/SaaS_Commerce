<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { ref } from 'vue';
import { Card, CardContent } from '@/components/ui/card';
import { Circle } from '@lucide/vue';

const props = defineProps<{
    businessId: number;
    initialAppointments: any[];
}>();

const appointments = ref(props.initialAppointments);

/**
 * El evento solo trae el id y el estado de la cita. La pantalla recarga la
 * lista por Inertia para mantener los datos completos fuera del WebSocket.
 */
useEcho(
    `business.${props.businessId}.turns`,
    'TurnUpdated',
    () => {
        router.reload({
            only: ['initialAppointments'],
            onSuccess: (page) => {
                appointments.value = page.props.initialAppointments as any[];
            },
        });
    },
    [props.businessId],
);
</script>

<template>
    <Head title="Turnero en Vivo" />

    <div class="flex min-h-screen flex-col bg-[#111113] px-8 py-10 text-white lg:px-16">
        <header class="mx-auto flex w-full max-w-6xl items-center justify-between border-b border-white/10 pb-6">
            <div>
                <p class="text-sm font-medium tracking-wide text-white/55">EN ATENCIÓN</p>
                <h1 class="mt-1 text-4xl font-semibold tracking-tight lg:text-5xl">Turnos actuales</h1>
            </div>
            <Circle class="size-3 fill-emerald-400 text-emerald-400" aria-label="Turnero conectado" />
        </header>

        <div class="mx-auto grid w-full max-w-6xl flex-1 grid-cols-1 content-center gap-5 py-10 md:grid-cols-2">
            <Card v-for="(app, index) in appointments" :key="app.id"
                  class="border-white/10 bg-white/5 text-white shadow-none"
                  :class="{ 'border-white/35 bg-white/10': index === 0 }"
            >
                <CardContent class="flex flex-col items-center justify-center gap-4 p-10 text-center lg:p-12">
                    <div class="text-xl text-white/60">{{ app.user.name }}</div>
                    <div class="text-5xl font-semibold tracking-tight lg:text-6xl">{{ app.customer.name }}</div>
                    <div class="mt-2 text-sm font-semibold uppercase tracking-[0.16em] text-emerald-300">
                        {{ app.status }}
                    </div>
                </CardContent>
            </Card>

            <div v-if="appointments.length === 0" class="col-span-full self-center py-20 text-center">
                <p class="text-2xl font-medium text-white/70">No hay turnos en espera.</p>
                <p class="mt-2 text-base text-white/45">La pantalla se actualizará automáticamente cuando llegue una cita.</p>
            </div>
        </div>
    </div>
</template>
