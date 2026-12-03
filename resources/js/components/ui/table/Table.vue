<template>
  <div class="w-full overflow-x-auto">
    <table class="w-full min-w-max caption-bottom text-sm" :class="customClass">
      <slot />
    </table>
  </div>
</template>
<script setup lang="ts">
defineProps<{ customClass?: string }>();
</script>
