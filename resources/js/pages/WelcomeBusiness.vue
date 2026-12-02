<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Gift, PackageCheck, Search, ShoppingBag, Sparkles } from '@lucide/vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { Input } from '@/components/ui/input';
import { useReveal } from '@/composables/useReveal';

const props = defineProps<{
    business: {
        id: number;
        name: string;
        type: string;
    };
    products?: Array<{
        id: number;
        name: string;
        description: string | null;
        price: string;
        stock: number;
    }>;
}>();

const isPapeleria = computed(() => props.business.type === 'papeleria');

const content = computed(() =>
    isPapeleria.value
        ? {
              eyebrow: 'Papelería y útiles',
              title: 'Todo para tu estudio y tu oficina.',
              subtitle:
                  'Explora el catálogo, acumula puntos con cada compra y recibe atención personalizada en cada visita.',
          }
        : {
              eyebrow: 'Tienda y minimarket',
              title: 'Tu tienda de barrio, más cerca de ti.',
              subtitle:
                  'Explora el catálogo, acumula puntos con cada compra y paga como prefieras: efectivo, transferencia o tarjeta.',
          },
);

const formatPrice = (value: string | number) => {
    const amount = typeof value === 'number' ? value : parseFloat(value ?? 0);
    return isNaN(amount) ? '$0' : `$${amount.toLocaleString('es-CO')}`;
};

/** Puntos que el cliente ganará con este producto (1 por cada $5.000). */
const pointsFor = (price: string) => Math.floor(parseFloat(price ?? 0) / 5000);

// El catálogo llega acotado desde el backend, así que el buscador es local:
// filtrar en el cliente es instantáneo y no castiga la base de datos.
const search = ref('');

const visibleProducts = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return props.products ?? [];
    }

    return (props.products ?? []).filter((product) =>
        product.name.toLowerCase().includes(term),
    );
});

const { target: catalogTarget, isVisible: catalogVisible } = useReveal();
const { target: benefitsTarget, isVisible: benefitsVisible } = useReveal();
</script>

