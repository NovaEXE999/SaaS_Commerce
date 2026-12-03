<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDownCircle, ArrowUpCircle, Plus, WalletCards } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { index, store } from '@/routes/financial-movements';

type Movement = {
    id: number;
    type: string;
    direction: 'income' | 'expense';
    amount: number;
    description: string;
    category: string | null;
    payment_method: string | null;
    date: string;
    actor: string;
};

const props = defineProps<{
    movements: { data: Movement[]; current_page: number; last_page: number };
    summary: { income: number; expense: number; balance: number };
}>();

const isExpenseDialogOpen = ref(false);
const form = useForm({
    category: '',
    description: '',
    amount: '',
    payment_method: 'efectivo',
    transacted_on: new Date().toISOString().slice(0, 10),
});

const formatCurrency = (amount: number) => new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
}).format(amount);

const pageLabel = computed(() => `Página ${props.movements.current_page} de ${props.movements.last_page}`);

function openExpenseDialog(): void {
    form.clearErrors();
    isExpenseDialogOpen.value = true;
}

function saveExpense(): void {
    form.post(store.url(), {
        onSuccess: () => {
            isExpenseDialogOpen.value = false;
            form.reset('category', 'description', 'amount', 'payment_method');
        },
    });
}
</script>

<template>
    <Head title="Movimientos financieros" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        <PageHeader title="Finanzas" description="Libro mayor de ingresos y egresos registrados en tu negocio.">
            <template #actions>
                <Button @click="openExpenseDialog">
                <Plus class="mr-2 size-4" /> Registrar egreso
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Ingresos registrados</CardTitle>
                    <ArrowUpCircle class="size-4 text-emerald-600" />
                </CardHeader>
                <CardContent class="text-2xl font-semibold tabular-nums">{{ formatCurrency(summary.income) }}</CardContent>
            </Card>
            <Card>
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Egresos registrados</CardTitle>
                    <ArrowDownCircle class="size-4 text-destructive" />
                </CardHeader>
                <CardContent class="text-2xl font-semibold tabular-nums">{{ formatCurrency(summary.expense) }}</CardContent>
            </Card>
            <Card>
                <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                    <CardTitle class="text-sm font-medium">Balance registrado</CardTitle>
                    <WalletCards class="size-4 text-primary" />
                </CardHeader>
                <CardContent class="text-2xl font-semibold tabular-nums">{{ formatCurrency(summary.balance) }}</CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Fecha</TableHead>
                            <TableHead>Concepto</TableHead>
                            <TableHead>Categoría</TableHead>
                            <TableHead>Registró</TableHead>
                            <TableHead class="text-right">Valor</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="movements.data.length === 0">
                            <TableCell colspan="5" class="p-0">
                                <EmptyState
                                    title="Aún no hay movimientos"
                                    description="Los ingresos aparecen automáticamente con las ventas. Registra un egreso cuando necesites reflejar un gasto operativo."
                                >
                                    <template #action>
                                        <Button size="sm" @click="openExpenseDialog">Registrar egreso</Button>
                                    </template>
                                </EmptyState>
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="movement in movements.data" :key="movement.id">
                            <TableCell>{{ movement.date }}</TableCell>
                            <TableCell>
                                <p class="font-medium">{{ movement.description }}</p>
                                <p v-if="movement.payment_method" class="text-xs capitalize text-muted-foreground">{{ movement.payment_method }}</p>
                            </TableCell>
                            <TableCell>{{ movement.category ?? (movement.type === 'refund' ? 'Devoluciones' : movement.type === 'service_sale' ? 'Servicios con cita' : movement.type === 'quick_sale' ? 'Cobro rápido' : 'Ventas') }}</TableCell>
                            <TableCell>{{ movement.actor }}</TableCell>
                            <TableCell class="text-right font-semibold tabular-nums" :class="movement.direction === 'income' ? 'text-emerald-700 dark:text-emerald-400' : 'text-destructive'">
                                {{ movement.direction === 'income' ? '+' : '-' }}{{ formatCurrency(movement.amount) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div v-if="movements.last_page > 1" class="flex items-center justify-between text-sm text-muted-foreground">
            <span>{{ pageLabel }}</span>
            <div class="flex gap-2">
                <Button variant="outline" size="sm" :disabled="movements.current_page === 1" @click="router.get(index.url({ query: { page: movements.current_page - 1 } }))">Anterior</Button>
                <Button variant="outline" size="sm" :disabled="movements.current_page === movements.last_page" @click="router.get(index.url({ query: { page: movements.current_page + 1 } }))">Siguiente</Button>
            </div>
        </div>
    </div>

    <Dialog :open="isExpenseDialogOpen" @update:open="isExpenseDialogOpen = $event">
        <DialogContent class="sm:max-w-[460px]">
            <DialogHeader>
                <DialogTitle>Registrar egreso</DialogTitle>
                <DialogDescription>Este movimiento quedará en el libro mayor y en la bitácora de auditoría.</DialogDescription>
            </DialogHeader>
            <form class="grid gap-4 py-2" @submit.prevent="saveExpense">
                <div class="grid gap-2">
                    <Label for="expense-category">Categoría</Label>
                    <Input id="expense-category" v-model="form.category" placeholder="Ej. Arriendo, insumos o transporte" required />
                    <InputError :message="form.errors.category" />
                </div>
                <div class="grid gap-2">
                    <Label for="expense-description">Descripción</Label>
                    <Input id="expense-description" v-model="form.description" placeholder="Detalle del egreso" required />
                    <InputError :message="form.errors.description" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="expense-amount">Valor</Label>
                        <Input id="expense-amount" v-model="form.amount" type="number" min="0.01" step="0.01" required />
                        <InputError :message="form.errors.amount" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="expense-date">Fecha</Label>
                        <Input id="expense-date" v-model="form.transacted_on" type="date" required />
                        <InputError :message="form.errors.transacted_on" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="expense-payment">Medio de pago</Label>
                    <select id="expense-payment" v-model="form.payment_method" class="border-input bg-background h-9 rounded-md border px-3 text-sm">
                        <option value="efectivo">Efectivo</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="otro">Otro</option>
                    </select>
                    <InputError :message="form.errors.payment_method" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="isExpenseDialogOpen = false">Cancelar</Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" class="mr-2 size-4" />
                        Guardar egreso
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
