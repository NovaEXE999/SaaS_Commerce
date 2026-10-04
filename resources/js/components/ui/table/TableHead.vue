<template>
  <th
    :class="
      customClass ??
      'h-11 whitespace-nowrap border-b border-border px-3 text-left align-middle text-xs font-semibold text-muted-foreground'
    "
  >
    <slot />
  </th>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
