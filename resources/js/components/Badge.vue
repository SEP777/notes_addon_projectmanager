<script setup lang="ts">
defineProps<{ tone?: string }>();
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tone ?? 'bg-muted text-muted-foreground'"
        ><slot
    /></span>
</template>
