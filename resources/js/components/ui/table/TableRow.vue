<template>
  <tr
    :class="
      customClass ??
      'border-b border-border/60 transition-colors last:border-0'
    "
  >
    <slot />
  </tr>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
