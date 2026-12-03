<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { Scissors, Trash2, ShoppingCart } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';
import EmptyState from '@/components/EmptyState.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { store } from '@/routes/sales';

interface Product {
    id: number;
    name: string;
    price: string;
    stock: number;
}

interface Customer {
    id: number;
    name: string;
    points: number;
    identification?: string | null;
}

interface Service {
    id: number;
    name: string;
    price: string;
    duration_minutes?: number | null;
}

interface Provider {
    id: number;
    name: string;
}

const props = defineProps<{
    products: Product[];
    customers: Customer[];
    services: Service[];
    providers: Provider[];
    filters?: { search?: string };
    cashRegister: { id: number; expected_amount: number } | null;
}>();

// Buscador local del catálogo (los 200 productos ya vienen acotados del backend)
const catalogSearch = ref('');

const filteredProducts = computed(() => {
    const term = catalogSearch.value.trim().toLowerCase();
    if (!term) {
        return props.products;
    }
    return props.products.filter((p) => p.name.toLowerCase().includes(term));
});

// Estado del Carrito
const cart = ref<{ product: Product; quantity: number }[]>([]);
const serviceCart = ref<{ service: Service; provider_id: string }[]>([]);

const addToCart = (product: Product) => {
    const existing = cart.value.find(item => item.product.id === product.id);
    if (existing) {
        if (existing.quantity < product.stock) {
            existing.quantity++;
        }
    } else {
        cart.value.push({ product, quantity: 1 });
    }
};

const removeFromCart = (index: number) => {
    cart.value.splice(index, 1);
};

const addServiceToCart = (service: Service) => {
    serviceCart.value.push({ service, provider_id: '' });
};

const removeServiceFromCart = (index: number) => {
    serviceCart.value.splice(index, 1);
};

const totalAmount = computed(() => {
    const productTotal = cart.value.reduce((total, item) => total + (parseFloat(item.product.price) * item.quantity), 0);
    const serviceTotal = serviceCart.value.reduce((total, item) => total + parseFloat(item.service.price), 0);

    return productTotal + serviceTotal;
});

// Formulario de Venta
const form = useForm({
    customer_id: null as number | string | null,
    payment_method: 'efectivo',
    cash_received: '',
    payment_proof: null as File | null,
    products: [] as { id: number; quantity: number }[],
    services: [] as { id: number; provider_id: number | null; quantity: number }[],
    points_to_redeem: 0 as number,
});

const selectedCustomer = computed(() => {
    return props.customers.find((c) => c.id === Number(form.customer_id)) ?? null;
});

const maxRedeemablePoints = computed(() => {
    if (!selectedCustomer.value) {
        return 0;
    }
    const byBalance = selectedCustomer.value.points;
    const byTotal = Math.floor(totalAmount.value / 1000);
    return Math.max(0, Math.min(byBalance, byTotal));
});

const discountAmount = computed(() => {
    return Math.min(form.points_to_redeem ?? 0, maxRedeemablePoints.value) * 1000;
});

const finalAmount = computed(() => {
    return Math.max(0, totalAmount.value - discountAmount.value);
});

const cashReceived = computed(() => Number(form.cash_received || 0));
const changeDue = computed(() => Math.max(0, cashReceived.value - finalAmount.value));
const cashShortfall = computed(() => Math.max(0, finalAmount.value - cashReceived.value));
const hasEnoughCashForChange = computed(() => props.cashRegister === null || props.cashRegister.expected_amount >= changeDue.value);

watch(() => form.customer_id, () => {
    form.points_to_redeem = 0;
    if (form.errors.points_to_redeem) {
        form.clearErrors('points_to_redeem');
    }
});

const handleFileUpload = (event: Event) => {
    const target = event.target as HTMLInputElement;
    if (target.files && target.files.length > 0) {
        form.payment_proof = target.files[0];
    }
};

const submitSale = () => {
    if (form.processing) {
        return;
    }

    if (cart.value.length === 0 && serviceCart.value.length === 0) {
        return;
    }

    // Mapear el carrito al formato que espera el backend
    form.products = cart.value.map(item => ({
        id: item.product.id,
        quantity: item.quantity,
    }));
    form.services = serviceCart.value.map(item => ({
        id: item.service.id,
        provider_id: item.provider_id && item.provider_id !== 'none' ? Number(item.provider_id) : null,
        quantity: 1,
    }));

    // Normalizar cliente: el Select usa el centinela 'none' para Consumidor Final
    if (form.customer_id === 'none' || form.customer_id === 'null' || form.customer_id === '') {
        form.customer_id = null;
    } else if (form.customer_id !== null) {
        form.customer_id = Number(form.customer_id);
    }

    // Normalizar canje: sin cliente no hay canje
    if (!form.customer_id) {
        form.points_to_redeem = 0;
    } else {
        form.points_to_redeem = Math.max(0, Math.min(form.points_to_redeem ?? 0, maxRedeemablePoints.value));
    }

    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            cart.value = [];
            serviceCart.value = [];
            form.reset();
        },
    });
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Cobro rápido', href: '/sales/create' },
        ],
    },
});
</script>

