<template>
  <tr
    :class="
      customClass ??
      'border-b border-border/60 transition-colors hover:bg-muted/45 last:border-0'
    "
  >
    <slot />
  </tr>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
