<script setup lang="ts">
import { Head, useHttp, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import {
    ArrowLeft,
    BellRing,
    Check,
    CheckCircle,
    Clock,
    Phone,
    Scissors,
    ShieldCheck,
    Sparkles,
    User,
} from '@lucide/vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { useReveal } from '@/composables/useReveal';

const props = defineProps<{
    barbershop: {
        id: number;
        name: string;
        type: string;
    };
    barbers: Array<{ id: number; name: string }>;
    services: Array<{
        id: number;
        name: string;
        description: string | null;
        price: string;
        duration_minutes: number | null;
    }>;
    bookableDays: Array<{
        value: string;
        label: string;
        long: string;
        is_today: boolean;
    }>;
    timezone: string;
}>();

const navLinks = [
    { label: 'Servicios', href: '#servicios' },
    { label: 'Reservar', href: '#reservar' },
    { label: 'Cómo funciona', href: '#como-funciona' },
];

const bookingSuccess = ref(false);

// Paso actual del asistente: 1 servicio · 2 profesional · 3 horario · 4 datos.
const step = ref(1);

const form = useForm({
    business_id: props.barbershop.id,
    customer_name: '',
    customer_phone: '',
    user_id: '',
    service_id: '',
    start_time: '',
});

const selectedService = computed(() =>
    props.services.find((service) => String(service.id) === form.service_id),
);

const selectedBarber = computed(() =>
    props.barbers.find((barber) => String(barber.id) === form.user_id),
);

const selectedDay = computed(() =>
    props.bookableDays.find((day) => day.value === selectedDate.value),
);

const formatPrice = (value: string | number) => {
    const amount = typeof value === 'number' ? value : parseFloat(value ?? 0);
    return isNaN(amount) ? '$0' : `$${amount.toLocaleString('es-CO')}`;
};

const formatDuration = (minutes: number | null) =>
    minutes ? `${minutes} min` : '30 min';

/*
  Las etiquetas de hora llegan ya formateadas por el servidor con la zona
  del negocio, así que no se reinterpretan en el cliente: hacerlo aquí
  volvería a introducir el desfase que el backend ya resolvió.
*/
const selectedDate = ref(props.bookableDays[0]?.value ?? '');

/**
 * Cupos del profesional y día elegidos.
 *
 * `useHttp` hace la petición sin disparar una visita Inertia: el asistente
 * pide disponibilidad al cambiar de profesional o de día y la página no se
 * recarga ni pierde el scroll. Los datos viajan en el formulario, y la
 * respuesta queda en `slots.response`.
 */
const slots = useHttp<
    {
        business_id: number;
        user_id: string;
        date: string;
        service_id: string;
    },
    { slots: Array<{ value: string; label: string }> }
>({
    business_id: props.barbershop.id,
    user_id: '',
    date: selectedDate.value,
    service_id: '',
});

const availableSlots = computed(() => slots.response?.slots ?? []);

const loadSlots = () => {
    if (!form.user_id || !selectedDate.value) {
        return;
    }

    // Se escriben los datos en el formulario y `get()` los envía.
    slots.user_id = form.user_id;
    slots.date = selectedDate.value;
    slots.service_id = form.service_id;

    slots.get('/public-availability');
};

// Cambia de profesional o de día → recarga cupos y limpia la hora elegida,
// que ya no corresponde a la nueva selección.
watch([() => form.user_id, selectedDate], () => {
    form.start_time = '';
    loadSlots();
});

// Los cupos dependen de la duración del servicio: si cambia, se recalculan.
watch(() => form.service_id, () => {
    form.start_time = '';
    loadSlots();
});

const canAdvance = computed(() => {
    if (step.value === 1) {
        return form.service_id !== '';
    }

    if (step.value === 2) {
        return form.user_id !== '';
    }

    if (step.value === 3) {
        return form.start_time !== '';
    }

    return form.customer_name !== '' && form.customer_phone !== '';
});

const next = () => {
    if (!canAdvance.value) {
        return;
    }

    step.value = Math.min(step.value + 1, 4);

    // Lleva el foco al inicio del panel para que el lector de pantalla
    // y el teclado acompañen el avance del asistente.
    nextTick(() => {
        document.getElementById('booking-panel')?.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest',
        });
    });
};

