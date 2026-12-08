<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const items = [
    { label: 'Dashboard', href: '/projektmanagement' },
    { label: 'Alle Aufgaben', href: '/projektmanagement/aufgaben' },
    { label: 'Meilensteine', href: '/projektmanagement/meilensteine' },
    { label: 'Aktivitäten', href: '/projektmanagement/aktivitaet' },
    { label: 'Vorlagen', href: '/projektmanagement/vorlagen' },
];
const page = usePage();
const current = computed(() => page.url.split('?')[0]);
</script>

<template>
    <nav
        aria-label="Projektmanagement"
        class="flex gap-1 overflow-x-auto pb-2"
        data-no-swipe
    >
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="flex min-h-11 shrink-0 items-center rounded-md px-3 text-sm whitespace-nowrap hover:bg-muted"
            :class="
                current === item.href
                    ? 'bg-amber-500/15 font-medium text-amber-800 dark:text-amber-300'
                    : 'text-muted-foreground'
            "
            :aria-current="current === item.href ? 'page' : undefined"
            >{{ item.label }}</Link
        >
    </nav>
</template>
