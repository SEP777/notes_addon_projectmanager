<script setup lang="ts">
defineProps<{ value: number | null; label?: string }>();
</script>

<template>
    <div class="grid gap-1">
        <div class="flex justify-between text-xs text-muted-foreground">
            <span>{{ label ?? 'Fortschritt' }}</span>
            <span>{{
                value === null ? 'Noch keine Aufgaben' : `${value} %`
            }}</span>
        </div>
        <div
            class="h-2 overflow-hidden rounded-full bg-muted"
            role="progressbar"
            :aria-valuenow="value ?? 0"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="label ?? 'Fortschritt'"
        >
            <div
                class="h-full rounded-full bg-amber-500"
                :style="{ width: `${value ?? 0}%` }"
            />
        </div>
    </div>
</template>