const back = () => {
    step.value = Math.max(step.value - 1, 1);
};

const submitBooking = () => {
    form.post('/public-booking', {
        preserveScroll: true,
        onSuccess: () => {
            bookingSuccess.value = true;
            step.value = 1;
            form.reset('customer_name', 'customer_phone', 'user_id', 'service_id', 'start_time');
            setTimeout(() => {
                bookingSuccess.value = false;
            }, 8000);
        },
    });
};

const { target: servicesTarget, isVisible: servicesVisible } = useReveal();
const { target: howTarget, isVisible: howVisible } = useReveal();

const stepsSummary = computed(() => [
    { label: 'Servicio', value: selectedService.value?.name ?? '—' },
    { label: 'Profesional', value: selectedBarber.value?.name ?? '—' },
    { label: 'Fecha', value: selectedDay.value?.long ?? '—' },
    {
        label: 'Hora',
        // Se lee la etiqueta del cupo elegido, no el ISO: el ISO viene en
        // UTC y convertirlo en el navegador lo correría unas horas.
        value:
            availableSlots.value.find(
                (slot) => slot.value === form.start_time,
            )?.label ?? '—',
    },
]);
</script>

<template>
    <Head :title="`Reservar en ${props.barbershop.name}`" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <MarketingHeader
            :brand="props.barbershop.name"
            :links="navLinks"
            show-turnero
        />

        <!-- ============================================================
             Hero + Asistente
             ============================================================ -->
        <section class="relative overflow-hidden">
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-aurora"
            ></div>

            <div
                class="mx-auto grid w-full max-w-6xl gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-[1fr_480px]"
            >
                <!-- Columna narrativa -->
                <div class="flex flex-col justify-center gap-7">
                    <div
                        class="inline-flex w-fit items-center gap-2 rounded-full bg-card px-3.5 py-1.5 text-[13px] shadow-soft ring-1 ring-border"
                    >
                        <span class="relative flex size-1.5">
                            <span
                                class="absolute inline-flex size-full animate-ping rounded-full bg-success opacity-75"
                            ></span>
                            <span
                                class="relative inline-flex size-1.5 rounded-full bg-success"
                            ></span>
                        </span>
                        <span class="text-muted-foreground">
                            Agenda abierta
                            <template v-if="props.barbers.length">
                                · {{ props.barbers.length }}
                                {{
                                    props.barbers.length === 1
                                        ? 'profesional'
                                        : 'profesionales'
                                }}
                            </template>
                        </span>
                    </div>

                    <h1
                        class="text-[40px] font-semibold leading-[1.05] tracking-[-0.03em] sm:text-[56px] lg:text-[64px]"
                    >
                        Reserva tu turno
                        <span class="block text-muted-foreground">
                            sin hacer fila.
                        </span>
                    </h1>

                    <p
                        class="max-w-lg text-[17px] leading-relaxed text-muted-foreground sm:text-[21px]"
                    >
                        Elige tu servicio, tu profesional y el horario que mejor
                        te venga. Te enviamos recordatorios por WhatsApp para
                        que no se te pase.
                    </p>

                    <!-- Garantías -->
                    <ul class="flex flex-col gap-3.5">
                        <li
                            v-for="(benefit, index) in [
                                'Sin costo de reserva',
                                'Confirmación inmediata',
                                'Recordatorios 24 h antes',
                                'Puedes llamar si necesitas cambiar',
                            ]"
                            :key="index"
                            class="flex items-center gap-3 text-[15px]"
                        >
                            <span
                                class="flex size-5 shrink-0 items-center justify-center rounded-full bg-success/12 text-success"
                            >
                                <Check class="size-3" :stroke-width="2.5" />
                            </span>
                            <span class="text-muted-foreground">
                                {{ benefit }}
                            </span>
                        </li>
                    </ul>
                </div>

                <!-- ====================================================
                     Asistente de reserva
                     ==================================================== -->
                <div
                    id="booking-panel"
                    class="scroll-mt-24 lg:sticky lg:top-24 lg:self-start"
                >
                    <div
                        class="flex flex-col gap-6 rounded-3xl border border-border/70 bg-card p-6 shadow-float sm:p-8"
                    >
                        <!-- Encabezado del asistente -->
                        <div class="flex flex-col gap-4">
                            <div class="flex items-center justify-between">
                                <h2
                                    class="text-[20px] font-semibold tracking-tight"
                                >
                                    Reservar cita
                                </h2>
                                <span
                                    class="text-[13px] tabular-nums text-muted-foreground"
                                >
                                    Paso {{ step }} de 4
                                </span>
                            </div>

                            <!-- Progreso -->
                            <div
                                class="flex items-center gap-1.5"
                                role="progressbar"
                                :aria-valuenow="step"
                                aria-valuemin="1"
                                aria-valuemax="4"
                            >
                                <span
                                    v-for="index in 4"
                                    :key="index"
                                    class="h-1 flex-1 rounded-full transition-colors duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                                    :class="
                                        index <= step
                                            ? 'bg-primary'
                                            : 'bg-border'
                                    "
                                ></span>
                            </div>
                        </div>

                        <!-- Confirmación -->
                        <div
                            v-if="bookingSuccess"
                            class="flex items-start gap-3 rounded-2xl bg-success/10 p-4 ring-1 ring-success/25"
                        >
                            <CheckCircle
                                class="mt-0.5 size-5 shrink-0 text-success"
                            />
                            <div class="text-[14px] leading-relaxed">
                                <p class="font-semibold">
                                    ¡Cita confirmada!
                                </p>
                                <p class="text-muted-foreground">
                                    Te enviamos los detalles y los recordatorios
                                    por WhatsApp.
                                </p>
                            </div>
                        </div>

                        <form @submit.prevent="submitBooking">
                            <!-- Paso 1: servicio -->
                            <fieldset v-if="step === 1" class="flex flex-col gap-3">
                                <legend class="sr-only">Elige tu servicio</legend>

                                <label
                                    v-for="service in props.services"
                                    :key="service.id"
                                    class="group flex cursor-pointer items-start gap-3 rounded-2xl border p-4 transition-all duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
                                    :class="
                                        form.service_id === String(service.id)
                                            ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                            : 'border-border hover:border-border hover:bg-muted/40'
                                    "
                                >
                                    <input
                                        v-model="form.service_id"
                                        type="radio"
                                        name="service"
                                        :value="String(service.id)"
                                        class="sr-only"
                                    />
                                    <span
                                        class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded-full border-2 transition-colors"
                                        :class="
                                            form.service_id === String(service.id)
                                                ? 'border-primary'
                                                : 'border-border'
                                        "
                                    >
                                        <span
                                            v-if="
                                                form.service_id === String(service.id)
                                            "
                                            class="size-2 rounded-full bg-primary"
                                        ></span>
                                    </span>

                                    <span class="flex flex-1 flex-col gap-0.5">
                                        <span
                                            class="flex items-baseline justify-between gap-3"
                                        >
                                            <span
                                                class="text-[15px] font-medium"
                                            >
                                                {{ service.name }}
                                            </span>
                                            <span
                                                class="shrink-0 text-[15px] font-semibold tabular-nums"
                                            >
                                                {{ formatPrice(service.price) }}
                                            </span>
                                        </span>
                                        <span
                                            v-if="service.description"
                                            class="text-[13px] leading-snug text-muted-foreground"
                                        >
                                            {{ service.description }}
                                        </span>
                                        <span
                                            class="mt-1 flex items-center gap-1 text-[12px] text-muted-foreground"
                                        >
                                            <Clock class="size-3" />
                                            {{
                                                formatDuration(
                                                    service.duration_minutes,
                                                )
                                            }}
                                        </span>
                                    </span>
                                </label>

                                <p
                                    v-if="form.errors.service_id"
                                    class="text-[13px] text-destructive"
                                >
                                    {{ form.errors.service_id }}
                                </p>
                            </fieldset>

                            <!-- Paso 2: profesional -->
                            <fieldset v-else-if="step === 2" class="flex flex-col gap-3">
                                <legend class="sr-only">
                                    Elige tu profesional
                                </legend>

                                <label
                                    v-for="barber in props.barbers"
                                    :key="barber.id"
                                    class="flex cursor-pointer items-center gap-3 rounded-2xl border p-4 transition-all duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
                                    :class="
                                        form.user_id === String(barber.id)
                                            ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                            : 'border-border hover:bg-muted/40'
                                    "
                                >
                                    <input
                                        v-model="form.user_id"
                                        type="radio"
                                        name="barber"
                                        :value="String(barber.id)"
                                        class="sr-only"
                                    />
                                    <span
                                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-[13px] font-semibold"
                                    >
                                        {{
                                            barber.name
                                                .charAt(0)
                                                .toUpperCase()
                                        }}
                                    </span>
                                    <span class="text-[15px] font-medium">
                                        {{ barber.name }}
                                    </span>
                                    <Check
                                        v-if="
                                            form.user_id === String(barber.id)
                                        "
                                        class="ml-auto size-4 text-primary"
                                    />
                                </label>

                                <p
                                    v-if="form.errors.user_id"
                                    class="text-[13px] text-destructive"
                                >
                                    {{ form.errors.user_id }}
                                </p>
                            </fieldset>

                            <!-- Paso 3: día y hora -->
                            <fieldset v-else-if="step === 3" class="flex flex-col gap-5">
                                <legend class="sr-only">
                                    Elige día y hora
                                </legend>

                                <div class="flex flex-col gap-2.5">
                                    <Label>Día</Label>
                                    <div
                                        class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1"
                                    >
                                        <button
                                            v-for="day in props.bookableDays"
                                            :key="day.value"
                                            type="button"
                                            class="flex shrink-0 flex-col items-center gap-0.5 rounded-xl border px-3.5 py-2.5 text-[13px] font-medium capitalize transition-all duration-300"
                                            :class="
                                                selectedDate === day.value
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border hover:bg-muted/50'
                                            "
                                            @click="selectedDate = day.value"
                                        >
                                            <span>{{ day.label }}</span>
                                            <span
                                                class="text-[11px] font-normal opacity-70"
                                            >
                                                {{
                                                    day.is_today
                                                        ? 'Hoy'
                                                        : ''
                                                }}
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                <div class="flex flex-col gap-2.5">
                                    <Label>Hora disponible</Label>

                                    <!-- Esqueleto mientras llegan los cupos -->
                                    <div
                                        v-if="slots.processing"
                                        class="grid grid-cols-4 gap-2"
                                    >
                                        <Skeleton
                                            v-for="index in 8"
                                            :key="index"
                                            class="h-10 w-full rounded-xl"
                                        />
                                    </div>

                                    <div
                                        v-else-if="availableSlots.length"
                                        class="grid grid-cols-4 gap-2"
                                    >
                                        <button
                                            v-for="slot in availableSlots"
                                            :key="slot.value"
                                            type="button"
                                            class="rounded-xl border px-2 py-2.5 text-[13px] font-medium tabular-nums transition-all duration-300"
                                            :class="
                                                form.start_time === slot.value
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border hover:border-primary hover:text-primary'
                                            "
                                            @click="form.start_time = slot.value"
                                        >
                                            {{ slot.label }}
                                        </button>
                                    </div>

                                    <div
                                        v-else
                                        class="rounded-xl border border-dashed border-border py-8 text-center"
                                    >
                                        <Clock
                                            class="mx-auto size-6 text-muted-foreground"
                                        />
                                        <p
                                            class="mt-2 text-[14px] text-muted-foreground"
                                        >
                                            No quedan cupos este día.
                                            <button
                                                type="button"
                                                class="text-primary underline underline-offset-4"
                                                @click="step = 2"
                                            >
                                                Cambiar profesional
                                            </button>
                                            o elige otra fecha.
                                        </p>
                                    </div>

                                    <p
                                        v-if="form.errors.start_time"
                                        class="text-[13px] text-destructive"
                                    >
                                        {{ form.errors.start_time }}
                                    </p>
                                </div>
                            </fieldset>

                            <!-- Paso 4: datos -->
                            <fieldset v-else class="flex flex-col gap-4">
                                <legend class="sr-only">
                                    Tus datos de contacto
                                </legend>

                                <div
                                    v-if="
                                        form.errors.customer_name ||
                                            form.errors.customer_phone
                                    "
                                    class="rounded-xl bg-destructive/8 p-3 ring-1 ring-destructive/25"
                                >
                                    <p
                                        v-if="form.errors.customer_name"
                                        class="text-[13px] text-destructive"
                                    >
                                        {{
                                            form.errors.customer_name
                                        }}
                                    </p>
                                    <p
                                        v-if="form.errors.customer_phone"
                                        class="text-[13px] text-destructive"
                                    >
                                        {{
                                            form.errors.customer_phone
                                        }}
                                    </p>
                                </div>

                                <div class="flex flex-col gap-2">
                                    <Label for="customer_name">
                                        Nombre completo
                                    </Label>
                                    <div class="relative">
                                        <User
                                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                        />
                                        <Input
                                            id="customer_name"
                                            v-model="form.customer_name"
                                            required
                                            autocomplete="name"
                                            placeholder="¿Cómo te llamamos?"
                                            class="h-11 rounded-xl pl-9"
                                        />
                                    </div>
                                </div>

                                <div class="flex flex-col gap-2">
                                    <Label for="customer_phone">
                                        Teléfono / WhatsApp
                                    </Label>
                                    <div class="relative">
                                        <Phone
                                            class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                        />
                                        <Input
                                            id="customer_phone"
                                            v-model="form.customer_phone"
                                            required
                                            type="tel"
                                            inputmode="tel"
                                            autocomplete="tel"
                                            placeholder="300 123 4567"
                                            class="h-11 rounded-xl pl-9"
                                        />
                                    </div>
                                    <p
                                        class="text-[12px] leading-snug text-muted-foreground"
                                    >
                                        Aquí te llega la confirmación y los
                                        recordatorios de la cita.
                                    </p>
                                </div>

                                <!-- Resumen -->
                                <dl
                                    class="flex flex-col gap-2 rounded-2xl bg-muted/50 p-4"
                                >
                                    <div
                                        v-for="item in stepsSummary"
                                        :key="item.label"
                                        class="flex items-baseline justify-between gap-4 text-[13px]"
                                    >
                                        <dt
                                            class="text-muted-foreground"
                                        >
                                            {{ item.label }}
                                        </dt>
                                        <dd
                                            class="truncate text-right font-medium"
                                        >
                                            {{ item.value }}
                                        </dd>
                                    </div>
                                </dl>
                            </fieldset>

                            <!-- Navegación del asistente -->
                            <div
                                class="mt-6 flex items-center gap-2.5"
                            >
                                <Button
                                    v-if="step > 1"
                                    type="button"
                                    variant="ghost"
                                    class="rounded-full"
                                    @click="back"
                                >
                                    <ArrowLeft class="size-4" />
                                    Atrás
                                </Button>

                                <Button
                                    v-if="step < 4"
                                    type="button"
                                    class="flex-1 rounded-full"
                                    :disabled="!canAdvance"
                                    @click="next"
                                >
                                    Continuar
                                </Button>

                                <Button
                                    v-else
                                    type="submit"
                                    class="flex-1 rounded-full"
                                    :disabled="
                                        form.processing || !canAdvance
                                    "
                                >
                                    <Sparkles
                                        v-if="!form.processing"
                                        class="size-4"
                                    />
                                    {{
                                        form.processing
                                            ? 'Confirmando…'
                                            : 'Confirmar reserva'
                                    }}
                                </Button>
                            </div>

                            <p
                                v-if="Object.keys(form.errors).length && step === 4"
                                class="mt-3 text-[13px] text-muted-foreground"
                            >
                                Revisa los datos marcados arriba.
                            </p>
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Servicios
             ============================================================ -->
        <section
            id="servicios"
            class="relative scroll-mt-20 border-t border-border/60 bg-muted/30"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-24 md:px-8 md:py-32"
            >
                <SectionHeading
                    eyebrow="Servicios"
                    title="Todos nuestros servicios"
                    :description="`Reserva ${props.barbershop.name} sin llamada. Elige, elige tu horario y listo.`"
                />

                <div
                    v-if="props.services.length"
                    ref="servicesTarget"
                    class="reveal mt-16 grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
                    :class="servicesVisible && 'reveal-visible'"
                >
                    <article
                        v-for="(service, index) in props.services"
                        :key="service.id"
                        class="flex flex-col gap-4 rounded-2xl border border-border/70 bg-card p-6 shadow-soft transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-1 hover:shadow-lift"
                        :style="{ '--stagger-index': index % 3 }"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <h3
                                class="text-[17px] font-semibold tracking-tight"
                            >
                                {{ service.name }}
                            </h3>
                            <span
                                class="shrink-0 text-[17px] font-semibold tabular-nums"
                            >
                                {{ formatPrice(service.price) }}
                            </span>
                        </div>

                        <p
                            v-if="service.description"
                            class="flex-1 text-[14px] leading-relaxed text-muted-foreground"
                        >
                            {{ service.description }}
                        </p>

                        <div
                            class="mt-auto flex items-center gap-1.5 pt-2 text-[13px] text-muted-foreground"
                        >
                            <Clock class="size-3.5" />
                            {{
                                formatDuration(service.duration_minutes)
                            }}
                        </div>
                    </article>
                </div>

                <div
                    v-else
                    class="mt-16 rounded-2xl border border-dashed border-border py-16 text-center"
                >
                    <Scissors
                        class="mx-auto size-8 text-muted-foreground"
                    />
                    <p
                        class="mt-3 text-[15px] text-muted-foreground"
                    >
                        Estamos cargando el catálogo de servicios.
                    </p>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Cómo funciona
             ============================================================ -->
        <section
            id="como-funciona"
            class="relative scroll-mt-20 border-t border-border/60"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-24 md:px-8 md:py-32"
            >
                <SectionHeading
                    eyebrow="Cómo funciona"
                    title="Reservar toma menos de un minuto"
                    description="Sin cuentas, sin contraseñas y sin llamadas."
                />

                <div
                    ref="howTarget"
                    class="reveal mt-16 grid gap-5 md:grid-cols-3"
                    :class="howVisible && 'reveal-visible'"
                >
                    <div
                        v-for="(item, index) in [
                            {
                                title: 'Elige tu servicio',
                                body: 'Corte, barba o el combo que prefieras. Ves el precio antes de confirmar.',
                            },
                            {
                                title: 'Elige profesional y hora',
                                body: 'Solo se muestran los horarios que están libres de verdad.',
                            },
                            {
                                title: 'Recibe tu confirmación',
                                body: 'Te llega por WhatsApp con recordatorios el día y la hora antes.',
                            },
                        ]"
                        :key="index"
                        class="flex flex-col gap-3"
                        :style="{ '--stagger-index': index }"
                    >
                        <span
                            class="text-[13px] font-semibold tabular-nums tracking-[0.14em] text-primary"
                        >
                            0{{ index + 1 }}
                        </span>
                        <h3
                            class="text-[19px] font-semibold tracking-tight"
                        >
                            {{ item.title }}
                        </h3>
                        <p
                            class="text-[15px] leading-relaxed text-muted-foreground"
                        >
                            {{ item.body }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Confianza
             ============================================================ -->
        <section class="border-t border-border/60 bg-muted/30 py-12">
            <div
                class="mx-auto flex w-full max-w-4xl flex-col items-center justify-center gap-5 px-5 text-center text-[14px] text-muted-foreground md:flex-row md:gap-10"
            >
                <span class="flex items-center gap-2">
                    <ShieldCheck class="size-4 text-primary" />
                    Tus datos no se comparten
                </span>
                <span class="flex items-center gap-2">
                    <CheckCircle class="size-4 text-primary" />
                    Reserva sin costo
                </span>
                <span class="flex items-center gap-2">
                    <BellRing class="size-4 text-primary" />
                    Recordatorios automáticos
                </span>
            </div>
        </section>

        <MarketingFooter :business-name="props.barbershop.name" />
    </div>
</template>