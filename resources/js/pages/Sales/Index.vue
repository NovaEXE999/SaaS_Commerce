<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { 
    ShoppingCart, 
    Plus, 
    ExternalLink, 
    Eye, 
    Receipt, 
    CreditCard, 
    Banknote, 
    ArrowRightLeft,
    RotateCcw,
} from '@lucide/vue';
import { refund } from '@/routes/sales';

interface SaleItem {
    id: number;
    quantity: number;
    unit_price: number;
    subtotal: number;
    product: {
        id: number;
        name: string;
    };
}

interface SaleServiceItem {
    id: number;
    quantity: number;
    unit_price: number;
    subtotal: number;
    service: {
        id: number;
        name: string;
    };
}

interface Sale {
    id: number;
    total_amount: number;
    payment_method: 'efectivo' | 'transferencia' | 'tarjeta';
    payment_proof_path: string | null;
    created_at: string;
    user: {
        name: string;
    };
    customer?: {
        name: string;
    } | null;
    items: SaleItem[];
    service_items: SaleServiceItem[];
    refunds_count: number;
}

const props = defineProps<{
    sales: {
        data: Sale[];
        links: Array<{
            url: string | null;
            label: string;
            active: boolean;
        }>;
    };
    canRefund: boolean;
}>();

const selectedSale = ref<Sale | null>(null);
const isDetailModalOpen = ref(false);
const isRefundModalOpen = ref(false);
const saleToRefund = ref<Sale | null>(null);
const refundForm = useForm({ reason: '' });

const viewSaleDetail = (sale: Sale) => {
    selectedSale.value = sale;
    isDetailModalOpen.value = true;
};

const openRefundDialog = (sale: Sale) => {
    saleToRefund.value = sale;
    refundForm.reset();
    refundForm.clearErrors();
    isRefundModalOpen.value = true;
};

const submitRefund = () => {
    if (!saleToRefund.value) {
        return;
    }

    refundForm.post(refund.url(saleToRefund.value), {
        onSuccess: () => {
            isRefundModalOpen.value = false;
            isDetailModalOpen.value = false;
        },
    });
};

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(amount);
};

const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleString('es-CO', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
};

const itemSummary = (sale: Sale) => {
    const products = sale.items?.length ?? 0;
    const services = sale.service_items?.length ?? 0;

    return [
        products > 0 ? `${products} producto${products === 1 ? '' : 's'}` : null,
        services > 0 ? `${services} servicio${services === 1 ? '' : 's'}` : null,
    ].filter(Boolean).join(' · ');
};
</script>

