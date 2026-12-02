import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Detecta si un elemento ya entró en el viewport para disparar la
 * animación de aparición (clase `reveal` → `reveal-visible`).
 *
 * IntersectionObserver en lugar de listener de scroll porque:
 * - No fuerza reflow en cada frame.
 * - Se desconecta solo al desmontar.
 */
export function useReveal(options?: IntersectionObserverInit) {
    const target = ref<HTMLElement | null>(null);
    const isVisible = ref(false);

    let observer: IntersectionObserver | null = null;

    onMounted(() => {
        if (!target.value || typeof IntersectionObserver === 'undefined') {
            isVisible.value = true;
            return;
        }

        observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    isVisible.value = true;
                    // Deja de observar: la animación es de un solo disparo.
                    observer?.disconnect();
                    observer = null;
                }
            }
        }, options ?? { threshold: 0.15, rootMargin: '0px 0px -60px 0px' });

        observer.observe(target.value);
    });

    onUnmounted(() => {
        observer?.disconnect();
        observer = null;
    });

    return { target, isVisible };
}