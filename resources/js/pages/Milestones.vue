<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import Badge from '../components/Badge.vue';
import PmNav from '../components/PmNav.vue';
import ProgressBar from '../components/ProgressBar.vue';
import { formatDate, statusClass } from '../components/types';
import type { Milestone } from '../components/types';

defineProps<{ milestones: Milestone[] }>();
</script>

<template>
    <Head title="Meilensteine" />

    <div class="mx-auto grid w-full max-w-4xl grid-cols-1 gap-4 p-4">
        <Heading
            title="Meilensteine"
            description="Etappen aller Projekte, nach Zieldatum."
            help="projektmanagement"
        />
        <PmNav />
        <p v-if="milestones.length === 0" class="text-sm text-muted-foreground">
            Noch keine Meilensteine. Lege sie im Projekt an.
        </p>
        <Link
            v-for="m in milestones"
            :key="m.id"
            :href="`/projektmanagement/projekte/${m.project_id}?tab=meilensteine`"
            class="grid gap-2 rounded-lg border p-3 hover:bg-muted"
        >
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ m.title }}</span>
                <Badge :tone="statusClass(m.status)">{{ m.status }}</Badge>
                <Badge
                    v-if="m.overdue"
                    tone="bg-red-500/15 text-red-700 dark:text-red-400"
                    >Überfällig</Badge
                >
                <span class="ml-auto text-sm text-muted-foreground">{{
                    formatDate(m.due)
                }}</span>
            </div>
            <span class="text-xs text-muted-foreground">{{
                m.project_title
            }}</span>
            <ProgressBar
                :value="m.progress"
                :label="`${m.done}/${m.total} Aufgaben erledigt`"
            />
        </Link>
    </div>
</template>
