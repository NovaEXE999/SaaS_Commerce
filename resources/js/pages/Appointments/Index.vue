<script setup lang="ts">
import { Head, useForm, useHttp, usePage, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Calendar, Check, CheckCircle, Clock, Plus, Search, XCircle } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { Spinner } from '@/components/ui/spinner';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter, DialogDescription } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { index as appointmentsIndex, status as appointmentStatus, store as storeAppointment } from '@/routes/appointments';
import { search as searchCustomers } from '@/routes/customers';

type CustomerOption = {
    id: number;
    name: string;
    identification: string | null;
};

const props = defineProps<{
    appointments: {
        data: any[];
        current_page: number;
        last_page: number;
    };
    barbers: any[];
    services: any[];
    filters?: { search?: string };
    cashRegister: { id: number; expected_amount: number } | null;
}>();

// Búsqueda interactiva con debounce (cliente o estado)
const search = ref(props.filters?.search ?? '');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        router.get(
            appointmentsIndex.url(),
            { search: value || undefined },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['appointments', 'filters'],
            },
        );
    }, 350);
});

const goToPage = (page: number) => {
    router.get(
        appointmentsIndex.url(),
        { page, search: search.value || undefined },
        { preserveScroll: true, only: ['appointments', 'filters'] },
    );
};

// Estado del Modal de Nueva Cita
const isCreateModalOpen = ref(false);
const createForm = useForm({
    customer_id: '',
    user_id: '',
    service_id: '',
    start_time: '',
});

const customerQuery = ref('');
const selectedCustomer = ref<CustomerOption | null>(null);
const isCustomerLookupOpen = ref(false);
let customerLookupTimer: ReturnType<typeof setTimeout> | undefined;

const customerLookup = useHttp<
    { query: string },
    { customers: CustomerOption[] }
>({
    query: '',
});

const customerResults = computed(() => customerLookup.response?.customers ?? []);

watch(customerQuery, (value) => {
    clearTimeout(customerLookupTimer);

    if (selectedCustomer.value?.name !== value) {
        selectedCustomer.value = null;
        createForm.customer_id = '';
    }

    const query = value.trim();

    if (query.length < 2) {
        customerLookup.response = null;
        return;
    }

    if (selectedCustomer.value?.name === value) {
        return;
    }

    customerLookupTimer = setTimeout(() => {
        customerLookup.query = query;
        customerLookup.get(searchCustomers.url());
    }, 250);
});

const selectCustomer = (customer: CustomerOption) => {
    selectedCustomer.value = customer;
    createForm.customer_id = customer.id.toString();
    customerQuery.value = customer.name;
    customerLookup.response = null;
    isCustomerLookupOpen.value = false;
};

const clearSelectedCustomer = () => {
    selectedCustomer.value = null;
    createForm.customer_id = '';
    customerQuery.value = '';
    customerLookup.response = null;
};

const closeCustomerLookupAfterBlur = () => {
    setTimeout(() => {
        isCustomerLookupOpen.value = false;
    }, 150);
};

/*
 * La agenda interna ya no acepta una hora libre: el backend solo reserva
 * cupos exactos de la jornada (30 min por bloque) y rechaza cualquier otra
 * hora. Se reutiliza el endpoint público de disponibilidad para ofrecer
 * únicamente horarios válidos y evitar el error "horario ocupado" falso.
 */
const page = usePage<{
    auth: {
        user: {
            business: { id: number; settings?: { timezone?: string } | null } | null;
        } | null;
    };
}>();
const business = computed(() => page.props.auth?.user?.business ?? null);
const businessId = computed(() => business.value?.id ?? null);

const today = computed(() =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: business.value?.settings?.timezone ?? 'UTC',
    }).format(new Date()),
);
const selectedDate = ref(today.value);

const slots = useHttp<
    {
        business_id: number;
        user_id: string;
        date: string;
        service_id: string;
    },
    { slots: Array<{ value: string; label: string }> }
>({
    business_id: businessId.value ?? 0,
    user_id: '',
    date: selectedDate.value,
    service_id: '',
});

const availableSlots = computed(() => slots.response?.slots ?? []);

const loadSlots = () => {
    if (!businessId.value || !createForm.user_id || !selectedDate.value) {
        return;
    }

    slots.business_id = businessId.value ?? 0;
    slots.user_id = createForm.user_id;
    slots.date = selectedDate.value;
    slots.service_id = createForm.service_id;

    slots.get('/public-availability');
};

