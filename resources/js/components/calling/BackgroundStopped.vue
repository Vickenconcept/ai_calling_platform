<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';

/** Says that calls are waiting on the server. `stopped` names the part, and is only sent to the platform's admin. */
defineProps<{ stopped: string | null; command: string | null }>();
</script>

<template>
    <div
        role="alert"
        class="flex gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm"
    >
        <TriangleAlert
            class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-300"
        />
        <div class="min-w-0 space-y-1">
            <template v-if="stopped === 'scheduler'">
                <p class="font-semibold">
                    No campaign is calling: the scheduler is not running on the
                    server
                </p>
                <p class="text-muted-foreground">
                    In Laravel Forge, open this site and switch on the
                    scheduler, or add a scheduled job that runs every minute:
                </p>
                <code
                    class="block overflow-x-auto rounded-lg bg-background px-3 py-2 text-xs"
                    >{{ command }}</code
                >
                <p class="text-muted-foreground">
                    Waiting calls go out by themselves within a minute or two,
                    inside calling hours.
                </p>
            </template>
            <template v-else-if="stopped === 'worker'">
                <p class="font-semibold">
                    No campaign is calling: the queue worker is not running on
                    the server
                </p>
                <p class="text-muted-foreground">
                    The scheduler works, but nothing does the jobs it hands out.
                    In Laravel Forge, switch on Horizon for this site and check
                    that QUEUE_CONNECTION is redis.
                </p>
            </template>
            <template v-else>
                <p class="font-semibold">Campaign calls are held up</p>
                <p class="text-muted-foreground">
                    This is on our side, not something you did. They go out by
                    themselves as soon as it is fixed.
                </p>
            </template>
        </div>
    </div>
</template>