<template>
    <Head title="Historial de Ventas" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        <PageHeader title="Ventas" description="Consulta transacciones, tickets emitidos y comprobantes de pago.">
            <template #actions>
                <Link href="/sales/create">
                <Button class="gap-2">
                    <Plus class="h-4 w-4" />
                    Nuevo cobro
                </Button>
                </Link>
            </template>
        </PageHeader>

        <!-- Tabla de Ventas -->
        <Card>
            <CardHeader>
                <CardTitle class="text-lg">Transacciones Realizadas</CardTitle>
                <CardDescription>
                    Listado cronológico de ventas efectuadas en tu negocio.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <EmptyState
                    v-if="props.sales.data.length === 0"
                    :icon="ShoppingCart"
                    title="Aún no hay ventas registradas"
                    description="Abre Cobro rápido para procesar la primera transacción y generar el ticket correspondiente."
                >
                    <template #action>
                        <Link href="/sales/create"><Button size="sm">Abrir Cobro rápido</Button></Link>
                    </template>
                </EmptyState>
                <div v-else class="space-y-4">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead class="w-[90px]">Ticket #</TableHead>
                                <TableHead>Fecha y Hora</TableHead>
                                <TableHead>Cajero / Vendedor</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Método de Pago</TableHead>
                                <TableHead>Ítems</TableHead>
                                <TableHead>Total Cobrado</TableHead>
                                <TableHead class="text-right">Detalle</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="sale in props.sales.data" :key="sale.id">
                                <TableCell class="font-medium tabular-nums">#{{ sale.id }}</TableCell>
                                <TableCell class="text-sm">{{ formatDate(sale.created_at) }}</TableCell>
                                <TableCell class="font-medium">{{ sale.user?.name }}</TableCell>
                                <TableCell class="text-sm text-muted-foreground">{{ sale.customer?.name ?? 'Cliente ocasional' }}</TableCell>
                                <TableCell>
                                    <Badge 
                                        :variant="sale.payment_method === 'efectivo' ? 'secondary' : sale.payment_method === 'transferencia' ? 'outline' : 'default'"
                                        class="capitalize flex w-fit items-center gap-1.5"
                                    >
                                        <Banknote v-if="sale.payment_method === 'efectivo'" class="h-3 w-3 text-green-600" />
                                        <ArrowRightLeft v-else-if="sale.payment_method === 'transferencia'" class="h-3 w-3 text-muted-foreground" />
                                        <CreditCard v-else class="h-3 w-3" />
                                        {{ sale.payment_method }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="text-sm text-muted-foreground">
                                    {{ itemSummary(sale) }}
                                </TableCell>
                                <TableCell class="font-semibold tabular-nums">
                                    {{ formatCurrency(sale.total_amount) }}
                                </TableCell>
                                <TableCell class="text-right">
                                    <div class="flex justify-end gap-2">
                                        <Badge v-if="sale.refunds_count > 0" variant="destructive">Devuelta</Badge>
                                        <Button variant="ghost" size="sm" class="gap-1" @click="viewSaleDetail(sale)">
                                            <Eye class="h-4 w-4" />
                                            Ver Ticket
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>

                    <!-- Paginación -->
                    <div v-if="props.sales.links.length > 3" class="flex justify-center gap-1 pt-4">
                        <template v-for="(link, key) in props.sales.links" :key="key">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                class="px-3 py-1 text-sm rounded border transition-colors"
                                :class="link.active ? 'bg-primary text-primary-foreground border-primary font-bold' : 'hover:bg-muted text-foreground'"
                                v-html="link.label"
                            />
                            <span v-else class="px-3 py-1 text-sm text-muted-foreground" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Modal de Detalle de Ticket -->
        <Dialog v-model:open="isDetailModalOpen">
            <DialogContent class="sm:max-w-[550px]" v-if="selectedSale">
                <DialogHeader>
                    <DialogTitle class="flex items-center justify-between">
                        <span>Detalle de Venta #{{ selectedSale.id }}</span>
                        <span class="text-lg font-semibold tabular-nums">{{ formatCurrency(selectedSale.total_amount) }}</span>
                    </DialogTitle>
                    <DialogDescription>
                        Emitido por {{ selectedSale.user?.name }} el {{ formatDate(selectedSale.created_at) }}
                        · Cliente: {{ selectedSale.customer?.name ?? 'Cliente ocasional' }}
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 py-2">
                    <!-- Resumen del Pago -->
                    <div class="flex items-center justify-between p-3 rounded-lg bg-muted/40 text-sm">
                        <span>Método de pago: <strong class="capitalize">{{ selectedSale.payment_method }}</strong></span>
                        <div v-if="selectedSale.payment_proof_path">
                            <a 
                                :href="`/storage/${selectedSale.payment_proof_path}`" 
                                target="_blank"
                                class="inline-flex items-center gap-1 text-xs text-primary hover:underline font-semibold"
                            >
                                <ExternalLink class="h-3.5 w-3.5" />
                                Ver Comprobante Adjunto
                            </a>
                        </div>
                    </div>

                    <!-- Lista de Ítems Vendidos -->
                    <div class="border rounded-md overflow-hidden">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Concepto</TableHead>
                                    <TableHead class="text-center">Cant.</TableHead>
                                    <TableHead class="text-right">P. Unitario</TableHead>
                                    <TableHead class="text-right">Subtotal</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="item in selectedSale.items" :key="item.id">
                                    <TableCell class="font-medium">{{ item.product?.name ?? 'Producto' }}</TableCell>
                                    <TableCell class="text-center">{{ item.quantity }}</TableCell>
                                    <TableCell class="text-right">{{ formatCurrency(item.unit_price) }}</TableCell>
                                    <TableCell class="text-right font-semibold">{{ formatCurrency(item.subtotal) }}</TableCell>
                                </TableRow>
                                <TableRow v-for="item in selectedSale.service_items" :key="`service-${item.id}`">
                                    <TableCell class="font-medium">{{ item.service?.name ?? 'Servicio directo' }}</TableCell>
                                    <TableCell class="text-center">{{ item.quantity }}</TableCell>
                                    <TableCell class="text-right">{{ formatCurrency(item.unit_price) }}</TableCell>
                                    <TableCell class="text-right font-semibold">{{ formatCurrency(item.subtotal) }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>

                    <div class="flex items-center justify-between border-t pt-4 text-base font-semibold">
                        <span>Total de la Transacción:</span>
                        <span class="text-xl tabular-nums">{{ formatCurrency(selectedSale.total_amount) }}</span>
                    </div>
                    <Button
                        v-if="canRefund && selectedSale.refunds_count === 0"
                        variant="destructive"
                        class="w-full gap-2"
                        @click="openRefundDialog(selectedSale)"
                    >
                        <RotateCcw class="h-4 w-4" /> Registrar devolución total
                    </Button>
                    <p v-else-if="selectedSale.refunds_count > 0" class="text-center text-sm font-medium text-destructive">
                        Esta venta ya fue devuelta.
                    </p>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isRefundModalOpen">
            <DialogContent class="sm:max-w-[460px]">
                <DialogHeader>
                    <DialogTitle>Confirmar devolución</DialogTitle>
                    <DialogDescription>
                        Se registrará un contramovimiento y se repondrá el stock de los productos de la venta.
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-4 py-2" @submit.prevent="submitRefund">
                    <div class="grid gap-2">
                        <Label for="refund-reason">Motivo de la devolución</Label>
                        <textarea
                            id="refund-reason"
                            v-model="refundForm.reason"
                            class="border-input bg-background min-h-24 rounded-md border px-3 py-2 text-sm"
                            minlength="10"
                            maxlength="255"
                            required
                        />
                        <InputError :message="refundForm.errors.reason" />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="isRefundModalOpen = false">Cancelar</Button>
                        <Button type="submit" variant="destructive" :disabled="refundForm.processing">
                            <Spinner v-if="refundForm.processing" class="mr-2 h-4 w-4" />
                            Confirmar devolución
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
