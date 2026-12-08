<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CalendarDays,
    ExternalLink,
    Lock,
    MoreHorizontal,
    Plus,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import ActivityList from '../components/ActivityList.vue';
import Badge from '../components/Badge.vue';
import ProgressBar from '../components/ProgressBar.vue';
import {
    MILESTONE_STATUSES,
    PRIORITIES,
    formatDate,
    priorityClass,
    selectClass,
    statusClass,
} from '../components/types';
import type {
    ActivityEntry,
    Milestone,
    Project,
    Task,
} from '../components/types';

const props = defineProps<{
    project: Project;
    columns: Record<string, string>;
    tasks: Task[];
    milestones: Milestone[];
    stats: {
        total: number;
        done: number;
        open: number;
        overdue: number;
        blocked: number;
        progress: number | null;
        milestones_total: number;
        milestones_reached: number;
        by_column: { label: string; count: number }[];
        by_priority: { label: string; count: number }[];
    };
    activity: ActivityEntry[];
    links: { id: number; note_id: number; title: string }[];
    unassigned: { id: number; title: string }[];
}>();

const tabs = [
    { key: 'uebersicht', label: 'Übersicht' },
    { key: 'board', label: 'Aufgaben' },
    { key: 'meilensteine', label: 'Meilensteine' },
    { key: 'statistik', label: 'Statistiken' },
    { key: 'aktivitaet', label: 'Aktivität' },
    { key: 'notizen', label: 'Notizen' },
];
const initialTab = new URLSearchParams(window.location.search).get('tab');
const tab = ref(tabs.some((t) => t.key === initialTab) ? initialTab! : 'board');

function selectTab(key: string) {
    tab.value = key;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', key);
    window.history.replaceState(window.history.state, '', url);
}

const options = { preserveScroll: true, preserveState: true };

// ── Board ────────────────────────────────────────────────────────────────
const filterPriority = ref('');
const filterMilestone = ref('');
const filterDue = ref('');

const visible = computed(() =>
    props.tasks.filter(
        (t) =>
            (filterPriority.value === '' ||
                (t.priority ?? 'ohne') === filterPriority.value) &&
            (filterMilestone.value === '' ||
                String(t.milestone_id ?? 'ohne') === filterMilestone.value) &&
            (filterDue.value === '' ||
                (filterDue.value === 'ueberfaellig' && t.overdue) ||
                (filterDue.value === 'mit' && t.due !== null) ||
                (filterDue.value === 'ohne' && t.due === null)),
    ),
);

function inColumn(column: string): Task[] {
    return visible.value.filter((t) => t.column === column);
}

function move(task: Task, column: string, position?: number) {
    router.patch(
        `/projektmanagement/aufgaben/${task.id}`,
        position === undefined ? { column } : { column, position },
        options,
    );
}

const dragged = ref<Task | null>(null);
const dropColumn = ref<string | null>(null);

function drop(column: string, before?: Task) {
    const task = dragged.value;
    dragged.value = null;
    dropColumn.value = null;
    if (!task || task.id === before?.id) {
        return;
    }
    const ids = props.tasks
        .filter((t) => t.column === column && t.id !== task.id)
        .map((t) => t.id);
    const position = before ? ids.indexOf(before.id) : ids.length;
    move(task, column, Math.max(position, 0));
}

const newTitle = ref<Record<string, string>>({});

function addTask(column: string) {
    const title = (newTitle.value[column] ?? '').trim();
    if (title === '') {
        return;
    }
    router.post(
        `/projektmanagement/projekte/${props.project.id}/aufgaben`,
        { title, column },
        { ...options, onSuccess: () => (newTitle.value[column] = '') },
    );
}

const assignId = ref('');

function assign() {
    if (assignId.value === '') {
        return;
    }
    router.post(
        `/projektmanagement/projekte/${props.project.id}/aufgaben`,
        { note_id: Number(assignId.value) },
        { ...options, onSuccess: () => (assignId.value = '') },
    );
}

// ── Aufgaben-Dialog ──────────────────────────────────────────────────────
const openTaskId = ref<number | null>(null);
const openTask = computed(
    () => props.tasks.find((t) => t.id === openTaskId.value) ?? null,
);
const blockerId = ref('');
const blockerError = ref('');

