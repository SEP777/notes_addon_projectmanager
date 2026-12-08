<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, CalendarDays, Plus, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import Badge from '../components/Badge.vue';
import PmNav from '../components/PmNav.vue';
import ProgressBar from '../components/ProgressBar.vue';
import { formatDate, selectClass, statusClass } from '../components/types';
import type { Milestone, Project, Task } from '../components/types';

const props = defineProps<{
    projects: Project[];
    kpis: { active: number; open: number; overdue: number; done: number };
    nextMilestones: Milestone[];
    attention: Task[];
    templates: { id: string; name: string }[];
    folders: { id: number; name: string }[];
}>();

const creating = ref(false);
const search = ref('');
const status = ref('');
const statuses = ['Geplant', 'Aktiv', 'Pausiert', 'Abgeschlossen'];
const today = new Date().toISOString().slice(0, 10);

const filtered = computed(() =>
    props.projects.filter(
        (p) =>
            (status.value === '' || p.status === status.value) &&
            p.title.toLowerCase().includes(search.value.trim().toLowerCase()),
    ),
);

const tiles = computed(() => [
    {
        label: 'Aktive Projekte',
        value: props.kpis.active,
        href: '/projektmanagement',
    },
    {
        label: 'Offene Aufgaben',
        value: props.kpis.open,
        href: '/projektmanagement/aufgaben?ansicht=offen',
    },
    {
        label: 'Überfällig',
        value: props.kpis.overdue,
        href: '/projektmanagement/aufgaben?ansicht=ueberfaellig',
        warn: props.kpis.overdue > 0,
    },
    {
        label: 'Erledigt',
        value: props.kpis.done,
        href: '/projektmanagement/aufgaben?ansicht=erledigt',
    },
]);
</script>

