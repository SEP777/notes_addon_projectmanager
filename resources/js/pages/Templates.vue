<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import PmNav from '../components/PmNav.vue';

defineProps<{
    templates: {
        id: number | string;
        name: string;
        builtIn: boolean;
        tasks: number;
        milestones: number;
    }[];
}>();

function remove(template: { id: number | string; name: string }) {
    if (
        confirm(`Vorlage „${template.name}“ löschen? Projekte daraus bleiben.`)
    ) {
        router.delete(`/projektmanagement/vorlagen/${template.id}`, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head title="Vorlagen" />

    <div class="mx-auto grid w-full max-w-3xl grid-cols-1 gap-4 p-4">
        <Heading
            title="Vorlagen"
            description="Wiederverwendbare Projektstrukturen."
            help="projektmanagement"
        />
        <PmNav />
        <p class="text-sm text-muted-foreground">
            Eine Vorlage wählst du beim Anlegen eines Projekts. Eigene Vorlagen
            entstehen im Projekt über „Als Vorlage speichern“.
        </p>
        <ul class="divide-y rounded-md border">
            <li
                v-for="t in templates"
                :key="t.id"
                class="flex items-center gap-2 p-2 pl-3"
            >
                <div class="grid flex-1 gap-0.5">
                    <span class="font-medium">{{ t.name }}</span>
                    <span class="text-xs text-muted-foreground"
                        >{{ t.tasks }} Aufgaben ·
                        {{ t.milestones }} Meilensteine<template
                            v-if="t.builtIn"
                        >
                            · eingebaut</template
                        ></span
                    >
                </div>
                <Button
                    v-if="!t.builtIn"
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :aria-label="`${t.name} löschen`"
                    @click="remove(t)"
                    ><Trash2
                /></Button>
            </li>
        </ul>
    </div>
</template>