function updateTask(task: Task, data: Record<string, string | number | null>) {
    router.patch(`/projektmanagement/aufgaben/${task.id}`, data, options);
}

function addBlocker(task: Task) {
    if (blockerId.value === '') {
        return;
    }
    blockerError.value = '';
    router.post(
        `/projektmanagement/aufgaben/${task.id}/abhaengigkeiten`,
        { blocker_id: Number(blockerId.value) },
        {
            ...options,
            onSuccess: () => (blockerId.value = ''),
            onError: (errors) => (blockerError.value = errors.blocker_id ?? ''),
        },
    );
}

function removeBlocker(dependencyId: number) {
    router.delete(
        `/projektmanagement/abhaengigkeiten/${dependencyId}`,
        options,
    );
}

function detach(task: Task) {
    openTaskId.value = null;
    router.delete(`/projektmanagement/aufgaben/${task.id}/projekt`, options);
}

// ── Meilensteine ─────────────────────────────────────────────────────────
const editing = ref<Milestone | null>(null);

function setMilestoneStatus(m: Milestone, status: string) {
    router.patch(
        `/projektmanagement/meilensteine/${m.id}`,
        { status },
        options,
    );
}

function removeMilestone(m: Milestone) {
    if (confirm(`Meilenstein „${m.title}“ löschen? Die Aufgaben bleiben.`)) {
        router.delete(`/projektmanagement/meilensteine/${m.id}`, options);
    }
}

// ── Notizen ──────────────────────────────────────────────────────────────
const query = ref('');
const results = ref<{ id: number; title: string; type: string | null }[]>([]);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

function searchNotes() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(async () => {
        const response = await fetch(
            `/projektmanagement/notizsuche?q=${encodeURIComponent(query.value)}`,
            { headers: { Accept: 'application/json' } },
        );
        results.value = response.ok ? await response.json() : [];
    }, 250);
}

function link(noteId: number) {
    router.post(
        `/projektmanagement/projekte/${props.project.id}/notizen`,
        { note_id: noteId },
        {
            ...options,
            onSuccess: () => ((query.value = ''), (results.value = [])),
        },
    );
}

function unlink(id: number) {
    router.delete(`/projektmanagement/notizen/${id}`, options);
}

const savingTemplate = ref(false);
const maxBar = (rows: { count: number }[]) =>
    Math.max(1, ...rows.map((r) => r.count));
</script>

