<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, X } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

type Props = {
    /** Nombre del negocio. Si se omite, se muestra la marca NovaSaaS. */
    brand?: string;
    /** Muestra el acceso al turnero en vivo (solo barbería). */
    showTurnero?: boolean;
    /** Anclas de navegación del landing. */
    links?: Array<{ label: string; href: string }>;
};

const props = withDefaults(defineProps<Props>(), {
    brand: '',
    showTurnero: false,
    links: () => [],
});

const page = usePage();
const user = computed(() => (page.props.auth as any)?.user);

const isMenuOpen = ref(false);
const isScrolled = ref(false);

const onScroll = () => {
    isScrolled.value = window.scrollY > 8;
};

const closeMenu = () => {
    isMenuOpen.value = false;
};

// Bloquea el scroll del body mientras el panel móvil está abierto.
watch(isMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});

onMounted(() => {
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});

onUnmounted(() => {
    window.removeEventListener('scroll', onScroll);
    document.body.style.overflow = '';
});
</script>

<template>
    <header
        class="sticky top-0 z-50 transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
        :class="
            isScrolled
                ? 'border-b border-border/80 bg-background/95 backdrop-blur-sm'
                : 'bg-transparent'
        "
    >
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between px-5 md:px-8"
        >
            <!-- Marca -->
            <Link
                href="/"
                class="flex items-center gap-2.5 transition-opacity duration-300 hover:opacity-70"
            >
                <img
                    src="/images/nova-logo.png"
                    alt="NovaSaaS"
                    class="h-8 w-auto dark:invert"
                />
                <span class="text-[15px] font-semibold tracking-tight">
                    {{ props.brand || 'NovaSaaS' }}
                </span>
            </Link>

            <!-- Navegación de escritorio -->
            <nav
                v-if="props.links.length"
                class="absolute left-1/2 hidden -translate-x-1/2 items-center gap-8 md:flex"
            >
                <a
                    v-for="link in props.links"
                    :key="link.href"
                    :href="link.href"
                    class="text-[13px] font-medium text-foreground/70 transition-colors duration-300 hover:text-foreground"
                >
                    {{ link.label }}
                </a>
            </nav>

            <!-- Acciones -->
            <div class="flex items-center gap-2">
                <Link
                    v-if="props.showTurnero"
                    href="/turnero"
                    class="hidden text-[13px] font-medium text-foreground/70 transition-colors duration-300 hover:text-foreground md:inline-flex"
                >
                    Turnero en vivo
                </Link>

                <template v-if="user">
                    <Link :href="dashboard.url()" class="hidden sm:block">
                        <Button size="sm" class="rounded-lg px-5">
                            Ir al panel
                        </Button>
                    </Link>
                </template>
                <template v-else>
                    <Link :href="login.url()" class="hidden sm:block">
                        <Button variant="ghost" size="sm" class="rounded-lg">
                            Iniciar sesión
                        </Button>
                    </Link>
                    <Link :href="register.url()">
                        <Button size="sm" class="rounded-lg px-5">
                            Crear negocio
                        </Button>
                    </Link>
                </template>

                <button
                    type="button"
                    class="ml-1 inline-flex size-9 items-center justify-center rounded-lg text-foreground transition-colors duration-300 hover:bg-foreground/5 md:hidden"
                    :aria-expanded="isMenuOpen"
                    aria-label="Abrir menú"
                    @click="isMenuOpen = !isMenuOpen"
                >
                    <X v-if="isMenuOpen" class="size-5" />
                    <Menu v-else class="size-5" />
                </button>
            </div>
        </div>

        <!-- Panel móvil -->
        <Transition
            enter-active-class="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
            enter-from-class="opacity-0 -translate-y-2"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="opacity-0 -translate-y-2"
        >
            <div v-if="isMenuOpen" class="border-b border-border bg-background md:hidden">
                <div class="flex flex-col gap-1 px-5 py-6">
                    <a
                        v-for="link in props.links"
                        :key="link.href"
                        :href="link.href"
                        class="py-2.5 text-[17px] font-medium tracking-tight"
                        @click="closeMenu"
                    >
                        {{ link.label }}
                    </a>

                    <div class="mt-4 flex flex-col gap-2">
                        <template v-if="user">
                            <Link :href="dashboard.url()" @click="closeMenu">
                                <Button class="w-full rounded-lg" size="lg">
                                    Ir al panel
                                </Button>
                            </Link>
                        </template>
                        <template v-else>
                            <Link :href="login.url()" @click="closeMenu">
                                <Button
                                    variant="outline"
                                    class="w-full rounded-lg"
                                    size="lg"
                                >
                                    Iniciar sesión
                                </Button>
                            </Link>
                            <Link :href="register.url()" @click="closeMenu">
                                <Button class="w-full rounded-lg" size="lg">
                                    Crear negocio
                                </Button>
                            </Link>
                        </template>
                    </div>
                </div>
            </div>
        </Transition>
    </header>
</template>
