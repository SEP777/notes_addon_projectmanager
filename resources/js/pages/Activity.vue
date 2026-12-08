<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ActivityList from '../components/ActivityList.vue';
import PmNav from '../components/PmNav.vue';
import type { ActivityEntry } from '../components/types';

defineProps<{ activity: ActivityEntry[] }>();
</script>

<template>
    <Head title="Aktivitäten" />

    <div class="mx-auto grid w-full max-w-3xl grid-cols-1 gap-4 p-4">
        <Heading
            title="Aktivitäten"
            description="Was sich in deinen Projekten zuletzt getan hat."
            help="projektmanagement"
        />
        <PmNav />
        <ActivityList :entries="activity" show-project />
    </div>
</template>
