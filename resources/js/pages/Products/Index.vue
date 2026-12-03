<script setup lang="ts">
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Plus, Pencil, Trash2, PackageOpen, Search } from '@lucide/vue';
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

// Tipos base
interface Product {
    id: number;
    name: string;
    description: string | null;
    price: string; // Decimal de MySQL viene como string
    stock: number;
    min_stock: number;
}

interface PaginationData {
    data: Product[];
    current_page: number;
    last_page: number;
    // ... otros metadatos
}

const props = defineProps<{
    products: PaginationData;
    filters?: { search?: string };
}>();

// Búsqueda interactiva con debounce (mismo patrón que Clientes)
const search = ref(props.filters?.search ?? '');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        router.get(
            '/products',
            { search: value || undefined },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['products', 'filters'],
            },
        );
    }, 350);
});

const goToPage = (page: number) => {
    router.get(
        '/products',
        { page, search: search.value || undefined },
        { preserveScroll: true, only: ['products', 'filters'] },
    );
};

// Estado del Modal
const isModalOpen = ref(false);
const isEditing = ref(false);
const editingProductId = ref<number | null>(null);

// Formulario de Inertia
const form = useForm({
    name: '',
    description: '',
    price: '',
    stock: 0,
    min_stock: 0,
});

const openCreateModal = () => {
    isEditing.value = false;
    editingProductId.value = null;
    form.reset();
    isModalOpen.value = true;
};

const openEditModal = (product: Product) => {
    isEditing.value = true;
    editingProductId.value = product.id;
    form.name = product.name;
    form.description = product.description || '';
    form.price = product.price;
    form.stock = product.stock;
    form.min_stock = product.min_stock ?? 0;
    isModalOpen.value = true;
};

const isLowStock = (product: Product) => {
    const threshold = (product.min_stock ?? 0) > 0 ? product.min_stock : 5;
    return product.stock <= threshold;
};

const saveProduct = () => {
    if (form.processing) {
        return;
    }

    if (isEditing.value && editingProductId.value) {
        form.put(`/products/${editingProductId.value}`, {
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post('/products', {
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    }
};

const deleteProduct = (id: number) => {
    if (confirm('¿Estás seguro de inhabilitar este producto?')) {
        useForm({}).delete(`/products/${id}`);
    }
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Inventario', href: '/products' },
        ],
    },
});
</script>

<template>
    <Head title="Inventario de Productos" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        
        <PageHeader title="Inventario" description="Gestiona los productos y niveles de existencias de tu negocio.">
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search class="absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        class="w-72 pl-8"
                        placeholder="Buscar por nombre o descripción…"
                    />
                </div>
                <Button @click="openCreateModal">
                    <Plus class="mr-2 h-4 w-4" /> Nuevo Producto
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
                            <TableHead>Descripción</TableHead>
                            <TableHead class="text-right">Precio</TableHead>
                            <TableHead class="text-right">Stock</TableHead>
                            <TableHead class="text-right">Stock Mín.</TableHead>
                            <TableHead class="text-right">Acciones</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="products.data.length === 0">
                            <TableCell colspan="6" class="p-0">
                                <EmptyState
                                    :icon="PackageOpen"
                                    title="No encontramos productos"
                                    description="Crea el primer producto o ajusta los términos de búsqueda para volver a ver resultados."
                                >
                                    <template #action>
                                        <Button size="sm" @click="openCreateModal">Crear producto</Button>
                                    </template>
                                </EmptyState>
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="product in products.data" :key="product.id">
                            <TableCell class="font-medium">
                                {{ product.name }}
                            </TableCell>
                            <TableCell class="text-muted-foreground truncate max-w-[200px]">
                                {{ product.description || 'Sin descripción' }}
                            </TableCell>
                            <TableCell class="text-right font-medium tabular-nums">
                                ${{ parseFloat(product.price).toLocaleString() }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                <span :class="{'text-red-500 font-bold': isLowStock(product)}">
                                    {{ product.stock }}
                                </span>
                            </TableCell>
                            <TableCell class="text-right text-muted-foreground tabular-nums">
                                {{ product.min_stock ?? 0 }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button variant="ghost" size="icon" @click="openEditModal(product)">
                                        <Pencil class="h-4 w-4 text-primary" />
                                    </Button>
                                    <Button variant="ghost" size="icon" @click="deleteProduct(product.id)">
                                        <Trash2 class="h-4 w-4 text-red-500" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div v-if="products.last_page > 1" class="flex items-center justify-between text-sm text-muted-foreground">
            <span>
                Página {{ products.current_page }} de {{ products.last_page }}
            </span>
            <div class="flex gap-2">
                <Button variant="outline" size="sm" :disabled="products.current_page === 1" @click="goToPage(products.current_page - 1)">
                    Anterior
                </Button>
                <Button variant="outline" size="sm" :disabled="products.current_page === products.last_page" @click="goToPage(products.current_page + 1)">
                    Siguiente
                </Button>
            </div>
        </div>

    </div>

    <!-- Modal Crear/Editar -->
    <Dialog :open="isModalOpen" @update:open="isModalOpen = $event">
        <DialogContent class="sm:max-w-[425px]">
            <DialogHeader>
                <DialogTitle>{{ isEditing ? 'Editar Producto' : 'Nuevo Producto' }}</DialogTitle>
                <DialogDescription>
                    {{ isEditing ? 'Modifica los detalles del producto.' : 'Ingresa los datos del nuevo producto.' }}
                </DialogDescription>
            </DialogHeader>
            <form @submit.prevent="saveProduct" class="grid gap-4 py-4">
                <div class="grid gap-2">
                    <Label for="name">Nombre</Label>
                    <Input id="name" v-model="form.name" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="description">Descripción</Label>
                    <Input id="description" v-model="form.description" />
                    <InputError :message="form.errors.description" />
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-2">
                        <Label for="price">Precio ($)</Label>
                        <Input id="price" type="number" step="0.01" min="0" v-model="form.price" required />
                        <InputError :message="form.errors.price" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="stock">Stock Inicial</Label>
                        <Input id="stock" type="number" min="0" v-model="form.stock" required />
                        <InputError :message="form.errors.stock" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="min_stock">Stock mínimo (alerta)</Label>
                    <Input id="min_stock" type="number" min="0" v-model="form.min_stock" />
                    <p class="text-xs text-muted-foreground">Cuando el stock llegue a este nivel verás una alerta en el Dashboard. Usa 0 para el valor por defecto (5).</p>
                    <InputError :message="form.errors.min_stock" />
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
