<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { formatDateTime } from './types';
import type { ActivityEntry } from './types';

defineProps<{ entries: ActivityEntry[]; showProject?: boolean }>();
</script>

<template>
    <p v-if="entries.length === 0" class="text-sm text-muted-foreground">
        Noch keine Aktivitäten.
    </p>
    <ol v-else class="divide-y rounded-md border">
        <li
            v-for="entry in entries"
            :key="entry.id"
            class="grid gap-0.5 px-3 py-2 text-sm"
        >
            <div class="flex flex-wrap items-baseline gap-2">
                <span class="font-medium">{{ entry.label }}</span>
                <Link
                    v-if="entry.subject_id && entry.subject"
                    :href="`/notes/${entry.subject_id}`"
                    class="text-amber-700 hover:underline dark:text-amber-400"
                    >{{ entry.subject }}</Link
                >
                <span v-else-if="entry.subject">{{ entry.subject }}</span>
                <span v-if="entry.meta?.status" class="text-muted-foreground"
                    >→ {{ entry.meta.status }}</span
                >
                <span v-if="entry.meta?.column" class="text-muted-foreground"
                    >→ {{ entry.meta.column }}</span
                >
            </div>
            <div class="text-xs text-muted-foreground">
                {{ formatDateTime(entry.at) }}
                <template v-if="showProject && entry.project_title">
                    ·
                    <Link
                        :href="`/projektmanagement/projekte/${entry.project_id}`"
                        class="hover:underline"
                        >{{ entry.project_title }}</Link
                    >
                </template>
            </div>
        </li>
    </ol>
</template>
