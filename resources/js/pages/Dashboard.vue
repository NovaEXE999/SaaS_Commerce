<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { dashboard } from '@/routes';
import { create as salesCreate } from '@/routes/sales';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import PageHeader from '@/components/PageHeader.vue';
import { 
    ArrowUpRight, 
    ArrowDownRight, 
    Users, 
    DollarSign, 
    Calendar, 
    Activity, 
    PackageOpen,
    ShieldAlert,
    Clock,
    Award,
} from '@lucide/vue';

const props = defineProps<{
    metrics: {
        todaySales: number;
        yesterdaySales: number;
        salesChange: number;
        newCustomersCount: number;
        totalPoints: number;
        lowStockCount: number;
        auditPendingCount: number;
        chart: {
            categories: string[];
            series: Array<{
                name: string;
                data: number[];
            }>;
        };
    };
    upcomingAppointments: Array<{
        id: number;
        start_time: string;
        status: string;
        customer: { name: string };
        user: { name: string };
    }>;
    lowStockProducts: Array<{
        id: number;
        name: string;
        stock: number;
        min_stock: number;
        price: number;
    }>;
}>();

const page = usePage();
const user = computed(() => (page.props.auth as any)?.user);
const business = computed(() => user.value?.business);
const isBarber = computed(() => business.value?.type === 'barberia');
const isAdmin = computed(() => user.value?.role === 'admin');

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(amount);
};

const formatTime = (dateString: string) => {
    return new Date(dateString).toLocaleTimeString('es-CO', {
        hour: '2-digit',
        minute: '2-digit',
    });
};

/**
 * ApexCharts no acepta variables CSS en `colors`, así que hay que leer el
 * token resuelto del tema en cada render. Si el tema cambia mientras el
 * gráfico está montado, el watcher lo vuelve a pintar.
 */
const chartColors = ref({ series: '#3A3A3C', grid: '#00000014', label: '#6E6E73' });

const readChartTheme = () => {
    if (typeof window === 'undefined') {
        return;
    }

    const styles = getComputedStyle(document.documentElement);
    const token = (name: string, fallback: string) =>
        (styles.getPropertyValue(name) || '').trim() || fallback;

    chartColors.value = {
        series: token('--chart-1', '#3A3A3C'),
        grid: token('--border', '#E2E2E6'),
        label: token('--muted-foreground', '#6E6E73'),
    };
};

readChartTheme();
watch(() => props.metrics.chart.categories, readChartTheme);

