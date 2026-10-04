<template>
  <thead :class="customClass ?? 'bg-muted/40'">
    <slot />
  </thead>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