<template>
    <Head :title="`${props.business.name} — Catálogo`" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <MarketingHeader
            :brand="props.business.name"
            :links="[
                { label: 'Catálogo', href: '#catalogo' },
                { label: 'Beneficios', href: '#beneficios' },
            ]"
        />

        <!-- ============================================================
             Hero
             ============================================================ -->
        <section class="relative overflow-hidden">
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-aurora"
            ></div>

            <div
                class="mx-auto flex w-full max-w-6xl flex-col items-center gap-8 px-5 py-24 text-center md:px-8 md:py-36"
            >
                <p class="eyebrow text-[11px] tracking-[0.16em] text-primary">
                    {{ content.eyebrow }}
                </p>

                <h1
                    class="max-w-3xl text-[40px] font-semibold leading-[1.05] tracking-[-0.03em] sm:text-[56px] lg:text-[68px]"
                >
                    {{ content.title }}
                </h1>

                <p
                    class="max-w-2xl text-[17px] leading-relaxed text-muted-foreground sm:text-[21px]"
                >
                    {{ content.subtitle }}
                </p>

                <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                    <a href="#catalogo">
                        <span
                            class="inline-flex items-center gap-2 rounded-full bg-primary px-7 py-3 text-[15px] font-medium text-primary-foreground shadow-soft transition-all duration-300 hover:bg-primary/90 hover:shadow-lift"
                        >
                            <ShoppingBag class="size-4" />
                            Ver catálogo
                        </span>
                    </a>
                    <a
                        href="/register"
                        class="inline-flex items-center gap-2 rounded-full border bg-card px-7 py-3 text-[15px] font-medium shadow-soft transition-all duration-300 hover:bg-accent"
                    >
                        También tengo un negocio
                    </a>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Beneficios
             ============================================================ -->
        <section
            id="beneficios"
            class="scroll-mt-20 border-t border-border/60 bg-muted/30"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-20 md:px-8 md:py-24"
            >
                <div
                    ref="benefitsTarget"
                    class="reveal grid gap-8 sm:grid-cols-3"
                    :class="benefitsVisible && 'reveal-visible'"
                >
                    <div
                        v-for="(benefit, index) in [
                            {
                                icon: Gift,
                                title: 'Puntos en cada compra',
                                body: 'Acumula 1 punto por cada $5.000 y canjéalos por descuento cuando vuelvas.',
                            },
                            {
                                icon: PackageCheck,
                                title: 'Inventario al día',
                                body: 'Los productos que ves están disponibles. Stock controlado en tiempo real.',
                            },
                            {
                                icon: Sparkles,
                                title: 'Atención personalizada',
                                body: 'Tu historial de compras nos permite atenderte mejor en cada visita.',
                            },
                        ]"
                        :key="index"
                        class="flex flex-col items-start gap-3.5"
                        :style="{ '--stagger-index': index }"
                    >
                        <div
                            class="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <component :is="benefit.icon" class="size-5" />
                        </div>
                        <h3
                            class="text-[17px] font-semibold tracking-tight"
                        >
                            {{ benefit.title }}
                        </h3>
                        <p
                            class="text-[15px] leading-relaxed text-muted-foreground"
                        >
                            {{ benefit.body }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================
             Catálogo
             ============================================================ -->
        <section
            id="catalogo"
            class="scroll-mt-20 border-t border-border/60"
        >
            <div
                class="mx-auto w-full max-w-6xl px-5 py-20 md:px-8 md:py-28"
            >
                <SectionHeading
                    align="left"
                    eyebrow="Catálogo"
                    title="Productos disponibles"
                    description="Una muestra de lo que tienes para llevar hoy."
                />

                <!-- Buscador -->
                <div class="relative mt-10 max-w-sm">
                    <Search
                        class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        placeholder="Buscar producto…"
                        aria-label="Buscar producto"
                        class="h-11 rounded-full pl-10"
                    />
                </div>

                <!-- Rejilla -->
                <div
                    v-if="visibleProducts.length"
                    ref="catalogTarget"
                    class="reveal mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    :class="catalogVisible && 'reveal-visible'"
                >
                    <article
                        v-for="product in visibleProducts"
                        :key="product.id"
                        class="group flex flex-col gap-3 rounded-2xl border border-border/70 bg-card p-5 shadow-soft transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-1 hover:shadow-lift"
                    >
                        <div
                            class="flex aspect-4/3 items-center justify-center rounded-xl bg-muted/60"
                        >
                            <ShoppingBag
                                class="size-7 text-muted-foreground transition-colors duration-500 group-hover:text-primary"
                            />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <h3
                                class="text-[15px] font-medium leading-snug tracking-tight"
                            >
                                {{ product.name }}
                            </h3>
                            <p
                                v-if="product.description"
                                class="text-[13px] leading-snug text-muted-foreground"
                            >
                                {{ product.description }}
                            </p>
                        </div>

                        <div
                            class="mt-auto flex items-end justify-between gap-2 pt-2"
                        >
                            <div class="flex flex-col">
                                <span
                                    class="text-[18px] font-semibold tabular-nums tracking-tight"
                                >
                                    {{ formatPrice(product.price) }}
                                </span>
                                <span
                                    v-if="pointsFor(product.price) > 0"
                                    class="text-[12px] text-muted-foreground"
                                >
                                    +{{ pointsFor(product.price) }} pts
                                </span>
                            </div>
                            <span
                                class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-[11px] text-muted-foreground"
                            >
                                {{ product.stock }} disp.
                            </span>
                        </div>
                    </article>
                </div>

                <!-- Sin resultados -->
                <div
                    v-else
                    class="mt-8 rounded-2xl border border-dashed border-border py-20 text-center"
                >
                    <ShoppingBag
                        class="mx-auto size-8 text-muted-foreground"
                    />
                    <p class="mt-3 text-[15px] text-muted-foreground">
                        {{
                            search
                                ? `No encontramos "${search}".`
                                : 'El catálogo estará disponible muy pronto. Visítanos en tienda.'
                        }}
                    </p>
                </div>
            </div>
        </section>

        <MarketingFooter :business-name="props.business.name" />
    </div>
</template>