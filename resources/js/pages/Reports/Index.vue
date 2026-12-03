<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import {
    ArrowDownToLine,
    BarChart3,
    CalendarDays,
    CircleAlert,
    FileText,
    Printer,
    Receipt,
    TrendingDown,
    Users,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PageHeader from '@/components/PageHeader.vue';
import { useReveal } from '@/composables/useReveal';
import { index as reportsIndex, summary, exportMethod } from '@/routes/reports';
import { print as printSale, pdf as pdfSale } from '@/routes/invoices/sale';
import { print as printService, pdf as pdfService } from '@/routes/invoices/service';

type PeriodOption = {
    value: string;
    label: string;
    labelRango: string;
};

const props = defineProps<{
    period: string;
    periodosDisponibles: PeriodOption[];
    rango: { desde: string; hasta: string; etiqueta: string };
    timezone: string;
    resumen: {
        ingresos: number;
        ingresosProductos: number;
        ingresosServicios: number;
        egresos: number;
        cantidadVentas: number;
        cantidadServicios: number;
        ticketPromedio: number;
        descuentos: number;
        puntosCanjeados: number;
        cancelaciones: number;
        reagendamientos: number;
        valorNoCobrado: number;
        puntosOtorgados: number;
        auditorias: number;
        neto: number;
        ticketPromedioFormatted: string;
    };
    serie: Array<{ fecha: string; etiqueta: string; ingresos: number; egresos: number; neto: number; ventas: number }>;
    topClientes: Array<{ cliente: string; telefono: string | null; ventas: number; total: number }>;
    topServicios: Array<{ servicio: string; citas: number; total: number }>;
    ventas: Array<{
        id: number;
        fecha: string;
        tipo: string;
        cliente: string;
        metodo: string;
        total: number;
        tiene_pdf: boolean;
    }>;
    citas: Array<{
        id: number;
        inicio: string;
        cliente: string;
        servicio: string;
        estado: string;
        precio: number;
        tiene_pdf: boolean;
    }>;
    categoriasPendientes: string[];
}>();

const formatCurrency = (amount: number) =>
    new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(amount ?? 0);

const selectedPeriod = ref(props.period);
const desde = ref(props.rango.desde);
const hasta = ref(props.rango.hasta);
const isPersonalizado = computed(() => selectedPeriod.value === 'personalizado');

watch([selectedPeriod, desde, hasta], () => {
    router.get(
        reportsIndex.url(),
        {
            period: selectedPeriod.value,
            from: isPersonalizado.value ? desde.value : undefined,
            to: isPersonalizado.value ? hasta.value : undefined,
        },
        { preserveScroll: true, replace: true },
    );
});

/**
 * Parámetros de consulta del periodo vigente.
 *
 * Se construye una sola vez y se reutiliza en todas las descargas: si cada
 * URL calculase su propio query, el resumen diario y las cinco exportaciones
 * podrían llegar al backend con periodos distintos al que muestra la pantalla.
 */
const periodQuery = computed(() => {
    const query: Record<string, string> = { period: selectedPeriod.value };

    if (isPersonalizado.value) {
        query.from = desde.value;
        query.to = hasta.value;
    }

    return query;
});

/** Construye la URL de exportación del conjunto pedido. */
const exportUrl = (tipo: string) =>
    tipo === 'summary'
        ? summary.url({ query: periodQuery.value })
        : exportMethod.url(tipo, { query: periodQuery.value });

const exportaciones = computed(() => [
    {
        tipo: 'ventas',
        label: 'Ventas',
        description: 'Cada venta con su cliente, método de pago, descuento y total.',
    },
    {
        tipo: 'citas',
        label: 'Citas y servicios',
        description: 'Agenda del periodo con estado, precio y justificación.',
    },
    {
        tipo: 'auditoria',
        label: 'Auditoría',
        description: 'Bitácora completa con valor anterior, nuevo e IP.',
    },
    {
        tipo: 'canjes',
        label: 'Canjes de puntos',
        description: 'Puntos redimidos y el descuento que generaron.',
    },
    {
        tipo: 'servicios',
        label: 'Ranking de servicios',
        description: 'Servicios más vendidos por facturación.',
    },
]);

// Altura de la gráfica proporcional al máximo, no absoluta: así los
// periodos con importes grandes no aplastan los días sin ventas.
const chartMax = computed(() =>
    Math.max(1, ...props.serie.map((punto) => punto.ingresos)),
);

const { target: ventasTarget, isVisible: ventasVisible } = useReveal();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Reportes', href: reportsIndex.url() },
        ],
    },
});
</script>

