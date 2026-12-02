<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard, register } from '@/routes';

/**
 * Llamada a la acción de los landings.
 *
 * El copy cambia según el estado de autenticación y el contexto: un
 * visitante nuevo ve "Crear negocio", un cliente existente ve "Agendar
 * cita" y un operador ve "Ir al panel". Centralizarlo evita que las tres
 * landings diverjan en el mensaje de conversión, que es el elemento con
 * más impacto en el ingreso.
 */
type Props = {
    /** Qué acción decking prioriza este negocio. */
    intent?: 'register' | 'booking' | 'neutral';
    /** Texto del botón principal. */
    label?: string;
    /** Texto del botón secundario. */
    secondaryLabel?: string;
    /** Destino explícito del CTA principal (gana sobre la lógica por defecto). */
    href?: string;
    size?: 'default' | 'lg';
};

const props = withDefaults(defineProps<Props>(), {
    intent: 'neutral',
    label: '',
    secondaryLabel: '',
    href: '',
    size: 'lg',
});

const page = usePage();
const user = computed(() => (page.props.auth as any)?.user);

const resolved = computed(() => {
    if (user.value) {
        return {
            primary: props.label || 'Ir a mi panel',
            href: props.href || dashboard.url(),
            secondary: props.secondaryLabel,
            secondaryHref: '',
        };
    }

    if (props.intent === 'booking') {
        return {
            primary: props.label || 'Reservar mi cita',
            href: props.href || '#reservar',
            secondary: props.secondaryLabel,
            secondaryHref: '',
        };
    }

    return {
        primary: props.label || 'Crear mi negocio gratis',
        href: props.href || register.url(),
        secondary: props.secondaryLabel,
        secondaryHref: '',
    };
});
</script>

<template>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <Link :href="resolved.href">
            <Button :size="props.size" class="group rounded-full px-7">
                {{ resolved.primary }}
                <ArrowRight
                    class="size-4 transition-transform duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)] group-hover:translate-x-0.5"
                />
            </Button>
        </Link>

        <a
            v-if="props.secondaryLabel && !user"
            href="#como-funciona"
        >
            <Button
                variant="outline"
                :size="props.size"
                class="rounded-full px-7"
            >
                {{ props.secondaryLabel }}
            </Button>
        </a>
    </div>
</template>