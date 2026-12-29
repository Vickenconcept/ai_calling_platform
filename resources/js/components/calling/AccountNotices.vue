<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Info, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineProps<{ onSharedLine: boolean }>();
const page = usePage();
const { teamUrl } = useTeamUrl();

// Read once, then out of the way: remembered in this browser only.
const KEY = 'shared-number-notice-read';
const read = ref(true);
onMounted(() => (read.value = localStorage.getItem(KEY) === '1'));
const dismiss = () => {
    localStorage.setItem(KEY, '1');
    read.value = true;
};
</script>

<template>
    <div v-if="onSharedLine && !read" class="grid gap-3">
        <div
            class="relative flex animate-rise items-start gap-3 surface p-4 pr-10"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-300"
                ><Info class="size-5"
            /></span>
            <div class="min-w-0">
                <p class="font-semibold">You call from a shared line</p>
                <p class="text-sm text-muted-foreground">
                    There is nothing to set up. Other accounts use these lines
                    too, so they can be busy at times.
                    <Link
                        v-if="!page.props.auth.ownNumbers"
                        :href="teamUrl('/calling/numbers')"
                        class="font-medium text-primary underline underline-offset-4"
                        >Request your own number</Link
                    >
                </p>
            </div>
            <button
                type="button"
                class="absolute top-3 right-3 text-muted-foreground hover:text-foreground"
                aria-label="Dismiss"
                @click="dismiss"
            >
                <X class="size-4" />
            </button>
        </div>
    </div>
</template>
