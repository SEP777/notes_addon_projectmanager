<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Input } from '@/components/ui/input';
import Badge from '../components/Badge.vue';
import PmNav from '../components/PmNav.vue';
import {
    PRIORITIES,
    formatDate,
    priorityClass,
    selectClass,
} from '../components/types';
import type { Task } from '../components/types';

const props = defineProps<{
    tasks: Task[];
    projects: { id: number; title: string }[];
    milestones: { id: number; title: string; project_id: number }[];
    today: string;
}>();

const views = [
    { key: 'alle', label: 'Alle' },
    { key: 'offen', label: 'Offen' },
    { key: 'heute', label: 'Heute fällig' },
    { key: 'demnaechst', label: 'Demnächst' },
    { key: 'ueberfaellig', label: 'Überfällig' },
    { key: 'blockiert', label: 'Blockiert' },
    { key: 'erledigt', label: 'Erledigt' },
];
const params = new URLSearchParams(window.location.search);
const view = ref(
    views.some((v) => v.key === params.get('ansicht'))
        ? params.get('ansicht')!
        : 'offen',
);
const project = ref('');
const status = ref('');
const priority = ref('');
const milestone = ref('');
const search = ref('');

const inAWeek = new Date(`${props.today}T00:00:00`);
inAWeek.setDate(inAWeek.getDate() + 7);
const soon = inAWeek.toISOString().slice(0, 10);

function inView(t: Task): boolean {
    switch (view.value) {
        case 'offen':
            return !t.done;
        case 'heute':
            return !t.done && t.due === props.today;
        case 'demnaechst':
            return (
                !t.done &&
                t.due !== null &&
                t.due > props.today &&
                t.due <= soon
            );
        case 'ueberfaellig':
            return t.overdue;
        case 'blockiert':
            return t.blocked;
        case 'erledigt':
            return t.done;
        default:
            return true;
    }
}

const shown = computed(() =>
    props.tasks
        .filter(
            (t) =>
                inView(t) &&
                (project.value === '' ||
                    String(t.project_id ?? 'ohne') === project.value) &&
                (status.value === '' || t.status === status.value) &&
                (priority.value === '' || t.priority === priority.value) &&
                (milestone.value === '' ||
                    String(t.milestone_id) === milestone.value) &&
                t.title
                    .toLowerCase()
                    .includes(search.value.trim().toLowerCase()),
        )
        .sort((a, b) => (a.due ?? '9999').localeCompare(b.due ?? '9999')),
);
</script>

<template>
    <Head title="Alle Aufgaben" />

    <div class="mx-auto grid w-full max-w-4xl grid-cols-1 gap-4 p-4">
        <Heading
            title="Alle Aufgaben"
            description="Deine Notes-Aufgaben über alle Projekte – auch ohne Projekt."
            help="projektmanagement"
        />
        <PmNav />

        <div
            class="flex gap-1 overflow-x-auto pb-2"
            role="tablist"
            aria-label="Ansicht"
            data-no-swipe
        >
            <button
                v-for="v in views"
                :key="v.key"
                type="button"
                role="tab"
                :aria-selected="view === v.key"
                class="min-h-11 shrink-0 rounded-full border px-3 text-sm whitespace-nowrap"
                :class="
                    view === v.key
                        ? 'border-amber-500 bg-amber-500/15 text-amber-800 dark:text-amber-300'
                        : 'text-muted-foreground'
                "
                @click="view = v.key"
            >
                {{ v.label }}
            </button>
        </div>

        <div class="flex flex-wrap gap-2">
            <Input
                v-model="search"
                type="search"
                placeholder="Aufgaben suchen"
                aria-label="Aufgaben suchen"
                class="h-11 min-w-40 flex-1 text-base"
            />
            <select v-model="project" :class="selectClass" aria-label="Projekt">
                <option value="">Alle Projekte</option>
                <option v-for="p in projects" :key="p.id" :value="String(p.id)">
                    {{ p.title || 'Ohne Titel' }}
                </option>
                <option value="ohne">Ohne Projekt</option>
            </select>
            <select v-model="status" :class="selectClass" aria-label="Status">
                <option value="">Jeder Status</option>
                <option
                    v-for="s in ['Offen', 'In Arbeit', 'Erledigt']"
                    :key="s"
                    :value="s"
                >
                    {{ s }}
                </option>
            </select>
            <select
                v-model="priority"
                :class="selectClass"
                aria-label="Priorität"
            >
                <option value="">Jede Priorität</option>
                <option v-for="p in PRIORITIES" :key="p" :value="p">
                    {{ p }}
                </option>
            </select>
            <select
                v-model="milestone"
                :class="selectClass"
                aria-label="Meilenstein"
            >
                <option value="">Jeder Meilenstein</option>
                <option
                    v-for="m in milestones.filter(
                        (m) =>
                            project === '' || String(m.project_id) === project,
                    )"
                    :key="m.id"
                    :value="String(m.id)"
                >
                    {{ m.title }}
                </option>
            </select>
        </div>

        <p v-if="shown.length === 0" class="text-sm text-muted-foreground">
            Keine Aufgaben in dieser Ansicht.
        </p>
        <ul v-else class="divide-y rounded-md border">
            <li v-for="t in shown" :key="t.id">
                <Link
                    :href="`/notes/${t.id}`"
                    class="grid min-h-11 gap-1 px-3 py-2 hover:bg-muted"
                >
                    <span
                        class="text-sm font-medium"
                        :class="
                            t.done ? 'text-muted-foreground opacity-50' : ''
                        "
                        >{{ t.title || 'Ohne Titel' }}</span
                    >
                    <span
                        class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                    >
                        <span>{{ t.project_title ?? 'Ohne Projekt' }}</span>
                        <span>{{ t.status }}</span>
                        <Badge
                            v-if="t.priority"
                            :tone="priorityClass(t.priority)"
                            >{{ t.priority }}</Badge
                        >
                        <span
                            v-if="t.due"
                            class="inline-flex items-center gap-1"
                            :class="
                                t.overdue
                                    ? 'font-medium text-red-600 dark:text-red-400'
                                    : ''
                            "
                            ><CalendarDays class="size-3" />{{
                                formatDate(t.due)
                            }}</span
                        >
                        <span
                            v-if="t.blocked"
                            class="inline-flex items-center gap-1 text-red-600 dark:text-red-400"
                            ><Lock class="size-3" />blockiert</span
                        >
                        <span v-if="t.milestone_title"
                            >◆ {{ t.milestone_title }}</span
                        >
                    </span>
                </Link>
            </li>
        </ul>
    </div>
</template>
