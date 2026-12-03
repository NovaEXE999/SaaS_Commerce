<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Plus, Pencil, Trash2, UserRound, Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import {
    Card,
    CardContent,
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

// Tipos base
interface Customer {
    id: number;
    name: string;
    identification: string | null;
    phone: string | null;
    points: number;
    appointments_count: number;
}

interface PaginationData {
    data: Customer[];
    current_page: number;
    last_page: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

const props = defineProps<{
    customers: PaginationData;
    filters?: { search?: string };
}>();

// Estado del Modal
const isModalOpen = ref(false);
const isEditing = ref(false);
const editingCustomerId = ref<number | null>(null);

// Formulario de Inertia
const form = useForm({
    name: '',
    identification: '',
    phone: '',
});

// Búsqueda interactiva con debounce
const search = ref(props.filters?.search ?? '');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        router.get(
            '/customers',
            { search: value || undefined },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['customers', 'filters'],
            },
        );
    }, 350);
});

const goToPage = (page: number) => {
    router.get(
        '/customers',
        { page, search: search.value || undefined },
        { preserveScroll: true, only: ['customers', 'filters'] },
    );
};

const openCreateModal = () => {
    isEditing.value = false;
    editingCustomerId.value = null;
    form.reset();
    isModalOpen.value = true;
};

const openEditModal = (customer: Customer) => {
    isEditing.value = true;
    editingCustomerId.value = customer.id;
    form.name = customer.name;
    form.identification = customer.identification || '';
    form.phone = customer.phone || '';
    isModalOpen.value = true;
};

const saveCustomer = () => {
    if (form.processing) {
        return;
    }

    if (isEditing.value && editingCustomerId.value) {
        form.put(`/customers/${editingCustomerId.value}`, {
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post('/customers', {
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    }
};

const deleteCustomer = (customer: Customer) => {
    if (customer.appointments_count > 0) {
        alert('No se puede eliminar el cliente porque tiene citas registradas.');
        return;
    }
    if (confirm(`¿Estás seguro de eliminar a ${customer.name}?`)) {
        useForm({}).delete(`/customers/${customer.id}`);
    }
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Clientes', href: '/customers' },
        ],
    },
});
</script>

<template>
    <Head title="Gestión de Clientes" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">

        <PageHeader title="Clientes" description="Registra y consulta la relación con tus clientes.">
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search class="absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        class="w-72 pl-8"
                        placeholder="Buscar por nombre, cédula o teléfono…"
                    />
                </div>
                <Button @click="openCreateModal">
                    <Plus class="mr-2 h-4 w-4" /> Nuevo Cliente
                </Button>
                </div>
            </template>
        </PageHeader>

        <Card>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nombre</TableHead>
                            <TableHead>Identificación</TableHead>
                            <TableHead>Teléfono</TableHead>
                            <TableHead class="text-right">Puntos</TableHead>
                            <TableHead class="text-right">Citas</TableHead>
                            <TableHead class="text-right">Acciones</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="customers.data.length === 0">
                            <TableCell colspan="6" class="p-0">
                                <EmptyState
                                    :icon="UserRound"
                                    title="Aún no hay clientes"
                                    description="Registra el primero para vender, agendar citas y comenzar a construir su historial."
                                >
                                    <template #action>
                                        <Button size="sm" @click="openCreateModal">Crear cliente</Button>
                                    </template>
                                </EmptyState>
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="customer in customers.data" :key="customer.id">
                            <TableCell class="font-medium">
                                {{ customer.name }}
                            </TableCell>
                            <TableCell class="text-muted-foreground tabular-nums">
                                {{ customer.identification || '—' }}
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                {{ customer.phone || 'Sin teléfono' }}
                            </TableCell>
                            <TableCell class="text-right">
                                <span class="font-semibold text-primary">{{ customer.points }} pts</span>
                            </TableCell>
                            <TableCell class="text-right text-muted-foreground">
                                {{ customer.appointments_count }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button variant="ghost" size="icon" @click="openEditModal(customer)">
                                        <Pencil class="h-4 w-4 text-primary" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        @click="deleteCustomer(customer)"
                                        :disabled="customer.appointments_count > 0"
                                        :title="customer.appointments_count > 0 ? 'Tiene citas registradas' : 'Eliminar cliente'"
                                    >
                                        <Trash2 class="h-4 w-4" :class="customer.appointments_count > 0 ? 'text-muted-foreground' : 'text-red-500'" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div v-if="customers.last_page > 1" class="flex items-center justify-between text-sm text-muted-foreground">
            <span>
                Página {{ customers.current_page }} de {{ customers.last_page }}
            </span>
            <div class="flex gap-2">
                <Button variant="outline" size="sm" :disabled="customers.current_page === 1" @click="goToPage(customers.current_page - 1)">
                    Anterior
                </Button>
                <Button variant="outline" size="sm" :disabled="customers.current_page === customers.last_page" @click="goToPage(customers.current_page + 1)">
                    Siguiente
                </Button>
            </div>
        </div>

    </div>

    <!-- Modal Crear/Editar -->
    <Dialog :open="isModalOpen" @update:open="isModalOpen = $event">
        <DialogContent class="sm:max-w-[425px]">
            <DialogHeader>
                <DialogTitle>{{ isEditing ? 'Editar Cliente' : 'Nuevo Cliente' }}</DialogTitle>
                <DialogDescription>
                    {{ isEditing ? 'Modifica los datos del cliente.' : 'Ingresa los datos del nuevo cliente.' }}
                </DialogDescription>
            </DialogHeader>
            <form @submit.prevent="saveCustomer" class="grid gap-4 py-4">
                <div class="grid gap-2">
                    <Label for="name">Nombre</Label>
                    <Input id="name" v-model="form.name" required placeholder="Ej. Juan Pérez" />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="identification">N° de identificación (cédula, NIT…)</Label>
                    <Input id="identification" v-model="form.identification" placeholder="Ej. 1023456789" />
                    <InputError :message="form.errors.identification" />
                </div>
                <div class="grid gap-2">
                    <Label for="phone">Teléfono (opcional)</Label>
                    <Input id="phone" v-model="form.phone" placeholder="Ej. 3001234567" />
                    <InputError :message="form.errors.phone" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="isModalOpen = false">Cancelar</Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" class="h-4 w-4" />
                        {{ form.processing ? 'Guardando…' : 'Guardar' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