<template>
    <Head title="Projekte" />

    <div class="mx-auto grid w-full max-w-6xl grid-cols-1 gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                title="Projekte"
                description="Projekte planen, Aufgaben organisieren, Ziele erreichen."
                help="projektmanagement"
            />
            <Button class="min-h-11" @click="creating = true">
                <Plus /> Neues Projekt
            </Button>
        </div>
        <PmNav />

        <section
            aria-label="Kennzahlen"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <Link
                v-for="tile in tiles"
                :key="tile.label"
                :href="tile.href"
                class="grid min-h-11 gap-1 rounded-lg border p-3 hover:bg-muted"
            >
                <span class="text-xs text-muted-foreground">{{
                    tile.label
                }}</span>
                <span
                    class="text-2xl font-semibold"
                    :class="tile.warn ? 'text-red-600 dark:text-red-400' : ''"
                    >{{ tile.value }}</span
                >
            </Link>
        </section>

        <div class="grid gap-6 md:grid-cols-2">
            <section
                aria-labelledby="pm-projects"
                class="grid content-start gap-3"
            >
                <h2 id="pm-projects" class="text-base font-medium">
                    Meine Projekte
                </h2>
                <div class="flex flex-wrap gap-2">
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Projekte suchen"
                        aria-label="Projekte suchen"
                        class="h-11 flex-1 text-base"
                    />
                    <select
                        v-model="status"
                        :class="selectClass"
                        aria-label="Status"
                    >
                        <option value="">Alle Status</option>
                        <option v-for="s in statuses" :key="s" :value="s">
                            {{ s }}
                        </option>
                    </select>
                </div>
                <p
                    v-if="filtered.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        projects.length === 0
                            ? 'Noch keine Projekte. Lege dein erstes an.'
                            : 'Kein Projekt passt.'
                    }}
                </p>
                <Link
                    v-for="project in filtered"
                    :key="project.id"
                    :href="`/projektmanagement/projekte/${project.id}`"
                    class="grid gap-2 rounded-lg border p-3 hover:bg-muted"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <Star
                            v-if="project.pinned"
                            class="size-4 text-amber-500"
                            aria-label="Favorit"
                        />
                        <span class="font-medium">{{
                            project.title || 'Ohne Titel'
                        }}</span>
                        <Badge
                            v-if="project.status"
                            :tone="statusClass(project.status)"
                            >{{ project.status }}</Badge
                        >
                    </div>
                    <ProgressBar :value="project.progress" />
                    <div
                        class="flex flex-wrap gap-2 text-xs text-muted-foreground"
                    >
                        <span
                            >{{ project.done }}/{{
                                project.total
                            }}
                            Aufgaben</span
                        >
                        <span
                            v-if="project.due"
                            class="inline-flex items-center gap-1"
                            ><CalendarDays class="size-3" /> Ziel
                            {{ formatDate(project.due) }}</span
                        >
                        <span v-if="project.next_milestone"
                            >Nächste Etappe: {{ project.next_milestone.title }}
                            <template v-if="project.next_milestone.due"
                                >({{
                                    formatDate(project.next_milestone.due)
                                }})</template
                            ></span
                        >
                        <span
                            v-if="project.overdue"
                            class="text-red-600 dark:text-red-400"
                            >{{ project.overdue }} überfällig</span
                        >
                    </div>
                </Link>
            </section>

            <aside class="grid content-start gap-6">
                <section aria-labelledby="pm-attention" class="grid gap-2">
                    <h2 id="pm-attention" class="text-base font-medium">
                        Handlungsbedarf
                    </h2>
                    <p
                        v-if="attention.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Nichts überfällig oder blockiert.
                    </p>
                    <ul v-else class="divide-y rounded-md border">
                        <li v-for="task in attention" :key="task.id">
                            <Link
                                :href="`/notes/${task.id}`"
                                class="flex min-h-11 items-center gap-2 px-3 py-2 text-sm hover:bg-muted"
                            >
                                <AlertTriangle
                                    class="size-4 shrink-0 text-red-600 dark:text-red-400"
                                />
                                <span class="min-w-0 flex-1 truncate">{{
                                    task.title || 'Ohne Titel'
                                }}</span>
                                <span class="text-xs text-muted-foreground">{{
                                    task.overdue ? 'überfällig' : 'blockiert'
                                }}</span>
                            </Link>
                        </li>
                    </ul>
                </section>
                <section aria-labelledby="pm-next" class="grid gap-2">
                    <h2 id="pm-next" class="text-base font-medium">
                        Nächste Meilensteine
                    </h2>
                    <p
                        v-if="nextMilestones.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Keine offenen Meilensteine.
                    </p>
                    <ul v-else class="divide-y rounded-md border">
                        <li v-for="m in nextMilestones" :key="m.id">
                            <Link
                                :href="`/projektmanagement/projekte/${m.project_id}?tab=meilensteine`"
                                class="grid min-h-11 gap-0.5 px-3 py-2 text-sm hover:bg-muted"
                            >
                                <span class="font-medium">{{ m.title }}</span>
                                <span class="text-xs text-muted-foreground"
                                    >{{ m.project_title
                                    }}<template v-if="m.due">
                                        · {{ formatDate(m.due) }}</template
                                    ><span
                                        v-if="m.overdue"
                                        class="text-red-600 dark:text-red-400"
                                    >
                                        · überfällig</span
                                    ></span
                                >
                            </Link>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>

        <Dialog v-model:open="creating">
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>Neues Projekt</DialogTitle></DialogHeader
                >
                <Form
                    action="/projektmanagement/projekte"
                    method="post"
                    class="grid gap-3"
                    v-slot="{ errors, processing }"
                >
                    <label class="grid gap-1 text-sm">
                        Titel
                        <Input name="title" required class="h-11 text-base" />
                        <InputError :message="errors.title" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Beginn
                        <Input
                            name="start"
                            type="date"
                            :default-value="today"
                            class="h-11 text-base"
                        />
                        <InputError :message="errors.start" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Vorlage
                        <select name="template" :class="selectClass">
                            <option
                                v-for="t in templates"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.name }}
                            </option>
                        </select>
                        <InputError :message="errors.template" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Ordner (Projekt und Aufgaben landen dort)
                        <select name="folder_id" :class="selectClass">
                            <option value="">Oberste Ebene</option>
                            <option
                                v-for="f in folders"
                                :key="f.id"
                                :value="f.id"
                            >
                                {{ f.name }}
                            </option>
                        </select>
                        <InputError :message="errors.folder_id" />
                    </label>
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="processing"
                        >Anlegen</Button
                    >
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
