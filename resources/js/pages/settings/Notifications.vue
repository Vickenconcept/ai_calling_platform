<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Toggle from '@/components/calling/Toggle.vue';
import Heading from '@/components/Heading.vue';
import { edit, update } from '@/routes/notifications';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notification settings', href: edit() }],
    },
});

type Key = 'attention' | 'calls' | 'campaigns' | 'credit' | 'weekly';
const props = defineProps<{ switches: Record<Key, boolean> }>();
const on = ref({ ...props.switches });

const rows: { key: Key; title: string; text: string }[] = [
    {
        key: 'attention',
        title: 'Someone needs a person',
        text: 'A caller asked to be called back, or it is urgent.',
    },
    {
        key: 'calls',
        title: 'Missed calls',
        text: 'Someone called and nobody answered.',
    },
    {
        key: 'campaigns',
        title: 'Finished campaigns',
        text: 'Everyone on the list has been called.',
    },
    {
        key: 'credit',
        title: 'Low call credit',
        text: 'Before calls have to stop.',
    },
    {
        key: 'weekly',
        title: 'Weekly summary',
        text: 'Your week in calls is ready.',
    },
];
const save = (key: Key, value: boolean) => {
    const before = on.value[key];
    const undo = () => (on.value[key] = before);
    on.value[key] = value;
    router.put(
        update(),
        { [key]: value },
        {
            preserveScroll: true,
            onError: undo,
            onHttpException: undo,
            onNetworkError: undo,
        },
    );
};
</script>

<template>
    <Head title="Notification settings" />

    <h1 class="sr-only">Notification settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Notifications"
            description="What you hear about, on the bell here and on your phone. Only you are affected."
        />
        <ul class="divide-y rounded-2xl border">
            <li
                v-for="r in rows"
                :key="r.key"
                class="flex items-center justify-between gap-4 px-4 py-3.5"
            >
                <span>
                    <span class="block font-medium">{{ r.title }}</span>
                    <span class="block text-sm text-muted-foreground">{{
                        r.text
                    }}</span>
                </span>
                <Toggle
                    :model-value="on[r.key]"
                    :aria-label="r.title"
                    @update:model-value="(v) => save(r.key, v)"
                />
            </li>
        </ul>
    </div>
</template>