<template>
    <Head title="Reportes y Exportaciones" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        <!-- ============================================================
             Encabezado + selector de periodo
             ============================================================ -->
        <div class="flex flex-col gap-4">
            <PageHeader title="Reportes" description="Cifras, exportaciones y comprobantes del periodo seleccionado." />

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex flex-col gap-2 sm:w-56">
                    <Label for="periodo">Periodo</Label>
                    <Select v-model="selectedPeriod">
                        <SelectTrigger id="periodo">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in props.periodosDisponibles"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                            <SelectItem value="personalizado">
                                Personalizado
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div
                    v-if="isPersonalizado"
                    class="flex flex-col gap-2 sm:w-40"
                >
                    <Label for="desde">Desde</Label>
                    <Input id="desde" v-model="desde" type="date" />
                </div>
                <div
                    v-if="isPersonalizado"
                    class="flex flex-col gap-2 sm:w-40"
                >
                    <Label for="hasta">Hasta</Label>
                    <Input id="hasta" v-model="hasta" type="date" />
                </div>

                <div class="sm:ml-auto">
                    <Badge variant="outline" class="gap-1.5 rounded-full py-1.5">
                        <CalendarDays class="size-3.5" />
                        {{ props.rango.etiqueta }}
                    </Badge>
                </div>
            </div>
        </div>

        <!-- ============================================================
             Cifras
             ============================================================ -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">Ingresos totales</span>
                    <TrendingDown class="size-4 rotate-180 text-muted-foreground" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight">
                    {{ formatCurrency(props.resumen.ingresos) }}
                </span>
                <span class="text-xs text-muted-foreground">
                    {{ props.resumen.cantidadVentas }} ventas ·
                    ticket {{ formatCurrency(props.resumen.ticketPromedio) }}
                </span>
            </div>

            <div class="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">De productos</span>
                    <Receipt class="size-4 text-muted-foreground" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight">
                    {{ formatCurrency(props.resumen.ingresosProductos) }}
                </span>
                <span class="text-xs text-muted-foreground">
                    Caja del punto de venta
                </span>
            </div>

            <div class="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">De servicios</span>
                    <BarChart3 class="size-4 text-muted-foreground" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight">
                    {{ formatCurrency(props.resumen.ingresosServicios) }}
                </span>
                <span class="text-xs text-muted-foreground">
                    {{ props.resumen.cantidadServicios }} citas completadas
                </span>
            </div>

            <div class="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">Fidelización</span>
                    <Users class="size-4 text-muted-foreground" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight">
                    {{ formatCurrency(props.resumen.descuentos) }}
                </span>
                <span class="text-xs text-muted-foreground">
                    {{ props.resumen.puntosCanjeados }} pts canjeados ·
                    {{ props.resumen.puntosOtorgados }} pts otorgados
                </span>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-2 rounded-2xl border border-border/70 bg-card p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">Egresos registrados</span>
                    <TrendingDown class="size-4 text-destructive" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight text-destructive">
                    {{ formatCurrency(props.resumen.egresos) }}
                </span>
                <span class="text-xs text-muted-foreground">Solo movimientos registrados en el libro mayor.</span>
            </div>
            <div class="flex flex-col gap-2 rounded-2xl border border-primary/30 bg-primary/5 p-5 shadow-soft">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">Resultado neto</span>
                    <BarChart3 class="size-4 text-primary" />
                </div>
                <span class="text-2xl font-semibold tabular-nums tracking-tight">
                    {{ formatCurrency(props.resumen.neto) }}
                </span>
                <span class="text-xs text-muted-foreground">Ingresos menos egresos registrados.</span>
            </div>
        </div>

        <!-- Aviso de alcance: lo que el reporte todavía no cubre -->
        <div
            class="flex items-start gap-3 rounded-2xl border border-warning/30 bg-warning/8 p-4"
        >
            <CircleAlert class="mt-0.5 size-4 shrink-0 text-warning" />
            <div class="text-sm">
                <p class="font-medium">
                    Este reporte descuenta los egresos registrados.
                </p>
                <p class="text-muted-foreground">
                    {{ props.categoriasPendientes.join(', ') }} todavía no se
                    registran en la plataforma, así que no aparecen en las
                    exportaciones ni en el resultado neto.
                </p>
            </div>
        </div>

        <!-- ============================================================
             Gráfica de la serie
             ============================================================ -->
        <div class="flex flex-col gap-4 rounded-2xl border border-border/70 bg-card p-6 shadow-soft">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-semibold tracking-tight">
                    Ingresos por día
                </h3>
                <span class="text-xs text-muted-foreground">
                    {{ props.serie.length }} días
                </span>
            </div>

            <div
                v-if="props.serie.length"
                class="flex h-40 items-end gap-1"
                role="img"
                aria-label="Ingresos por día"
            >
                <div
                    v-for="punto in props.serie"
                    :key="punto.fecha"
                    class="group relative flex-1"
                >
                    <div
                        class="w-full rounded-t bg-primary/85 transition-all duration-300 hover:bg-primary"
                        :style="{
                            height: `${
                                punto.ingresos > 0
                                    ? Math.max(4, (punto.ingresos / chartMax) * 150)
                                    : 2
                            }px`,
                        }"
                    ></div>

                    <div
                        class="pointer-events-none absolute -top-11 left-1/2 z-10 hidden -translate-x-1/2 whitespace-nowrap rounded-lg bg-foreground px-2.5 py-1.5 text-[11px] font-medium text-background shadow-float group-hover:block"
                    >
                        {{ punto.etiqueta }} · {{ formatCurrency(punto.ingresos) }}
                    </div>
                </div>
            </div>

            <p v-else class="py-8 text-center text-sm text-muted-foreground">
                No hay datos en el periodo seleccionado.
            </p>
        </div>

        <!-- ============================================================
             Exportaciones CSV
             ============================================================ -->
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold tracking-tight">
                        Exportar a CSV
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        Archivos compatibles con Excel, con el periodo
                        seleccionado.
                    </p>
                </div>

                <a :href="exportUrl('summary')" download>
                    <Button variant="outline" class="rounded-full">
                        <ArrowDownToLine class="size-4" />
                        Resumen diario
                    </Button>
                </a>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <div
                    v-for="item in exportaciones"
                    :key="item.tipo"
                    class="flex flex-col gap-3 rounded-2xl border border-border/70 bg-card p-5"
                >
                    <div class="flex flex-1 flex-col gap-1.5">
                        <span class="text-sm font-medium">{{ item.label }}</span>
                        <span class="text-xs leading-relaxed text-muted-foreground">
                            {{ item.description }}
                        </span>
                    </div>
                    <a :href="exportUrl(item.tipo)" download>
                        <Button
                            variant="outline"
                            size="sm"
                            class="w-full rounded-full"
                        >
                            <ArrowDownToLine class="size-4" />
                            Descargar CSV
                        </Button>
                    </a>
                </div>
            </div>
        </div>

        <!-- ============================================================
             Tablas
             ============================================================ -->
        <div
            ref="ventasTarget"
            class="reveal flex flex-col gap-4"
            :class="ventasVisible && 'reveal-visible'"
        >
            <!-- Ventas con factura -->
            <div class="flex flex-col gap-3">
                <h3 class="text-base font-semibold tracking-tight">
                    Ventas del periodo
                </h3>

                <div
                    class="overflow-x-auto rounded-xl border border-border bg-card"
                >
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="hairline-b bg-muted/40 text-left">
                                <th class="px-4 py-3 font-medium text-muted-foreground">N.º</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Fecha</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Tipo</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Cliente</th>
                                <th class="px-4 py-3 text-right font-medium text-muted-foreground">Total</th>
                                <th class="px-4 py-3 text-right font-medium text-muted-foreground">Factura</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="venta in props.ventas"
                                :key="venta.id"
                                class="border-b last:border-0"
                            >
                                <td class="px-4 py-3 tabular-nums text-muted-foreground">
                                    {{ String(venta.id).padStart(6, '0') }}
                                </td>
                                <td class="px-4 py-3 tabular-nums text-muted-foreground">
                                    {{ venta.fecha }}
                                </td>
                                <td class="px-4 py-3">
                                    <Badge variant="secondary" class="text-xs">
                                        {{ venta.tipo }}
                                    </Badge>
                                </td>
                                <td class="px-4 py-3">{{ venta.cliente }}</td>
                                <td class="px-4 py-3 text-right font-medium tabular-nums">
                                    {{ formatCurrency(venta.total) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <Link
                                            :href="printSale.url(venta.id)"
                                            target="_blank"
                                            :aria-label="`Ver factura de la venta ${venta.id}`"
                                        >
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Ver factura imprimible"
                                            >
                                                <Printer class="size-4" />
                                            </Button>
                                        </Link>
                                        <Link
                                            :href="pdfSale.url(venta.id)"
                                            :aria-label="`Descargar PDF de la venta ${venta.id}`"
                                        >
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Descargar PDF"
                                            >
                                                <FileText class="size-4" />
                                            </Button>
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="props.ventas.length === 0">
                                <td colspan="6" class="px-4 py-10 text-center text-muted-foreground">
                                    No hay ventas registradas en este periodo.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Citas con comprobante -->
            <div class="flex flex-col gap-3">
                <h3 class="text-base font-semibold tracking-tight">
                    Citas y servicios
                </h3>

                <div
                    class="overflow-x-auto rounded-xl border border-border bg-card"
                >
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="hairline-b bg-muted/40 text-left">
                                <th class="px-4 py-3 font-medium text-muted-foreground">N.º</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Inicio</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Cliente</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Servicio</th>
                                <th class="px-4 py-3 font-medium text-muted-foreground">Estado</th>
                                <th class="px-4 py-3 text-right font-medium text-muted-foreground">Precio</th>
                                <th class="px-4 py-3 text-right font-medium text-muted-foreground">Comprobante</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="cita in props.citas"
                                :key="cita.id"
                                class="border-b last:border-0"
                            >
                                <td class="px-4 py-3 tabular-nums text-muted-foreground">
                                    {{ String(cita.id).padStart(6, '0') }}
                                </td>
                                <td class="px-4 py-3 tabular-nums text-muted-foreground">
                                    {{ cita.inicio }}
                                </td>
                                <td class="px-4 py-3">{{ cita.cliente }}</td>
                                <td class="px-4 py-3">{{ cita.servicio }}</td>
                                <td class="px-4 py-3">
                                    <Badge
                                        :variant="
                                            cita.estado === 'completada'
                                                ? 'default'
                                                : cita.estado === 'cancelada'
                                                  ? 'destructive'
                                                  : 'secondary'
                                        "
                                        class="text-xs capitalize"
                                    >
                                        {{ cita.estado }}
                                    </Badge>
                                </td>
                                <td class="px-4 py-3 text-right font-medium tabular-nums">
                                    {{ formatCurrency(cita.precio) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <Link
                                            :href="printService.url(cita.id)"
                                            target="_blank"
                                        >
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Ver comprobante imprimible"
                                            >
                                                <Printer class="size-4" />
                                            </Button>
                                        </Link>
                                        <Link :href="pdfService.url(cita.id)">
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Descargar PDF"
                                            >
                                                <FileText class="size-4" />
                                            </Button>
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="props.citas.length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-muted-foreground">
                                    No hay citas en este periodo.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============================================================
             Rankings
             ============================================================ -->
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="flex flex-col gap-3 rounded-2xl border border-border/70 bg-card p-6 shadow-soft">
                <h3 class="text-base font-semibold tracking-tight">
                    Mejores clientes
                </h3>
                <ol class="flex flex-col gap-3">
                    <li
                        v-for="(cliente, index) in props.topClientes"
                        :key="cliente.cliente + index"
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span class="flex min-w-0 items-center gap-3">
                            <span class="w-5 shrink-0 text-xs tabular-nums text-muted-foreground">
                                {{ index + 1 }}
                            </span>
                            <span class="truncate">{{ cliente.cliente }}</span>
                        </span>
                        <span class="shrink-0 tabular-nums text-muted-foreground">
                            {{ cliente.ventas }} · {{ formatCurrency(cliente.total) }}
                        </span>
                    </li>
                    <li
                        v-if="props.topClientes.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        Sin compras de clientes en el periodo.
                    </li>
                </ol>
            </div>

            <div class="flex flex-col gap-3 rounded-2xl border border-border/70 bg-card p-6 shadow-soft">
                <h3 class="text-base font-semibold tracking-tight">
                    Servicios más vendidos
                </h3>
                <ol class="flex flex-col gap-3">
                    <li
                        v-for="(servicio, index) in props.topServicios"
                        :key="servicio.servicio"
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <span class="flex min-w-0 items-center gap-3">
                            <span class="w-5 shrink-0 text-xs tabular-nums text-muted-foreground">
                                {{ index + 1 }}
                            </span>
                            <span class="truncate">{{ servicio.servicio }}</span>
                        </span>
                        <span class="shrink-0 tabular-nums text-muted-foreground">
                            {{ servicio.citas }} · {{ formatCurrency(servicio.total) }}
                        </span>
                    </li>
                    <li
                        v-if="props.topServicios.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        Sin servicios prestados en el periodo.
                    </li>
                </ol>
            </div>
        </div>

        <!-- Pérdidas por cancelación -->
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="flex flex-col gap-1.5 rounded-2xl border border-border/70 bg-card p-5">
                <span class="text-sm text-muted-foreground">Cancelaciones</span>
                <span class="text-xl font-semibold tabular-nums">
                    {{ props.resumen.cancelaciones }}
                </span>
            </div>
            <div class="flex flex-col gap-1.5 rounded-2xl border border-border/70 bg-card p-5">
                <span class="text-sm text-muted-foreground">Reagendamientos</span>
                <span class="text-xl font-semibold tabular-nums">
                    {{ props.resumen.reagendamientos }}
                </span>
            </div>
            <div class="flex flex-col gap-1.5 rounded-2xl border border-border/70 bg-card p-5">
                <span class="text-sm text-muted-foreground">Valor no cobrado</span>
                <span class="text-xl font-semibold tabular-nums">
                    {{ formatCurrency(props.resumen.valorNoCobrado) }}
                </span>
            </div>
        </div>
    </div>
</template>
