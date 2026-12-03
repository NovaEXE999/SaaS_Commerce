<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Banknote, CircleDollarSign, LockKeyhole, UnlockKeyhole } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import PageHeader from '@/components/PageHeader.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { close, open } from '@/routes/cash-registers';

type CashRegister = {
    id: number;
    opening_amount: number;
    expected_amount: number;
    opened_at: string;
    opened_by: string | null;
};

type Closure = {
    id: number;
    opened_at: string;
    closed_at: string | null;
    opening_amount: number;
    expected_amount: number;
    counted_amount: number;
    difference_amount: number;
    opened_by: string | null;
    closed_by: string | null;
};

const props = defineProps<{
    current: CashRegister | null;
    closures: Closure[];
}>();

const isOpenDialogVisible = ref(false);
const isCloseDialogVisible = ref(false);
const openForm = useForm({ opening_amount: '' });
const closeForm = useForm({ counted_amount: '' });

const formatCurrency = (amount: number) => new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
}).format(amount);

const previewDifference = computed(() => {
    if (!props.current || closeForm.counted_amount === '') {
        return null;
    }

    return Number(closeForm.counted_amount) - props.current.expected_amount;
});

function submitOpen(): void {
    openForm.post(open.url(), {
        onSuccess: () => {
            isOpenDialogVisible.value = false;
            openForm.reset();
        },
    });
}

function submitClose(): void {
    if (!props.current) {
        return;
    }

    closeForm.post(close.url(props.current.id), {
        onSuccess: () => {
            isCloseDialogVisible.value = false;
            closeForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Caja diaria" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        <PageHeader title="Caja diaria" description="Apertura, efectivo esperado y arqueo al cierre.">
            <template #actions>
            <Button v-if="current === null" @click="isOpenDialogVisible = true">
                <UnlockKeyhole class="mr-2 size-4" /> Abrir caja
            </Button>
            <Button v-else variant="destructive" @click="isCloseDialogVisible = true">
                <LockKeyhole class="mr-2 size-4" /> Cerrar caja
            </Button>
            </template>
        </PageHeader>

        <Card v-if="current" class="border-primary/30 bg-primary/5">
            <CardHeader class="flex flex-row items-center justify-between space-y-0">
                <div>
                    <CardTitle>Caja abierta</CardTitle>
                    <CardDescription>Abierta por {{ current.opened_by ?? 'Usuario eliminado' }} · {{ current.opened_at }}</CardDescription>
                </div>
                <CircleDollarSign class="size-6 text-primary" />
            </CardHeader>
            <CardContent class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-muted-foreground">Base de apertura</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ formatCurrency(current.opening_amount) }}</p>
                </div>
                <div>
                    <p class="text-sm text-muted-foreground">Efectivo esperado ahora</p>
                    <p class="text-2xl font-semibold tabular-nums text-primary">{{ formatCurrency(current.expected_amount) }}</p>
                </div>
            </CardContent>
        </Card>

        <Card v-else>
            <CardContent class="flex flex-col items-center gap-3 py-12 text-center text-muted-foreground">
                <Banknote class="size-10" />
                <p>No hay una caja abierta. Registra la base física antes de cobrar efectivo.</p>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Últimos cierres</CardTitle>
                <CardDescription>Las diferencias quedan registradas para conciliación y auditoría.</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Apertura</TableHead>
                            <TableHead>Cierre</TableHead>
                            <TableHead class="text-right">Esperado</TableHead>
                            <TableHead class="text-right">Contado</TableHead>
                            <TableHead class="text-right">Diferencia</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="closures.length === 0">
                            <TableCell colspan="5" class="h-24 text-center text-muted-foreground">Aún no existen cierres de caja.</TableCell>
                        </TableRow>
                        <TableRow v-for="closure in closures" :key="closure.id">
                            <TableCell>{{ closure.opened_at }}</TableCell>
                            <TableCell>{{ closure.closed_at }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatCurrency(closure.expected_amount) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatCurrency(closure.counted_amount) }}</TableCell>
                            <TableCell class="text-right font-semibold tabular-nums" :class="closure.difference_amount === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-destructive'">
                                {{ formatCurrency(closure.difference_amount) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>

    <Dialog v-model:open="isOpenDialogVisible">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Abrir caja</DialogTitle>
                <DialogDescription>Indica el efectivo físico que dejarás como base para iniciar la jornada.</DialogDescription>
            </DialogHeader>
            <form class="grid gap-4 py-2" @submit.prevent="submitOpen">
                <div class="grid gap-2">
                    <Label for="opening-amount">Base de apertura</Label>
                    <Input id="opening-amount" v-model="openForm.opening_amount" type="number" min="0" step="0.01" required autofocus />
                    <InputError :message="openForm.errors.opening_amount" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="isOpenDialogVisible = false">Cancelar</Button>
                    <Button type="submit" :disabled="openForm.processing"><Spinner v-if="openForm.processing" class="mr-2 size-4" />Abrir caja</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="isCloseDialogVisible">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Cerrar y arquear caja</DialogTitle>
                <DialogDescription>Cuenta el efectivo físico, sin incluir pagos con tarjeta o transferencia.</DialogDescription>
            </DialogHeader>
            <form class="grid gap-4 py-2" @submit.prevent="submitClose">
                <div class="rounded-md bg-muted p-3 text-sm">
                    Esperado: <strong>{{ current ? formatCurrency(current.expected_amount) : '' }}</strong>
                    <p v-if="previewDifference !== null" class="mt-1" :class="previewDifference === 0 ? 'text-emerald-700' : 'text-destructive'">
                        Diferencia estimada: {{ formatCurrency(previewDifference) }}
                    </p>
                </div>
                <div class="grid gap-2">
                    <Label for="counted-amount">Efectivo contado</Label>
                    <Input id="counted-amount" v-model="closeForm.counted_amount" type="number" min="0" step="0.01" required autofocus />
                    <InputError :message="closeForm.errors.counted_amount" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="isCloseDialogVisible = false">Cancelar</Button>
                    <Button type="submit" variant="destructive" :disabled="closeForm.processing"><Spinner v-if="closeForm.processing" class="mr-2 size-4" />Cerrar caja</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
