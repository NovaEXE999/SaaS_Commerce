<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import PrimaryCta from '@/components/marketing/PrimaryCta.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import ChromeFeatureCard from '@/components/marketing/ChromeFeatureCard.vue';
import { useReveal } from '@/composables/useReveal';
import {
    BarChart3,
    Bell,
    BellRing,
    Boxes,
    ClipboardCheck,
    Gift,
    Monitor,
    Package,
    Receipt,
    ScanLine,
    Scissors,
    ShieldCheck,
    Store,
    TrendingUp,
    Users,
    NotebookPen,
} from '@lucide/vue';

const props = defineProps<{
    stats: {
        businesses: number;
        appointments: number;
        points: number;
    };
}>();

const navLinks = [
    { label: 'Producto', href: '#producto' },
    { label: 'Rubros', href: '#rubros' },
    { label: 'Cómo funciona', href: '#como-funciona' },
];

// Cada rubro se explica con su beneficio real, no con una lista genérica
// de features. El visitante necesita decidir "¿esto es para mí?" antes
// de ver el software.
const verticals = [
    {
        icon: Store,
        name: 'Tiendas y minimarkets',
        headline: 'Caja rápida, inventario que nunca te contradice.',
        body: 'Registra ventas en segundos. El stock se descuenta solo y te avisa antes de quedarte sin existencias. Cada cliente acumula puntos que vuelven como recompra.',
        points: ['POS con comprobante de pago', 'Alertas de stock mínimo', 'Fidelización por puntos'],
    },
    {
        icon: NotebookPen,
        name: 'Papelerías',
        headline: 'Todo el catálogo de la temporada, ordenado.',
        body: 'Útiles, papelería y material escolar en un solo catálogo. Controla existencias por producto y mira qué se está vendiendo antes de reponer.',
        points: ['Catálogo por categorías', 'Stock por temporada escolar', 'Ventas trazables'],
    },
    {
        icon: Scissors,
        name: 'Barberías y salones',
        headline: 'La agenda se llena sola mientras tú cortas.',
        body: 'Tus clientes reservan por su cuenta, recibes recordatorios por WhatsApp y el turnero se actualiza en la TV del salón en tiempo real.',
        points: ['Reserva online 24/7', 'Turnero en vivo para TV', 'Recordatorios por WhatsApp'],
    },
];

const capabilities = [
    {
        icon: ScanLine,
        title: 'Punto de venta',
        body: 'Registra una venta en segundos con pago en efectivo, transferencia o tarjeta, siempre trazable.',
    },
    {
        icon: Package,
        title: 'Inventario con alertas',
        body: 'Umbral de stock configurable por producto. El sistema te avisa antes de quedarte sin nada.',
    },
    {
        icon: Gift,
        title: 'Fidelización por puntos',
        body: 'Tus clientes acumulan 1 punto por cada $5.000 y lo canjean por descuento. Vuelven solos.',
    },
    {
        icon: Bell,
        title: 'Recordatorios automáticos',
        body: 'Avisos por WhatsApp 1 día, 1 hora y 10 minutos antes de cada cita, sin que nadie los escriba a mano.',
    },
    {
        icon: BarChart3,
        title: 'Dashboard financiero',
        body: 'Ventas de hoy contra ayer y la tendencia de la semana, en una sola pantalla.',
    },
    {
        icon: Monitor,
        title: 'Turnero en tiempo real',
        body: 'Pantalla para TV sincronizada en vivo con la agenda de tu barbería o salón.',
    },
    {
        icon: Receipt,
        title: 'Auditoría de cada operación',
        body: 'Cancelaciones justificadas y comprobantes de transferencia quedan en una bandeja de supervisión.',
    },
    {
        icon: ShieldCheck,
        title: 'Multinegocio real',
        body: 'Cada negocio tiene su propio panel, su catálogo y sus clientes. Los datos nunca se mezclan.',
    },
];

const steps = [
    {
        step: '01',
        title: 'Registra tu negocio',
        body: 'Elige tu rubro y crea tu cuenta en menos de dos minutos.',
    },
    {
        step: '02',
        title: 'Carga tu catálogo',
        body: 'Sube productos con precio y stock, o servicios con duración.',
    },
    {
        step: '03',
        title: 'Empieza a vender',
        body: 'Abre el panel y opera. Todo lo demás se configura solo.',
    },
];

/**
 * Contenido de la tarjeta cromo. Cada fila nombra una capacidad concreta:
 * la tarjeta es el argumento de cierre del hero, así que tiene que
 * decir qué resuelve, no repetir la lista de features de abajo.
 */
const traceability = {
    icon: TrendingUp,
    title: 'Trazabilidad total',
    description: 'Todo lo que pasa en tu negocio, en un solo panel.',
    items: [
        { icon: Boxes, label: 'Ventas e inventario sincronizados al instante' },
        { icon: BellRing, label: 'Alertas de stock mínimo configurables' },
        { icon: Users, label: 'Clientes y puntos de fidelización' },
        { icon: ClipboardCheck, label: 'Agenda con auditoría y justificaciones' },
        { icon: BarChart3, label: 'Reportes financieros de 7 días' },
    ],
};