const chartOptions = computed(() => ({
    chart: {
        type: 'area',
        height: 260,
        toolbar: { show: false },
        fontFamily: 'inherit',
        background: 'transparent',
        // Apex pinta con opacidad al redimensionar y deja restos del color
        // anterior; resetearlo mantiene la gráfica monocroma al rotar.
        animations: { enabled: false },
    },
    colors: [chartColors.value.series],
    fill: {
        type: 'gradient',
        gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.28,
            opacityTo: 0.02,
            stops: [0, 95, 100],
        },
    },
    stroke: {
        curve: 'smooth',
        width: 2.5,
    },
    dataLabels: {
        enabled: false,
    },
    grid: {
        borderColor: chartColors.value.grid,
        strokeDashArray: 0,
        padding: {
            left: 10,
            right: 10,
        },
    },
    xaxis: {
        categories: props.metrics.chart.categories,
        axisBorder: { show: false },
        axisTicks: { show: false },
        labels: {
            style: {
                colors: chartColors.value.label,
                fontSize: '12px',
            },
        },
    },
    yaxis: {
        labels: {
            formatter: (val: number) => `$${(val / 1000).toFixed(0)}k`,
            style: {
                colors: chartColors.value.label,
                fontSize: '12px',
            },
        },
    },
    tooltip: {
        theme: 'dark',
        y: {
            formatter: (val: number) => formatCurrency(val),
        },
    },
}));

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: dashboard.url(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Panel Principal" />

    <div class="flex h-full flex-1 flex-col gap-7 overflow-x-clip p-4 sm:p-6 lg:p-8">
        
        <PageHeader :title="`Hola, ${user?.name ?? ''}`" :description="`Resumen de ${business?.name ?? 'tu negocio'}: ventas, operación y alertas que requieren atención.`">
            <template #actions>
                <Link 
                    v-if="!isBarber" 
                    :href="salesCreate()"
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                >
                    Cobro rápido
                </Link>
                <Link 
                    v-else 
                    href="/appointments" 
                    class="inline-flex h-9 items-center justify-center rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                >
                    Agendar Cita
                </Link>
            </template>
        </PageHeader>

        <div class="grid auto-rows-min grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            
            <!-- Tarjeta 1: Gráfico Financiero de Ingresos (ApexCharts) -->
            <Card class="order-2 flex min-h-[22rem] flex-col justify-between overflow-hidden border-border/80 bg-card/85 xl:col-span-2">
                <CardHeader class="pb-1">
                    <CardTitle class="flex items-center justify-between text-base font-semibold tracking-tight">
                        Ingresos
                        <Activity class="h-4 w-4 text-muted-foreground" />
                    </CardTitle>
                    <CardDescription>
                        Rendimiento de los últimos siete días.
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex-1 pt-1">
                    <apexchart
                        type="area"
                        height="260"
                        :options="chartOptions"
                        :series="props.metrics.chart.series"
                    />
                </CardContent>
            </Card>

            <!-- Tarjeta 2: Ventas de Hoy -->
            <Card class="order-1 flex min-h-36 flex-col justify-between border-primary/45 bg-card/90">
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Ingresos de hoy</CardTitle>
                    <DollarSign class="h-4 w-4 rounded-md bg-primary/10 p-0.5 text-primary" />
                </CardHeader>
                <CardContent>
                    <div class="text-3xl font-semibold tracking-[-0.03em] text-foreground tabular-nums">{{ formatCurrency(props.metrics.todaySales) }}</div>
                    <p class="mt-2 flex items-center text-xs font-medium" :class="props.metrics.salesChange >= 0 ? 'text-green-600' : 'text-red-500'">
                        <component :is="props.metrics.salesChange >= 0 ? ArrowUpRight : ArrowDownRight" class="mr-1 h-3.5 w-3.5" />
                        {{ props.metrics.salesChange >= 0 ? '+' : '' }}{{ props.metrics.salesChange }}% respecto a ayer
                    </p>
                </CardContent>
            </Card>

            <!-- Tarjeta 3: Fidelización y Clientes -->
            <Card class="order-1 flex min-h-36 flex-col justify-between bg-card/85">
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Clientes nuevos</CardTitle>
                    <Users class="h-4 w-4 rounded-md bg-muted p-0.5 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-3xl font-semibold tracking-[-0.03em] tabular-nums">{{ props.metrics.newCustomersCount }}</div>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Altas registradas hoy.
                    </p>
                </CardContent>
            </Card>

            <Card class="order-1 flex min-h-36 flex-col justify-between bg-card/85">
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Puntos activos</CardTitle>
                    <Award class="h-4 w-4 rounded-md bg-muted p-0.5 text-muted-foreground" />
                </CardHeader>
                <CardContent>
                    <div class="text-3xl font-semibold tracking-[-0.03em] tabular-nums">{{ props.metrics.totalPoints }}</div>
                    <p class="mt-2 text-xs text-muted-foreground">Saldo de fidelización disponible.</p>
                </CardContent>
            </Card>

            <Card class="order-1 flex min-h-36 flex-col justify-between bg-card/85">
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Requiere atención</CardTitle>
                    <ShieldAlert class="h-4 w-4 rounded-md bg-warning/15 p-0.5 text-warning" />
                </CardHeader>
                <CardContent>
                    <div class="text-3xl font-semibold tracking-[-0.03em] tabular-nums">{{ isAdmin ? props.metrics.auditPendingCount : props.metrics.lowStockCount }}</div>
                    <p class="mt-2 text-xs text-muted-foreground">{{ isAdmin ? 'Registros pendientes de auditoría.' : 'Productos con stock bajo.' }}</p>
                </CardContent>
            </Card>

            <!-- Tarjeta 4: Próximas Citas (Barbería) O Inventario Crítico (Tienda/Papelería) -->
            <Card v-if="isBarber" class="order-3 bg-card/85 xl:col-span-2">
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm font-medium flex items-center gap-2">
                            <Calendar class="h-4 w-4 text-primary" />
                            Próximas citas
                        </CardTitle>
                        <CardDescription>Citas agendadas para las próximas horas.</CardDescription>
                    </div>
                    <Link href="/turnero" class="text-xs text-primary hover:underline font-medium">Ver Pantalla TV</Link>
                </CardHeader>
                <CardContent>
                    <div v-if="props.upcomingAppointments.length === 0" class="py-6 text-center text-sm text-muted-foreground">
                        No hay citas pendientes para hoy.
                    </div>
                    <div v-else class="divide-y divide-border/60">
                        <div 
                            v-for="apt in props.upcomingAppointments" 
                            :key="apt.id"
                            class="flex items-center justify-between py-3 first:pt-0 last:pb-0"
                        >
                            <div class="flex items-center gap-3">
                                <Clock class="h-4 w-4 text-muted-foreground" />
                                <div>
                                    <p class="text-sm font-medium leading-none">{{ apt.customer?.name }}</p>
                                    <p class="text-xs text-muted-foreground mt-0.5">Barbero: {{ apt.user?.name }}</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <Badge variant="secondary" class="text-xs">{{ formatTime(apt.start_time) }}</Badge>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Si es Tienda / Papelería: Productos con Bajo Stock -->
            <Card v-else class="order-3 bg-card/85 xl:col-span-2">
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm font-medium flex items-center gap-2">
                            <PackageOpen class="h-4 w-4 text-yellow-600" />
                            Inventario crítico
                        </CardTitle>
                        <CardDescription>Productos que requieren reabastecimiento pronto.</CardDescription>
                    </div>
                    <Link href="/products" class="text-xs text-primary hover:underline font-medium">Ir a Inventario</Link>
                </CardHeader>
                <CardContent>
                    <div v-if="props.lowStockProducts.length === 0" class="py-6 text-center text-sm text-muted-foreground">
                        Inventario en óptimas condiciones. Sin stock bajo.
                    </div>
                    <div v-else class="divide-y divide-border/60">
                        <div 
                            v-for="prod in props.lowStockProducts" 
                            :key="prod.id"
                            class="flex items-center justify-between py-3 text-sm first:pt-0 last:pb-0"
                        >
                            <span class="font-medium truncate max-w-[200px]">{{ prod.name }}</span>
                            <span class="text-xs font-semibold px-2 py-0.5 rounded bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-400">
                                {{ prod.stock }} disponibles
                            </span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Tarjeta 5: Alerta de Auditoría Global (Solo Visible para Administrador) -->
            <Card 
                v-if="isAdmin" 
                class="order-4 flex flex-col justify-between border-primary/25 bg-primary/5 p-5 md:flex-row md:items-center xl:col-span-4"
            >
                <div class="flex items-center gap-4">
                    <div class="rounded-lg bg-primary/10 p-3 text-primary dark:bg-primary/20 dark:text-primary">
                        <ShieldAlert class="h-6 w-6" />
                    </div>
                    <div>
                        <h4 class="text-base font-semibold">Auditoría y Supervisión de Operaciones</h4>
                        <p class="text-sm text-muted-foreground">
                            Hay {{ props.metrics.auditPendingCount }} registros entre cancelaciones de citas con justificación y comprobantes de transferencias bancarias listos para supervisión.
                        </p>
                    </div>
                </div>
                <div class="mt-3 md:mt-0">
                    <Link 
                        href="/audit" 
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary hover:text-primary/80 hover:underline"
                    >
                        Abrir Bandeja de Auditoría
                        <ArrowUpRight class="h-4 w-4" />
                    </Link>
                </div>
            </Card>
            
        </div>
    </div>
</template>