const slotsPlaceholder = computed(() => {
    if (slots.processing) {
        return 'Cargando cupos…';
    }

    if (!createForm.user_id) {
        return 'Elige un barbero primero';
    }

    return availableSlots.value.length > 0 ? 'Selecciona un horario' : 'Sin cupos disponibles';
});

watch([() => createForm.user_id, () => createForm.service_id, selectedDate], () => {
    createForm.start_time = '';
    loadSlots();
});

const openCreateModal = () => {
    createForm.reset();
    createForm.clearErrors();
    clearSelectedCustomer();
    selectedDate.value = today.value;
    slots.response = null;
    isCreateModalOpen.value = true;
};

// Estado del Modal de Actualización de Estado (Justificación / Aprobación)
const isStatusModalOpen = ref(false);
const selectedAppointment = ref<any>(null);
const targetStatus = ref('');
const statusForm = useForm({
    status: '',
    justification: '',
    client_approved: false,
    payment_method: 'efectivo',
    cash_received: '',
});

const formatPrice = (value: any) => {
    const amount = parseFloat(value ?? 0);
    return isNaN(amount) ? '$0' : `$${amount.toLocaleString()}`;
};

const appointmentPrice = computed(() => Number(selectedAppointment.value?.price ?? 0));
const cashReceived = computed(() => Number(statusForm.cash_received || 0));
const cashShortfall = computed(() => Math.max(appointmentPrice.value - cashReceived.value, 0));
const changeDue = computed(() => Math.max(cashReceived.value - appointmentPrice.value, 0));
const hasEnoughCashForChange = computed(() =>
    props.cashRegister === null || props.cashRegister.expected_amount >= changeDue.value,
);

const openStatusModal = (appointment: any, status: string) => {
    selectedAppointment.value = appointment;
    targetStatus.value = status;
    statusForm.status = status;
    statusForm.justification = '';
    statusForm.client_approved = false;
    statusForm.payment_method = 'efectivo';
    statusForm.cash_received = '';
    isStatusModalOpen.value = true;
};

const updateStatus = () => {
    if (statusForm.processing) {
        return;
    }

    statusForm.put(appointmentStatus.url(selectedAppointment.value.id), {
        onSuccess: () => {
            isStatusModalOpen.value = false;
        }
    });
};

const submitCreate = () => {
    if (createForm.processing) {
        return;
    }

    createForm.post(storeAppointment.url(), {
        onSuccess: () => {
            isCreateModalOpen.value = false;
            createForm.reset();
        }
    });
};

defineOptions({ layout: { breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }, { title: 'Agenda de Citas', href: '/appointments' }] } });
</script>

