<template>
  <td
    :class="
      customClass ??
      'px-3 py-2.5 align-middle text-sm text-foreground'
    "
  >
    <slot />
  </td>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