<template>
    <Head title="Cobro rápido" />

    <div class="flex h-full flex-1 flex-col lg:flex-row gap-6 p-4 lg:p-8">
        
        <!-- Columna Izquierda: Listado de Productos -->
        <div class="flex-1 flex flex-col gap-4">
            <div class="border-b border-border/70 pb-4">
                <h1 class="text-2xl font-semibold tracking-tight">Cobro rápido</h1>
                <p class="mt-1 text-sm text-muted-foreground">Cobra productos, servicios directos o ambos. El cliente es opcional.</p>
            </div>

            <Input
                v-model="catalogSearch"
                class="w-full sm:max-w-sm"
                placeholder="Buscar producto en catálogo…"
            />
            
            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
                <Card 
                    v-for="product in filteredProducts" 
                    :key="product.id"
                    class="cursor-pointer hover:border-primary transition-colors flex flex-col justify-between"
                    @click="addToCart(product)"
                >
                    <CardHeader class="pb-2">
                        <CardTitle class="line-clamp-2 break-words text-sm">{{ product.name }}</CardTitle>
                        <CardDescription>Stock: {{ product.stock }}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="font-bold text-lg">${{ parseFloat(product.price).toLocaleString() }}</div>
                    </CardContent>
                </Card>
            </div>

            <section v-if="services.length" class="mt-4 border-t border-border pt-5">
                <div class="mb-3 flex items-center gap-2">
                    <Scissors class="size-4 text-muted-foreground" />
                    <h2 class="text-sm font-semibold">Servicios sin cita</h2>
                    <span class="text-xs text-muted-foreground">Para atención presencial</span>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Card
                        v-for="service in services"
                        :key="service.id"
                        class="cursor-pointer border-border transition-colors hover:border-primary"
                        @click="addServiceToCart(service)"
                    >
                        <CardHeader class="pb-2">
                            <CardTitle class="text-sm">{{ service.name }}</CardTitle>
                            <CardDescription>{{ service.duration_minutes ? `${service.duration_minutes} min` : 'Servicio directo' }}</CardDescription>
                        </CardHeader>
                        <CardContent class="font-semibold tabular-nums">${{ parseFloat(service.price).toLocaleString() }}</CardContent>
                    </Card>
                </div>
            </section>
        </div>

        <!-- Columna Derecha: Carrito y Checkout -->
        <div class="w-full lg:w-[400px] flex flex-col gap-4">
            <Card class="flex-1 flex flex-col">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <ShoppingCart class="h-5 w-5" />
                        Carrito de Venta
                    </CardTitle>
                </CardHeader>
                <CardContent class="flex-1 overflow-y-auto">
                    <EmptyState
                        v-if="cart.length === 0 && serviceCart.length === 0"
                        :icon="ShoppingCart"
                        title="El cobro está vacío"
                        description="Agrega productos o servicios para preparar el cobro."
                    />
                    <ul v-if="cart.length" class="space-y-4">
                        <li v-for="(item, index) in cart" :key="index" class="flex justify-between items-center border-b pb-2">
                            <div>
                                <p class="text-sm font-medium">{{ item.product.name }}</p>
                                <p class="text-xs text-muted-foreground">${{ parseFloat(item.product.price).toLocaleString() }} x {{ item.quantity }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-sm font-semibold tabular-nums">${{ (parseFloat(item.product.price) * item.quantity).toLocaleString() }}</span>
                                <Button variant="ghost" size="icon-sm" class="text-destructive" @click="removeFromCart(index)">
                                    <Trash2 class="h-4 w-4" />
                                </Button>
                            </div>
                        </li>
                    </ul>
                    <ul v-if="serviceCart.length" class="mt-4 space-y-4" :class="{ 'border-t border-border pt-4': cart.length }">
                        <li v-for="(item, index) in serviceCart" :key="`${item.service.id}-${index}`" class="border-b pb-3 last:border-0">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium">{{ item.service.name }}</p>
                                    <p class="text-xs text-muted-foreground">Servicio sin cita</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <span class="text-sm font-semibold tabular-nums">${{ parseFloat(item.service.price).toLocaleString() }}</span>
                                    <Button variant="ghost" size="icon-sm" class="text-destructive" :aria-label="`Quitar ${item.service.name}`" @click="removeServiceFromCart(index)">
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                            <Select v-if="providers.length" v-model="item.provider_id" class="mt-2">
                                <SelectTrigger class="h-8 w-full text-xs">
                                    <SelectValue placeholder="Profesional asignado (opcional)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Sin asignar</SelectItem>
                                    <SelectItem v-for="provider in providers" :key="provider.id" :value="provider.id.toString()">{{ provider.name }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </li>
                    </ul>
                </CardContent>
                
                <div class="p-6 border-t bg-muted/30">
                    <div class="flex justify-between items-center mb-2">
                        <span class="text-lg font-medium">Subtotal:</span>
                        <span class="text-xl font-bold">${{ totalAmount.toLocaleString() }}</span>
                    </div>
                    <div v-if="discountAmount > 0" class="flex justify-between items-center mb-2 text-green-600">
                        <span class="text-sm font-medium">Descuento por puntos ({{ Math.min(form.points_to_redeem ?? 0, maxRedeemablePoints) }} pts):</span>
                        <span class="text-sm font-bold">-${{ discountAmount.toLocaleString() }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t pt-4">
                        <span class="text-sm font-medium text-muted-foreground">Total a cobrar</span>
                        <span class="text-2xl font-semibold tabular-nums">${{ finalAmount.toLocaleString() }}</span>
                    </div>

                    <form @submit.prevent="submitSale" class="space-y-4">
                        <div class="space-y-2">
                            <Label>Cliente</Label>
                            <Select v-model="form.customer_id">
                                <SelectTrigger>
                                    <SelectValue placeholder="Cliente ocasional (opcional)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Cliente ocasional</SelectItem>
                                    <SelectItem v-for="c in customers" :key="c.id" :value="c.id">
                                        {{ c.name }}{{ c.identification ? ` · ${c.identification}` : '' }} ({{ c.points }} pts)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.customer_id" />
                        </div>

                        <div v-if="selectedCustomer && selectedCustomer.points > 0" class="space-y-2 rounded-md border p-3">
                            <Label :for="'points_to_redeem'">Canjear puntos (1 pt = $1.000)</Label>
                            <Input
                                id="points_to_redeem"
                                type="number"
                                min="0"
                                :max="maxRedeemablePoints"
                                v-model.number="form.points_to_redeem"
                            />
                            <p class="text-xs text-muted-foreground">
                                Disponible: {{ selectedCustomer.points }} pts · Máximo canjeable en esta compra: {{ maxRedeemablePoints }} pts.
                            </p>
                            <InputError :message="form.errors.points_to_redeem" />
                        </div>

                        <div class="space-y-2">
                            <Label>Método de Pago</Label>
                            <Select v-model="form.payment_method" required>
                                <SelectTrigger>
                                    <SelectValue placeholder="Seleccione método" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="efectivo">Efectivo</SelectItem>
                                    <SelectItem value="transferencia">Transferencia</SelectItem>
                                    <SelectItem value="tarjeta">Tarjeta</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.payment_method" />
                        </div>

                        <div v-if="form.payment_method === 'efectivo'" class="space-y-3 rounded-lg border border-primary/20 bg-primary/5 p-3">
                            <div class="space-y-2">
                                <Label for="cash-received">Efectivo recibido</Label>
                                <Input id="cash-received" v-model="form.cash_received" type="number" min="0" step="0.01" placeholder="0" required />
                                <InputError :message="form.errors.cash_received" />
                            </div>
                            <div class="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <p class="text-muted-foreground">Debe devolver</p>
                                    <p class="text-xl font-semibold tabular-nums">${{ changeDue.toLocaleString() }}</p>
                                </div>
                                <div>
                                    <p class="text-muted-foreground">Disponible en caja</p>
                                    <p class="text-xl font-semibold tabular-nums">{{ cashRegister ? `$${cashRegister.expected_amount.toLocaleString()}` : 'Sin apertura' }}</p>
                                </div>
                            </div>
                            <p v-if="cashShortfall > 0" class="text-sm font-medium text-destructive">
                                Faltan ${{ cashShortfall.toLocaleString() }} para cubrir el total.
                            </p>
                            <p v-else-if="!hasEnoughCashForChange" class="text-sm font-medium text-destructive">
                                La caja no tiene suficiente efectivo registrado para entregar este cambio.
                            </p>
                            <p v-else-if="!cashRegister" class="text-xs text-muted-foreground">
                                Puedes cobrar, pero abre la caja diaria para controlar el efectivo esperado.
                            </p>
                        </div>

                        <div v-if="form.payment_method === 'transferencia'" class="space-y-2">
                            <Label>Comprobante de Pago</Label>
                            <div class="flex items-center gap-2">
                                <Input type="file" accept="image/*" @change="handleFileUpload" required class="cursor-pointer" />
                            </div>
                            <p class="text-xs text-muted-foreground">Obligatorio subir pantallazo de la transferencia.</p>
                            <InputError :message="form.errors.payment_proof" />
                        </div>

                        <span v-if="(form.errors as any).error" class="text-sm text-red-500 block">{{ (form.errors as any).error }}</span>

                        <ul v-if="Object.keys(form.errors).length" class="space-y-1 rounded-md border border-destructive/40 bg-destructive/5 p-3">
                            <li v-for="(msg, key) in form.errors" :key="key" class="text-xs text-destructive">
                                {{ msg }}
                            </li>
                        </ul>

                        <Button type="submit" class="w-full" size="lg" :disabled="form.processing || (cart.length === 0 && serviceCart.length === 0) || (form.payment_method === 'efectivo' && (cashShortfall > 0 || !hasEnoughCashForChange))">
                            <Spinner v-if="form.processing" class="h-4 w-4" />
                            {{ form.processing ? 'Procesando…' : 'Confirmar cobro' }}
                        </Button>
                    </form>
                </div>
            </Card>
        </div>
    </div>
</template>