<template>
    <Head title="Agenda de Barbería" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 lg:p-8">
        <PageHeader title="Agenda" description="Gestiona citas, cobros de servicios y la pantalla de turnos en tiempo real.">
            <template #actions>
                <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <div class="relative w-full sm:w-64">
                    <Search class="absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="search"
                        class="w-full pl-8"
                        placeholder="Buscar por cliente o estado…"
                    />
                </div>
                <Button variant="outline" as-child class="flex-1 sm:flex-none">
                    <a href="/turnero" target="_blank">Ver Pantalla TV</a>
                </Button>
                <Button @click="openCreateModal" class="flex-1 sm:flex-none">
                    <Plus class="mr-2 h-4 w-4" /> Agendar Cita
                </Button>
                </div>
            </template>
        </PageHeader>

        <Card class="hidden md:block">
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Fecha y Hora</TableHead>
                            <TableHead>Cliente</TableHead>
                            <TableHead>Barbero</TableHead>
                            <TableHead>Servicio</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead class="text-right">Acciones</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="appointments.data.length === 0">
                            <TableCell colspan="6" class="p-0">
                                <EmptyState
                                    :icon="Calendar"
                                    title="No hay citas para mostrar"
                                    description="Agenda la primera cita o ajusta la búsqueda para encontrar un turno existente."
                                >
                                    <template #action>
                                        <Button size="sm" @click="openCreateModal">Agendar cita</Button>
                                    </template>
                                </EmptyState>
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="app in appointments.data" :key="app.id">
                            <TableCell class="font-medium">
                                {{ new Date(app.start_time).toLocaleString() }}
                            </TableCell>
                            <TableCell>{{ app.customer?.name ?? '—' }}</TableCell>
                            <TableCell>{{ app.user?.name ?? '—' }}</TableCell>
                            <TableCell>
                                <span v-if="app.service">{{ app.service.name }}</span>
                                <span v-else class="text-muted-foreground">—</span>
                                <span class="block text-xs text-muted-foreground">{{ formatPrice(app.price) }}</span>
                            </TableCell>
                            <TableCell>
                                <span class="px-2 py-1 rounded text-xs font-bold uppercase"
                                    :class="{
                                        'bg-muted text-foreground': app.status === 'agendada',
                                        'bg-orange-100 text-orange-800': app.status === 'adelantada',
                                        'bg-yellow-100 text-yellow-800': app.status === 'reagendada',
                                        'bg-red-100 text-red-800': app.status === 'cancelada',
                                        'bg-green-100 text-green-800': app.status === 'completada',
                                    }">
                                    {{ app.status }}
                                </span>
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2" v-if="app.status === 'agendada' || app.status === 'adelantada' || app.status === 'reagendada'">
                                    <!-- Adelantar -->
                                    <Button variant="outline" size="sm" @click="openStatusModal(app, 'adelantada')" title="Adelantar Turno">
                                        <Clock class="h-4 w-4 text-orange-500" />
                                    </Button>
                                    <!-- Cancelar -->
                                    <Button variant="outline" size="sm" @click="openStatusModal(app, 'cancelada')" title="Cancelar">
                                        <XCircle class="h-4 w-4 text-red-500" />
                                    </Button>
                                    <!-- Completar -->
                                    <Button variant="outline" size="sm" @click="openStatusModal(app, 'completada')" title="Completada">
                                        <CheckCircle class="h-4 w-4 text-green-500" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <!-- En móvil la tabla se reemplaza por tarjetas para operar a 360 px sin scroll horizontal. -->
        <div class="grid gap-3 md:hidden">
            <Card v-if="appointments.data.length === 0">
                <EmptyState
                    :icon="Calendar"
                    title="No hay citas para mostrar"
                    description="Agenda la primera cita o ajusta la búsqueda para encontrar un turno existente."
                >
                    <template #action>
                        <Button size="sm" @click="openCreateModal">Agendar cita</Button>
                    </template>
                </EmptyState>
            </Card>

            <Card v-for="app in appointments.data" :key="`mobile-${app.id}`">
                <CardContent class="space-y-3 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold">
                                {{ new Date(app.start_time).toLocaleString() }}
                            </p>
                            <p class="truncate text-lg font-bold">{{ app.customer?.name ?? '—' }}</p>
                        </div>
                        <span class="shrink-0 px-2 py-1 rounded text-[11px] font-bold uppercase"
                            :class="{
                                'bg-muted text-foreground': app.status === 'agendada',
                                'bg-orange-100 text-orange-800': app.status === 'adelantada',
                                'bg-yellow-100 text-yellow-800': app.status === 'reagendada',
                                'bg-red-100 text-red-800': app.status === 'cancelada',
                                'bg-green-100 text-green-800': app.status === 'completada',
                            }">
                            {{ app.status }}
                        </span>
                    </div>

                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">Barbero</dt>
                            <dd class="truncate">{{ app.user?.name ?? '—' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs text-muted-foreground">Servicio</dt>
                            <dd class="truncate">
                                {{ app.service?.name ?? '—' }}
                                <span class="block text-xs text-muted-foreground">{{ formatPrice(app.price) }}</span>
                            </dd>
                        </div>
                    </dl>

                    <div v-if="app.status === 'agendada' || app.status === 'adelantada' || app.status === 'reagendada'"
                         class="grid grid-cols-3 gap-2">
                        <Button variant="outline" size="sm" class="w-full" @click="openStatusModal(app, 'adelantada')">
                            <Clock class="h-4 w-4 text-orange-500" /> Adelantar
                        </Button>
                        <Button variant="outline" size="sm" class="w-full" @click="openStatusModal(app, 'cancelada')">
                            <XCircle class="h-4 w-4 text-red-500" /> Cancelar
                        </Button>
                        <Button variant="outline" size="sm" class="w-full" @click="openStatusModal(app, 'completada')">
                            <CheckCircle class="h-4 w-4 text-green-500" /> Completar
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <div v-if="appointments.last_page > 1" class="flex items-center justify-between text-sm text-muted-foreground">
            <span>
                Página {{ appointments.current_page }} de {{ appointments.last_page }}
            </span>
            <div class="flex gap-2">
                <Button variant="outline" size="sm" :disabled="appointments.current_page === 1" @click="goToPage(appointments.current_page - 1)">
                    Anterior
                </Button>
                <Button variant="outline" size="sm" :disabled="appointments.current_page === appointments.last_page" @click="goToPage(appointments.current_page + 1)">
                    Siguiente
                </Button>
            </div>
        </div>
    </div>

    <!-- Modal Crear Cita -->
    <Dialog :open="isCreateModalOpen" @update:open="isCreateModalOpen = $event">
        <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Agendar Nueva Cita</DialogTitle>
            </DialogHeader>
            <form @submit.prevent="submitCreate" class="space-y-4">
                <div class="space-y-2">
                    <Label for="appointment-customer">Cliente</Label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="appointment-customer"
                            v-model="customerQuery"
                            class="pr-10 pl-9"
                            placeholder="Busca por nombre o identificación"
                            autocomplete="off"
                            @focus="isCustomerLookupOpen = true"
                            @keydown.esc="isCustomerLookupOpen = false"
                            @blur="closeCustomerLookupAfterBlur"
                        />
                        <button
                            v-if="selectedCustomer"
                            type="button"
                            class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            aria-label="Quitar cliente seleccionado"
                            @mousedown.prevent
                            @click="clearSelectedCustomer"
                        >
                            <XCircle class="size-4" />
                        </button>

                        <div
                            v-if="isCustomerLookupOpen && customerQuery.trim().length >= 2 && !selectedCustomer"
                            class="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-float"
                        >
                            <div v-if="customerLookup.processing" class="px-3 py-2 text-sm text-muted-foreground">
                                Buscando clientes…
                            </div>
                            <template v-else>
                                <button
                                    v-for="customer in customerResults"
                                    :key="customer.id"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-left transition-colors hover:bg-accent"
                                    @mousedown.prevent
                                    @click="selectCustomer(customer)"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium">{{ customer.name }}</span>
                                        <span v-if="customer.identification" class="block truncate text-xs text-muted-foreground">ID: {{ customer.identification }}</span>
                                    </span>
                                    <Check class="size-4 shrink-0 text-muted-foreground" />
                                </button>
                                <p v-if="customerResults.length === 0" class="px-3 py-2 text-sm text-muted-foreground">
                                    No encontramos clientes con esa búsqueda.
                                </p>
                            </template>
                        </div>
                    </div>
                    <p v-if="selectedCustomer" class="text-xs text-muted-foreground">
                        Cliente seleccionado: <span class="font-medium text-foreground">{{ selectedCustomer.name }}</span>
                        <span v-if="selectedCustomer.identification"> · ID: {{ selectedCustomer.identification }}</span>
                    </p>
                    <p v-else-if="customerQuery.trim().length > 0 && customerQuery.trim().length < 2" class="text-xs text-muted-foreground">
                        Escribe al menos dos caracteres para buscar.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        ¿El cliente no existe?
                        <Link href="/customers" class="text-primary hover:underline font-medium">Créalo aquí</Link>
                    </p>
                    <InputError :message="createForm.errors.customer_id" />
                </div>
                <div class="space-y-2">
                    <Label>Barbero Asignado</Label>
                    <Select v-model="createForm.user_id" required>
                        <SelectTrigger><SelectValue placeholder="Seleccione un barbero" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="b in barbers" :key="b.id" :value="b.id.toString()">{{ b.name }}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="createForm.errors.user_id" />
                </div>
                <div class="space-y-2">
                    <Label>Servicio</Label>
                    <Select v-model="createForm.service_id" required>
                        <SelectTrigger><SelectValue placeholder="Seleccione un servicio" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="s in services" :key="s.id" :value="s.id.toString()">{{ s.name }} ({{ formatPrice(s.price) }})</SelectItem>
                        </SelectContent>
                    </Select>
                    <p class="text-xs text-muted-foreground">
                        ¿Falta un servicio?
                        <Link href="/services" class="text-primary hover:underline font-medium">Créalo aquí</Link>
                    </p>
                    <InputError :message="createForm.errors.service_id" />
                </div>
                <div class="space-y-2">
                    <Label>Fecha</Label>
                    <Input type="date" v-model="selectedDate" :min="today" required />
                </div>
                <div class="space-y-2">
                    <Label>Horario disponible</Label>
                    <Select v-model="createForm.start_time" :disabled="slots.processing || !createForm.user_id || availableSlots.length === 0">
                        <SelectTrigger class="w-full">
                            <SelectValue :placeholder="slotsPlaceholder" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="slot in availableSlots" :key="slot.value" :value="slot.value">
                                {{ slot.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="createForm.user_id && selectedDate && !slots.processing && availableSlots.length === 0" class="text-xs text-amber-600">
                        No hay cupos para esa fecha. Prueba otro día u otro barbero.
                    </p>
                    <p v-else class="text-xs text-muted-foreground">
                        Los horarios se calculan con la jornada del negocio y la duración del servicio.
                    </p>
                    <InputError :message="createForm.errors.start_time" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="isCreateModalOpen = false">Cancelar</Button>
                    <Button type="submit" :disabled="createForm.processing">
                        <Spinner v-if="createForm.processing" class="h-4 w-4" />
                        {{ createForm.processing ? 'Guardando…' : 'Guardar Cita' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <!-- Modal Actualizar Estado (Reglas de Negocio / Auditoría) -->
    <Dialog :open="isStatusModalOpen" @update:open="isStatusModalOpen = $event">
        <DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <DialogHeader>
                <DialogTitle class="uppercase">Marcar como {{ targetStatus }}</DialogTitle>
                <DialogDescription>
                    Estás a punto de cambiar el estado de la cita de {{ selectedAppointment?.customer?.name }}.
                </DialogDescription>
            </DialogHeader>
            <form @submit.prevent="updateStatus" class="space-y-4">
                
                <!-- Justificación requerida para Cancelar o Reagendar -->
                <div v-if="targetStatus === 'cancelada' || targetStatus === 'reagendada'" class="space-y-2">
                    <Label class="text-red-500 font-bold">Justificación (Obligatoria para Auditoría)</Label>
                    <Input v-model="statusForm.justification" placeholder="Ej. El cliente llamó para cancelar" required minlength="5" />
                    <span class="text-xs text-muted-foreground">Esta acción será revisada por el Administrador.</span>
                    <InputError :message="statusForm.errors.justification" />
                </div>

                <!-- Aprobación del cliente requerida para Adelantar -->
                <div v-if="targetStatus === 'adelantada'" class="mt-4 space-y-2">
                    <div class="flex items-center space-x-2">
                        <input type="checkbox" id="client_approved" v-model="statusForm.client_approved" class="w-4 h-4 rounded" required />
                        <Label for="client_approved">Confirmo que el cliente aprobó el adelanto de su cita.</Label>
                    </div>
                    <InputError :message="statusForm.errors.client_approved" />
                </div>

                <!-- Método de pago al Completar (genera la venta para las métricas) -->
                <div v-if="targetStatus === 'completada'" class="space-y-2">
                    <Label>Método de Pago</Label>
                    <Select v-model="statusForm.payment_method" required>
                        <SelectTrigger><SelectValue placeholder="Seleccione método de pago" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="efectivo">Efectivo</SelectItem>
                            <SelectItem value="transferencia">Transferencia</SelectItem>
                            <SelectItem value="tarjeta">Tarjeta</SelectItem>
                        </SelectContent>
                    </Select>
                    <span class="text-xs text-muted-foreground">Se registrará la venta por {{ formatPrice(selectedAppointment?.price) }} y el cliente acumulará puntos.</span>
                    <InputError :message="statusForm.errors.payment_method" />
                </div>

                <div v-if="targetStatus === 'completada' && statusForm.payment_method === 'efectivo'" class="space-y-2 rounded-lg border border-dashed p-3">
                    <Label for="service-cash-received">Efectivo recibido</Label>
                    <Input id="service-cash-received" v-model="statusForm.cash_received" type="number" min="0" step="0.01" placeholder="Ej. 50000" />
                    <div v-if="statusForm.cash_received !== ''" class="text-sm">
                        <p v-if="cashShortfall > 0" class="font-medium text-destructive">Faltan {{ formatPrice(cashShortfall) }} para cubrir el servicio.</p>
                        <p v-else class="font-medium text-emerald-600">Cambio a devolver: {{ formatPrice(changeDue) }}</p>
                        <p v-if="cashRegister" class="text-muted-foreground">Efectivo esperado en caja: {{ formatPrice(cashRegister.expected_amount) }}</p>
                        <p v-if="!hasEnoughCashForChange" class="font-medium text-destructive">La caja no tiene suficiente efectivo para ese cambio.</p>
                    </div>
                    <p v-if="!cashRegister" class="text-xs text-amber-600">No hay una caja abierta: el cambio se calcula, pero no puede validarse contra el saldo disponible.</p>
                    <InputError :message="statusForm.errors.cash_received" />
                </div>

                <DialogFooter class="mt-4">
                    <Button type="button" variant="outline" @click="isStatusModalOpen = false">Cerrar</Button>
                    <Button type="submit" :disabled="statusForm.processing || (targetStatus === 'completada' && statusForm.payment_method === 'efectivo' && (cashShortfall > 0 || !hasEnoughCashForChange))">
                        <Spinner v-if="statusForm.processing" class="h-4 w-4" />
                        {{ statusForm.processing ? 'Guardando…' : 'Confirmar Cambio' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