<template>
    <Head :title="project.title || 'Projekt'" />

    <div class="mx-auto grid w-full max-w-7xl grid-cols-1 gap-4 p-4">
        <div class="flex flex-wrap items-center gap-2">
            <Link
                href="/projektmanagement"
                class="flex size-11 items-center justify-center rounded-md hover:bg-muted"
                aria-label="Zurück zu den Projekten"
                ><ArrowLeft class="size-5"
            /></Link>
            <h1 class="text-xl font-semibold tracking-tight">
                {{ project.title || 'Ohne Titel' }}
            </h1>
            <Badge v-if="project.status" :tone="statusClass(project.status)">{{
                project.status
            }}</Badge>
            <Link
                :href="`/notes/${project.id}`"
                class="ml-auto inline-flex min-h-11 items-center gap-1 rounded-md px-3 text-sm text-amber-700 hover:bg-muted dark:text-amber-400"
                ><ExternalLink class="size-4" /> Projektnotiz öffnen</Link
            >
        </div>

        <div class="max-w-md">
            <ProgressBar :value="project.progress" label="Projektfortschritt" />
        </div>

        <div
            role="tablist"
            aria-label="Projektbereiche"
            class="flex gap-1 overflow-x-auto border-b pb-2"
            data-no-swipe
        >
            <button
                v-for="t in tabs"
                :key="t.key"
                role="tab"
                type="button"
                :aria-selected="tab === t.key"
                class="min-h-11 shrink-0 rounded-md px-3 text-sm whitespace-nowrap"
                :class="
                    tab === t.key
                        ? 'bg-amber-500/15 font-medium text-amber-800 dark:text-amber-300'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="selectTab(t.key)"
            >
                {{ t.label }}
            </button>
        </div>

        <!-- Übersicht -->
        <section v-if="tab === 'uebersicht'" class="grid gap-6 md:grid-cols-2">
            <div class="grid content-start gap-3">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-lg border p-3">
                        <dt class="text-xs text-muted-foreground">Beginn</dt>
                        <dd>{{ formatDate(project.start) || '–' }}</dd>
                    </div>
                    <div class="rounded-lg border p-3">
                        <dt class="text-xs text-muted-foreground">Ziel</dt>
                        <dd>{{ formatDate(project.due) || '–' }}</dd>
                    </div>
                    <div class="rounded-lg border p-3">
                        <dt class="text-xs text-muted-foreground">Aufgaben</dt>
                        <dd>
                            {{ project.done }} von {{ project.total }} erledigt
                        </dd>
                    </div>
                    <div class="rounded-lg border p-3">
                        <dt class="text-xs text-muted-foreground">
                            Überfällig / blockiert
                        </dt>
                        <dd>{{ project.overdue }} / {{ project.blocked }}</dd>
                    </div>
                </dl>
                <p class="text-sm text-muted-foreground">
                    Titel, Status und Daten änderst du in der Projektnotiz.
                </p>
                <Button
                    variant="outline"
                    class="min-h-11 justify-self-start"
                    @click="savingTemplate = true"
                >
                    Als Vorlage speichern
                </Button>
            </div>
            <div class="grid content-start gap-2">
                <h2 class="text-base font-medium">Meilensteine</h2>
                <p
                    v-if="milestones.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Noch keine Meilensteine.
                </p>
                <ol class="grid gap-2 border-l border-amber-500/50 pl-4">
                    <li
                        v-for="m in milestones"
                        :key="m.id"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span
                            :class="
                                m.status === 'Erreicht'
                                    ? 'text-muted-foreground opacity-50'
                                    : ''
                            "
                            >{{ m.title }}</span
                        >
                        <span
                            class="text-xs"
                            :class="
                                m.overdue
                                    ? 'text-red-600 dark:text-red-400'
                                    : 'text-muted-foreground'
                            "
                            >{{ formatDate(m.due) }}</span
                        >
                    </li>
                </ol>
                <h2 class="mt-4 text-base font-medium">Verknüpfte Notizen</h2>
                <p
                    v-if="links.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Keine.
                </p>
                <Link
                    v-for="l in links.slice(0, 5)"
                    :key="l.id"
                    :href="`/notes/${l.note_id}`"
                    class="flex min-h-11 items-center rounded-md px-2 text-sm hover:bg-muted"
                    >{{ l.title || 'Ohne Titel' }}</Link
                >
            </div>
        </section>

        <!-- Board -->
        <section v-if="tab === 'board'" class="grid gap-3">
            <div class="flex flex-wrap gap-2">
                <select
                    v-model="filterPriority"
                    :class="selectClass"
                    aria-label="Nach Priorität filtern"
                >
                    <option value="">Alle Prioritäten</option>
                    <option v-for="p in PRIORITIES" :key="p" :value="p">
                        {{ p }}
                    </option>
                    <option value="ohne">Ohne Priorität</option>
                </select>
                <select
                    v-model="filterDue"
                    :class="selectClass"
                    aria-label="Nach Fälligkeit filtern"
                >
                    <option value="">Jede Fälligkeit</option>
                    <option value="ueberfaellig">Überfällig</option>
                    <option value="mit">Mit Datum</option>
                    <option value="ohne">Ohne Datum</option>
                </select>
                <select
                    v-model="filterMilestone"
                    :class="selectClass"
                    aria-label="Nach Meilenstein filtern"
                >
                    <option value="">Alle Meilensteine</option>
                    <option
                        v-for="m in milestones"
                        :key="m.id"
                        :value="String(m.id)"
                    >
                        {{ m.title }}
                    </option>
                    <option value="ohne">Ohne Meilenstein</option>
                </select>
                <form
                    v-if="unassigned.length"
                    class="flex gap-2"
                    @submit.prevent="assign"
                >
                    <select
                        v-model="assignId"
                        :class="selectClass"
                        aria-label="Vorhandene Aufgabe zuordnen"
                    >
                        <option value="">Vorhandene Aufgabe zuordnen …</option>
                        <option
                            v-for="t in unassigned"
                            :key="t.id"
                            :value="String(t.id)"
                        >
                            {{ t.title || 'Ohne Titel' }}
                        </option>
                    </select>
                    <Button
                        type="submit"
                        variant="outline"
                        class="min-h-11"
                        :disabled="assignId === ''"
                        >Zuordnen</Button
                    >
                </form>
            </div>

            <div class="flex gap-3 overflow-x-auto pb-2" data-no-swipe>
                <div
                    v-for="(label, key) in columns"
                    :key="key"
                    class="grid w-72 shrink-0 content-start gap-2 rounded-lg bg-muted/50 p-2"
                    :class="dropColumn === key ? 'ring-2 ring-amber-500' : ''"
                    @dragover.prevent="dropColumn = key"
                    @dragleave="dropColumn = null"
                    @drop.prevent="drop(key)"
                >
                    <h2
                        class="flex items-center justify-between px-1 text-sm font-medium"
                    >
                        {{ label }}
                        <span class="text-xs text-muted-foreground">{{
                            inColumn(key).length
                        }}</span>
                    </h2>
                    <article
                        v-for="task in inColumn(key)"
                        :key="task.id"
                        draggable="true"
                        class="grid cursor-grab gap-2 rounded-md border bg-background p-2 shadow-xs"
                        :class="dragged?.id === task.id ? 'opacity-50' : ''"
                        @dragstart="dragged = task"
                        @dragend="dragged = null"
                        @drop.prevent.stop="drop(key, task)"
                    >
                        <div class="flex items-start gap-1">
                            <Link
                                :href="`/notes/${task.id}`"
                                class="min-h-11 flex-1 py-1 text-sm font-medium hover:underline"
                                :class="
                                    task.done
                                        ? 'text-muted-foreground opacity-50'
                                        : ''
                                "
                            >
                                {{ task.title || 'Ohne Titel' }}
                            </Link>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-11 shrink-0"
                                :aria-label="`Details zu ${task.title}`"
                                @click="openTaskId = task.id"
                            >
                                <MoreHorizontal />
                            </Button>
                        </div>
                        <div class="flex flex-wrap items-center gap-1 text-xs">
                            <Badge
                                v-if="task.priority"
                                :tone="priorityClass(task.priority)"
                                >{{ task.priority }}</Badge
                            >
                            <span
                                v-if="task.due"
                                class="inline-flex items-center gap-1"
                                :class="
                                    task.overdue
                                        ? 'font-medium text-red-600 dark:text-red-400'
                                        : 'text-muted-foreground'
                                "
                            >
                                <CalendarDays class="size-3" />{{
                                    formatDate(task.due)
                                }}
                            </span>
                            <Badge
                                v-if="task.blocked"
                                tone="bg-red-500/15 text-red-700 dark:text-red-400"
                                ><Lock class="mr-1 size-3" />Blockiert</Badge
                            >
                            <span
                                v-if="task.milestone_title"
                                class="text-muted-foreground"
                                >◆ {{ task.milestone_title }}</span
                            >
                        </div>
                        <!-- Ohne Maus (Handy, Tastatur): Spalte wählen statt ziehen. -->
                        <select
                            :value="task.column"
                            :class="selectClass"
                            class="w-full"
                            :aria-label="`Spalte für ${task.title}`"
                            @change="
                                move(
                                    task,
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option
                                v-for="(l, k) in columns"
                                :key="k"
                                :value="k"
                            >
                                {{ l }}
                            </option>
                        </select>
                    </article>
                    <form class="flex gap-1" @submit.prevent="addTask(key)">
                        <Input
                            v-model="newTitle[key]"
                            placeholder="Aufgabe hinzufügen"
                            :aria-label="`Aufgabe in ${label} hinzufügen`"
                            class="h-11 text-base"
                        />
                        <Button
                            type="submit"
                            variant="ghost"
                            size="icon"
                            class="size-11 shrink-0"
                            aria-label="Hinzufügen"
                            ><Plus
                        /></Button>
                    </form>
                </div>
            </div>
        </section>

        <!-- Meilensteine -->
        <section v-if="tab === 'meilensteine'" class="grid max-w-3xl gap-4">
            <Form
                :action="`/projektmanagement/projekte/${project.id}/meilensteine`"
                method="post"
                reset-on-success
                :options="{ preserveScroll: true }"
                class="flex flex-wrap gap-2"
                v-slot="{ errors, processing }"
            >
                <div class="grid min-w-52 flex-1 gap-1">
                    <Input
                        name="title"
                        placeholder="Neuer Meilenstein"
                        aria-label="Titel des Meilensteins"
                        required
                        class="h-11 text-base"
                    />
                    <InputError :message="errors.title" />
                </div>
                <div class="grid gap-1">
                    <Input
                        name="due"
                        type="date"
                        aria-label="Zieldatum"
                        class="h-11 text-base"
                    />
                    <InputError :message="errors.due" />
                </div>
                <Button type="submit" class="min-h-11" :disabled="processing"
                    >Anlegen</Button
                >
            </Form>
            <p
                v-if="milestones.length === 0"
                class="text-sm text-muted-foreground"
            >
                Noch keine Meilensteine.
            </p>
            <article
                v-for="m in milestones"
                :key="m.id"
                class="grid gap-2 rounded-lg border p-3"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ m.title }}</span>
                    <Badge
                        v-if="m.overdue"
                        tone="bg-red-500/15 text-red-700 dark:text-red-400"
                        >Überfällig</Badge
                    >
                    <span class="text-sm text-muted-foreground">{{
                        formatDate(m.due)
                    }}</span>
                    <div class="ml-auto flex gap-1">
                        <select
                            :value="m.status"
                            :class="selectClass"
                            :aria-label="`Status von ${m.title}`"
                            @change="
                                setMilestoneStatus(
                                    m,
                                    ($event.target as HTMLSelectElement).value,
                                )
                            "
                        >
                            <option
                                v-for="s in MILESTONE_STATUSES"
                                :key="s"
                                :value="s"
                            >
                                {{ s }}
                            </option>
                        </select>
                        <Button
                            variant="ghost"
                            class="min-h-11"
                            @click="editing = m"
                            >Bearbeiten</Button
                        >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-11"
                            :aria-label="`${m.title} löschen`"
                            @click="removeMilestone(m)"
                            ><Trash2
                        /></Button>
                    </div>
                </div>
                <p
                    v-if="m.description"
                    class="text-sm whitespace-pre-line text-muted-foreground"
                >
                    {{ m.description }}
                </p>
                <ProgressBar
                    :value="m.progress"
                    :label="`${m.done}/${m.total} zugeordnete Aufgaben erledigt`"
                />
            </article>
        </section>

        <!-- Statistiken -->
        <section v-if="tab === 'statistik'" class="grid gap-6">
            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    v-for="[label, value] in [
                        ['Aufgaben gesamt', stats.total],
                        ['Erledigt', stats.done],
                        ['Offen', stats.open],
                        ['Überfällig', stats.overdue],
                        ['Blockiert', stats.blocked],
                        [
                            'Fortschritt',
                            stats.progress === null
                                ? '–'
                                : `${stats.progress} %`,
                        ],
                        [
                            'Meilensteine erreicht',
                            `${stats.milestones_reached}/${stats.milestones_total}`,
                        ],
                    ]"
                    :key="label"
                    class="rounded-lg border p-3"
                >
                    <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                    <dd class="text-xl font-semibold">{{ value }}</dd>
                </div>
            </dl>
            <div class="grid gap-6 md:grid-cols-2">
                <figure
                    v-for="[title, rows] in [
                        ['Statusverteilung', stats.by_column],
                        ['Prioritäten', stats.by_priority],
                    ] as const"
                    :key="title"
                    class="grid gap-2"
                >
                    <figcaption class="text-base font-medium">
                        {{ title }}
                    </figcaption>
                    <div
                        v-for="row in rows"
                        :key="row.label"
                        class="flex items-center gap-2 text-sm"
                    >
                        <span class="w-24 shrink-0">{{ row.label }}</span>
                        <div class="h-3 flex-1 rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-amber-500"
                                :style="{
                                    width: `${(row.count / maxBar(rows)) * 100}%`,
                                }"
                            />
                        </div>
                        <span class="w-8 shrink-0 tabular-nums">{{
                            row.count
                        }}</span>
                    </div>
                </figure>
            </div>
        </section>

        <!-- Aktivität -->
        <section v-if="tab === 'aktivitaet'" class="max-w-3xl">
            <ActivityList :entries="activity" />
        </section>

        <!-- Notizen -->
        <section v-if="tab === 'notizen'" class="grid max-w-3xl gap-3">
            <div class="relative">
                <Input
                    v-model="query"
                    type="search"
                    placeholder="Notiz suchen und verknüpfen"
                    aria-label="Notiz suchen"
                    class="h-11 text-base"
                    @input="searchNotes"
                />
                <ul
                    v-if="query && results.length"
                    class="absolute z-10 mt-1 w-full divide-y rounded-md border bg-background shadow-md"
                >
                    <li
                        v-for="r in results.filter((r) => r.id !== project.id)"
                        :key="r.id"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center px-3 text-left text-sm hover:bg-muted"
                            @click="link(r.id)"
                        >
                            {{ r.title || 'Ohne Titel' }}
                        </button>
                    </li>
                </ul>
            </div>
            <p v-if="links.length === 0" class="text-sm text-muted-foreground">
                Noch keine verknüpften Notizen – z. B. Dokumentation oder
                Protokolle.
            </p>
            <ul v-else class="divide-y rounded-md border">
                <li
                    v-for="l in links"
                    :key="l.id"
                    class="flex items-center gap-2 p-1"
                >
                    <Link
                        :href="`/notes/${l.note_id}`"
                        class="flex min-h-11 flex-1 items-center rounded-md px-2 text-sm hover:bg-muted"
                        >{{ l.title || 'Ohne Titel' }}</Link
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :aria-label="`Verknüpfung zu ${l.title} entfernen`"
                        @click="unlink(l.id)"
                        ><X
                    /></Button>
                </li>
            </ul>
        </section>

        <!-- Aufgaben-Details -->
        <Dialog
            :open="openTask !== null"
            @update:open="(v: boolean) => !v && (openTaskId = null)"
        >
            <DialogContent v-if="openTask">
                <DialogHeader
                    ><DialogTitle>{{
                        openTask.title || 'Ohne Titel'
                    }}</DialogTitle></DialogHeader
                >
                <div class="grid gap-3 text-sm">
                    <label class="grid gap-1">
                        Priorität
                        <select
                            :value="openTask.priority ?? ''"
                            :class="selectClass"
                            @change="
                                updateTask(openTask, {
                                    priority:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                })
                            "
                        >
                            <option value="">Ohne</option>
                            <option v-for="p in PRIORITIES" :key="p" :value="p">
                                {{ p }}
                            </option>
                        </select>
                    </label>
                    <label class="grid gap-1">
                        Fällig
                        <Input
                            type="date"
                            :model-value="openTask.due ?? ''"
                            class="h-11 text-base"
                            @change="
                                updateTask(openTask, {
                                    due:
                                        ($event.target as HTMLInputElement)
                                            .value || null,
                                })
                            "
                        />
                    </label>
                    <label class="grid gap-1">
                        Meilenstein
                        <select
                            :value="openTask.milestone_id ?? ''"
                            :class="selectClass"
                            @change="
                                updateTask(openTask, {
                                    milestone_id:
                                        Number(
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        ) || null,
                                })
                            "
                        >
                            <option value="">Keiner</option>
                            <option
                                v-for="m in milestones"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{ m.title }}
                            </option>
                        </select>
                    </label>
                    <div class="grid gap-1">
                        <span>Wird blockiert durch</span>
                        <p
                            v-if="openTask.blockers.length === 0"
                            class="text-muted-foreground"
                        >
                            Keine Abhängigkeiten.
                        </p>
                        <ul v-else class="divide-y rounded-md border">
                            <li
                                v-for="b in openTask.blockers"
                                :key="b.id"
                                class="flex items-center gap-2 pl-2"
                            >
                                <span
                                    class="flex-1"
                                    :class="
                                        b.done
                                            ? 'text-muted-foreground opacity-50'
                                            : ''
                                    "
                                    >{{ b.title || 'Ohne Titel' }}</span
                                >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-11"
                                    :aria-label="`Abhängigkeit von ${b.title} entfernen`"
                                    @click="removeBlocker(b.dependency_id)"
                                    ><X
                                /></Button>
                            </li>
                        </ul>
                        <form
                            class="flex gap-2"
                            @submit.prevent="addBlocker(openTask)"
                        >
                            <select
                                v-model="blockerId"
                                :class="selectClass"
                                class="min-w-0 flex-1"
                                aria-label="Blockierende Aufgabe wählen"
                            >
                                <option value="">Aufgabe wählen …</option>
                                <option
                                    v-for="t in tasks.filter(
                                        (t) =>
                                            t.id !== openTask!.id &&
                                            !openTask!.blockers.some(
                                                (b) => b.id === t.id,
                                            ),
                                    )"
                                    :key="t.id"
                                    :value="String(t.id)"
                                >
                                    {{ t.title || 'Ohne Titel' }}
                                </option>
                            </select>
                            <Button
                                type="submit"
                                variant="outline"
                                class="min-h-11"
                                >Hinzufügen</Button
                            >
                        </form>
                        <InputError :message="blockerError" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Link
                            :href="`/notes/${openTask.id}`"
                            class="inline-flex min-h-11 items-center gap-1 rounded-md px-3 text-amber-700 hover:bg-muted dark:text-amber-400"
                            ><ExternalLink class="size-4" /> In Notes
                            öffnen</Link
                        >
                        <Button
                            variant="ghost"
                            class="min-h-11"
                            @click="detach(openTask)"
                            >Aus dem Projekt entfernen</Button
                        >
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Meilenstein bearbeiten -->
        <Dialog
            :open="editing !== null"
            @update:open="(v: boolean) => !v && (editing = null)"
        >
            <DialogContent v-if="editing">
                <DialogHeader
                    ><DialogTitle
                        >Meilenstein bearbeiten</DialogTitle
                    ></DialogHeader
                >
                <Form
                    :action="`/projektmanagement/meilensteine/${editing.id}`"
                    method="patch"
                    :options="{ preserveScroll: true }"
                    class="grid gap-3"
                    @success="editing = null"
                    v-slot="{ errors, processing }"
                >
                    <label class="grid gap-1 text-sm"
                        >Titel
                        <Input
                            name="title"
                            :default-value="editing.title"
                            required
                            class="h-11 text-base"
                        />
                        <InputError :message="errors.title" />
                    </label>
                    <label class="grid gap-1 text-sm"
                        >Zieldatum
                        <Input
                            name="due"
                            type="date"
                            :default-value="editing.due ?? ''"
                            class="h-11 text-base"
                        />
                        <InputError :message="errors.due" />
                    </label>
                    <label class="grid gap-1 text-sm"
                        >Beschreibung
                        <textarea
                            name="description"
                            rows="3"
                            class="rounded-md border border-input bg-background p-2 text-base"
                            >{{ editing.description ?? '' }}</textarea>
                        <InputError :message="errors.description" />
                    </label>
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="processing"
                        >Speichern</Button
                    >
                </Form>
            </DialogContent>
        </Dialog>

        <!-- Als Vorlage speichern -->
        <Dialog v-model:open="savingTemplate">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle
                        >Als Vorlage speichern</DialogTitle
                    ></DialogHeader
                >
                <Form
                    action="/projektmanagement/vorlagen"
                    method="post"
                    class="grid gap-3"
                    @success="savingTemplate = false"
                    v-slot="{ errors, processing }"
                >
                    <input
                        type="hidden"
                        name="project_id"
                        :value="project.id"
                    />
                    <label class="grid gap-1 text-sm"
                        >Name der Vorlage
                        <Input
                            name="name"
                            :default-value="project.title"
                            required
                            class="h-11 text-base"
                        />
                        <InputError :message="errors.name" />
                    </label>
                    <p class="text-sm text-muted-foreground">
                        Gespeichert werden Aufgabentitel, Prioritäten,
                        Meilensteine, Abhängigkeiten und Fälligkeiten relativ
                        zum Projektbeginn – keine Notiztexte.
                    </p>
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="processing"
                        >Speichern</Button
                    >
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
