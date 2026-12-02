<script setup lang="ts">
import { computed } from 'vue';

type Props = {
    /** Nombre del negocio dueño del landing. Si se omite, la atribución es de NovaSaaS. */
    businessName?: string;
    /** Muestra la fila de enlaces de producto. */
    showProductLinks?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    businessName: '',
    showProductLinks: true,
});

const year = computed(() => new Date().getFullYear());

const productLinks = [
    { label: 'Tiendas', href: '/?tipo=tienda' },
    { label: 'Papelerías', href: '/?tipo=papeleria' },
    { label: 'Barberías', href: '/?tipo=barberia' },
];

const companyLinks = [
    { label: 'Iniciar sesión', href: '/login' },
    { label: 'Crear negocio', href: '/register' },
];
</script>

<template>
    <footer class="hairline-t bg-background">
        <div class="mx-auto w-full max-w-6xl px-5 py-14 md:px-8">
            <div class="grid gap-10 md:grid-cols-[2fr_1fr_1fr]">
                <!-- Marca -->
                <div class="max-w-xs">
                    <div class="flex items-center gap-2.5">
                        <img
                            src="/images/nova-logo.png"
                            alt="NovaSaaS"
                            class="h-7 w-auto dark:invert"
                        />
                        <span class="text-[15px] font-semibold tracking-tight">
                            {{ props.businessName || 'NovaSaaS' }}
                        </span>
                    </div>
                    <p class="mt-4 text-[13px] leading-relaxed text-muted-foreground">
                        Control total con crecimiento exponencial. Trazabilidad de
                        cada venta, cada producto y cada cita.
                    </p>
                </div>

                <!-- Producto -->
                <div v-if="props.showProductLinks">
                    <p class="text-[13px] font-semibold">Producto</p>
                    <ul class="mt-4 flex flex-col gap-2.5">
                        <li v-for="link in productLinks" :key="link.href">
                            <a
                                :href="link.href"
                                class="text-[13px] text-muted-foreground transition-colors duration-300 hover:text-foreground"
                            >
                                {{ link.label }}
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Acceso -->
                <div>
                    <p class="text-[13px] font-semibold">Acceso</p>
                    <ul class="mt-4 flex flex-col gap-2.5">
                        <li v-for="link in companyLinks" :key="link.href">
                            <a
                                :href="link.href"
                                class="text-[13px] text-muted-foreground transition-colors duration-300 hover:text-foreground"
                            >
                                {{ link.label }}
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Línea legal -->
            <div
                class="mt-12 flex flex-col gap-3 border-t border-border/60 pt-6 text-[12px] text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
            >
                <p>
                    © {{ year }}
                    {{ props.businessName || 'NovaSaaS' }}. Todos los derechos
                    reservados.
                </p>
                <p class="flex items-center gap-1.5">
                    <template v-if="props.businessName">
                        Impulsado por
                        <img
                            src="/images/nova-logo.png"
                            alt="NovaSaaS"
                            class="h-4 w-auto dark:invert"
                        />
                        <span class="font-medium text-foreground">NovaSaaS</span>
                    </template>
                    <template v-else>
                        Hecho con obsesión por el detalle
                    </template>
                </p>
            </div>
        </div>
    </footer>
</template>