const { target: heroTarget, isVisible: heroVisible } = useReveal();
const { target: vertTarget, isVisible: vertVisible } = useReveal();
const { target: capTarget, isVisible: capVisible } = useReveal();
const { target: stepTarget, isVisible: stepVisible } = useReveal();

const formattedPoints = computed(() =>
    new Intl.NumberFormat('es-CO').format(props.stats.points),
);
</script>

<template>
    <Head title="NovaSaaS — Control total para tu negocio" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <MarketingHeader :links="navLinks" />

        <!-- ============================================================
             Hero
             ============================================================ -->
        <section class="relative overflow-hidden">
            <!-- Auroras de fondo: la profundidad viene de luz, no de bordes -->
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-aurora"
            ></div>
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-px hairline-b"
            ></div>

            <!--
              Hero a dos columnas: el argumento a la izquierda y la tarjeta
              cromo a la derecha. La tarjeta es el ancla visual del bloque:
              su acabado translúcido contrasta con el fondo claro y muestra
              la marca antes de que el visitante lea una sola palabra.
            -->
            <div
                class="mx-auto grid w-full max-w-6xl gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-[1.1fr_1fr] lg:items-center lg:gap-16"
            >
                <div
                    ref="heroTarget"
                    class="reveal flex flex-col items-start gap-7"
                    :class="heroVisible && 'reveal-visible'"
                >
                    <!-- Estado vivo -->
                    <div
                        class="inline-flex items-center gap-2 rounded-full bg-card px-3.5 py-1.5 text-[13px] shadow-soft ring-1 ring-border"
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
                            {{
                                props.stats.businesses
                            }}
                            {{
                                props.stats.businesses === 1
                                    ? 'negocio operando'
                                    : 'negocios operando'
                            }}
                        </span>
                    </div>

                    <!-- Titular -->
                    <h1
                        class="max-w-4xl text-[40px] font-semibold leading-[1.05] tracking-[-0.03em] sm:text-[56px] lg:text-[72px]"
                    >
                        Control total.
                        <span class="block text-muted-foreground">
                            Crecimiento exponencial.
                        </span>
                    </h1>

                    <p
                        class="max-w-2xl text-[17px] leading-relaxed text-muted-foreground sm:text-[21px]"
                    >
                        La plataforma que le da trazabilidad total a tu
                        negocio. Cada venta, cada producto y cada cita quedan
                        registrados, medidos y bajo control.
                    </p>

                    <div class="pt-2">
                        <PrimaryCta secondary-label="Ver cómo funciona" />
                    </div>

                <!-- Pruebas sociales -->
                <dl
                    class="reveal mt-2 grid w-full max-w-xl grid-cols-3 gap-6 border-t border-border/70 pt-8"
                    :class="heroVisible && 'reveal-visible'"
                    style="--stagger-index: 2"
                >
                    <div class="flex flex-col gap-1">
                        <dt class="sr-only">Negocios</dt>
                        <dd
                            class="text-[28px] font-semibold tabular-nums tracking-tight"
                        >
                            {{ props.stats.businesses }}
                        </dd>
                        <dd
                            class="text-[13px] leading-snug text-muted-foreground"
                        >
                            Negocios registrados
                        </dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="sr-only">Citas</dt>
                        <dd
                            class="text-[28px] font-semibold tabular-nums tracking-tight"
                        >
                            {{ props.stats.appointments }}
                        </dd>
                        <dd
                            class="text-[13px] leading-snug text-muted-foreground"
                        >
                            Citas gestionadas
                        </dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="sr-only">Puntos</dt>
                        <dd
                            class="text-[28px] font-semibold tabular-nums tracking-tight"
                        >
                            {{ formattedPoints }}
                        </dd>
                        <dd
                            class="text-[13px] leading-snug text-muted-foreground"
                        >
                            Puntos otorgados
                        </dd>
                    </div>
                </dl>
                </div>

                <!-- Tarjeta cromo: el ancla visual del hero -->
                <ChromeFeatureCard
                    :icon="traceability.icon"
                    :title="traceability.title"
                    :description="traceability.description"
                    :items="traceability.items"
                />
            </div>
        </section>

        <!-- ============================================================
             Rubros
             ============================================================ -->
        <section
            id="rubros"
            class="relative scroll-mt-20 border-t border-border/60 bg-muted/30"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-24 md:px-8 md:py-32"
            >
                <SectionHeading
                    eyebrow="Rubros"
                    title="Un sistema, tres formas de crecer"
                    description="El menú, el panel y las herramientas se adaptan solos al rubro que registres. No pagas por un producto que no usas."
                />

                <div
                    ref="vertTarget"
                    class="reveal mt-16 grid gap-5 md:grid-cols-3"
                    :class="vertVisible && 'reveal-visible'"
                >
                    <article
                        v-for="(vertical, index) in verticals"
                        :key="vertical.name"
                        class="group flex flex-col gap-5 rounded-2xl border border-border/70 bg-card p-7 shadow-soft transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-1 hover:shadow-lift"
                        :style="{ '--stagger-index': index }"
                    >
                        <div
                            class="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <component :is="vertical.icon" class="size-5" />
                        </div>

                        <div class="flex flex-col gap-2.5">
                            <h3 class="text-[19px] font-semibold tracking-tight">
                                {{ vertical.name }}
                            </h3>
                            <p
                                class="text-[17px] font-medium leading-snug tracking-tight"
                            >
                                {{ vertical.headline }}
                            </p>
                        </div>

                        <p
                            class="text-[15px] leading-relaxed text-muted-foreground"
                        >
                            {{ vertical.body }}
                        </p>

                        <ul class="mt-auto flex flex-col gap-2.5 pt-2">
                            <li
                                v-for="point in vertical.points"
                                :key="point"
                                class="flex items-start gap-2.5 text-[14px]"
                            >
                                <span
                                    class="mt-[3px] flex size-4 shrink-0 items-center justify-center rounded-full bg-success/12 text-success"
                                >
                                    <svg
                                        viewBox="0 0 12 12"
                                        class="size-2.5"
                                        fill="none"
                                    >
                                        <path
                                            d="M2.5 6.2l2.3 2.3 4.7-4.9"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        />
                                    </svg>
                                </span>
                                <span class="text-muted-foreground">
                                    {{ point }}
                                </span>
                            </li>
                        </ul>
                    </article>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Producto
             ============================================================ -->
        <section
            id="producto"
            class="relative scroll-mt-20 border-t border-border/60"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-24 md:px-8 md:py-32"
            >
                <SectionHeading
                    eyebrow="Producto"
                    title="Todo lo que tu negocio necesita, en un panel"
                    description="Operación diaria, fidelización y supervisión en una sola plataforma. Todo incluido desde el primer día."
                />

                <div
                    ref="capTarget"
                    class="reveal mt-16 grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-4"
                    :class="capVisible && 'reveal-visible'"
                >
                    <div
                        v-for="(capability, index) in capabilities"
                        :key="capability.title"
                        class="flex flex-col gap-3"
                        :style="{ '--stagger-index': index % 4 }"
                    >
                        <div
                            class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        >
                            <component
                                :is="capability.icon"
                                class="size-[18px]"
                            />
                        </div>
                        <h3
                            class="text-[16px] font-semibold tracking-tight"
                        >
                            {{ capability.title }}
                        </h3>
                        <p
                            class="text-[14px] leading-relaxed text-muted-foreground"
                        >
                            {{ capability.body }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Cómo funciona
             ============================================================ -->
        <section
            id="como-funciona"
            class="relative scroll-mt-20 border-t border-border/60 bg-muted/30"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-24 md:px-8 md:py-32"
            >
                <SectionHeading
                    eyebrow="Cómo funciona"
                    title="De cero a operando en tres pasos"
                    description="Sin migrar tu Excel ni instalar nada en tu computador."
                />

                <div
                    ref="stepTarget"
                    class="reveal mt-16 grid gap-5 md:grid-cols-3"
                    :class="stepVisible && 'reveal-visible'"
                >
                    <div
                        v-for="(item, index) in steps"
                        :key="item.step"
                        class="flex flex-col gap-4 rounded-2xl border border-border/70 bg-card p-7 shadow-soft"
                        :style="{ '--stagger-index': index }"
                    >
                        <span
                            class="text-[13px] font-semibold tabular-nums tracking-[0.14em] text-primary"
                        >
                            {{ item.step }}
                        </span>
                        <h3
                            class="text-[21px] font-semibold tracking-tight"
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
             CTA final
             ============================================================ -->
        <section class="relative overflow-hidden border-t border-border/60">
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-aurora-strong"
            ></div>

            <div
                class="mx-auto flex w-full max-w-3xl flex-col items-center gap-6 px-5 py-28 text-center md:px-8 md:py-36"
            >
                <img
                    src="/images/nova-logo.png"
                    alt="NovaSaaS"
                    class="h-16 w-auto drop-shadow-lg dark:invert"
                />
                <h2
                    class="text-[32px] font-semibold leading-[1.1] tracking-[-0.025em] sm:text-[44px] lg:text-[56px]"
                >
                    Tu negocio, con todo bajo control.
                </h2>
                <p
                    class="max-w-xl text-[17px] leading-relaxed text-muted-foreground sm:text-[19px]"
                >
                    Crea tu cuenta, configura tu catálogo y empieza a vender con
                    trazabilidad total desde el primer día.
                </p>
                <div class="pt-2">
                    <PrimaryCta />
                </div>
            </div>
        </section>

        <MarketingFooter />
    </div>
</template>