<script setup lang="ts">
import { Link, router, useHttp, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTeamUrl } from '@/composables/useTeamUrl';
import { edit as settings } from '@/routes/notifications';

type Alert = {
    id: number;
    type: 'attention' | 'missed' | 'campaign' | 'credit' | 'weekly';
    title: string;
    body: string;
    call_id: number | null;
    campaign_id: number | null;
    read_at: string | null;
    created_at: string;
};

const page = usePage();
const unread = computed(() => page.props.alerts);
const { teamUrl } = useTeamUrl();
const http = useHttp();
const alerts = ref<Alert[]>([]);
const state = ref<'loading' | 'ready' | 'failed'>('loading');

const load = async (open: boolean) => {
    if (!open) {
        return;
    }

    state.value = 'loading';

    try {
        alerts.value = (
            (await http.get(teamUrl('/calling/alerts'))) as { data: Alert[] }
        ).data;
        state.value = 'ready';
    } catch {
        state.value = 'failed';
    }
};
const target = (a: Alert) =>
    teamUrl(
        a.call_id
            ? `/calling/calls/${a.call_id}`
            : a.campaign_id
              ? `/calling/campaigns/${a.campaign_id}`
              : a.type === 'credit'
                ? '/calling/billing'
                : '/calling/insights',
    );
const markRead = (id?: number, then?: () => void) =>
    router.put(teamUrl('/calling/alerts/read'), id ? { id } : {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: then,
    });
const visit = (a: Alert) => {
    const go = () => router.visit(target(a));

    if (a.read_at) {
        go();
    } else {
        markRead(a.id, go);
    }
};
const readAll = () =>
    markRead(undefined, () => {
        const now = new Date().toISOString();
        alerts.value = alerts.value.map((a) => ({
            ...a,
            read_at: a.read_at ?? now,
        }));
    });
const when = (iso: string) =>
    new Date(iso).toLocaleString('en', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
</script>

<template>
    <DropdownMenu @update:open="load">
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="
                    unread ? `Notifications, ${unread} new` : 'Notifications'
                "
            >
                <Bell class="size-4" />
                <span
                    v-if="unread"
                    class="absolute top-0.5 right-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[10px] leading-none font-semibold text-white"
                    >{{ unread > 9 ? '9+' : unread }}</span
                >
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="end"
            class="w-[min(24rem,calc(100vw-2rem))] p-0"
        >
            <div
                class="flex items-center justify-between gap-3 border-b px-4 py-3"
            >
                <p class="font-semibold">Notifications</p>
                <button
                    v-if="unread"
                    type="button"
                    class="text-sm text-primary hover:underline"
                    @click="readAll"
                >
                    Mark all read
                </button>
            </div>
            <div class="max-h-96 [scrollbar-width:thin] overflow-y-auto p-1">
                <div
                    v-if="state === 'loading'"
                    class="space-y-3 p-3"
                    aria-label="Loading"
                >
                    <div
                        v-for="n in 3"
                        :key="n"
                        class="h-10 animate-pulse rounded-lg bg-muted"
                    />
                </div>
                <p
                    v-else-if="state === 'failed' || !alerts.length"
                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        state === 'failed'
                            ? 'Could not load these. Close and try again.'
                            : 'Nothing yet. Missed calls, callers who need a person and finished campaigns show here.'
                    }}
                </p>
                <template v-else>
                    <DropdownMenuItem
                        v-for="a in alerts"
                        :key="a.id"
                        class="cursor-pointer items-start gap-3 rounded-lg px-3 py-2.5"
                        @select="visit(a)"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="a.read_at ? 'bg-transparent' : 'bg-primary'"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block"
                                :class="!a.read_at && 'font-semibold'"
                                >{{ a.title }}</span
                            >
                            <span
                                class="line-clamp-2 text-sm text-muted-foreground"
                                >{{ a.body }}</span
                            >
                            <span
                                class="mt-0.5 block text-xs text-muted-foreground"
                                >{{ when(a.created_at) }}</span
                            >
                        </span>
                    </DropdownMenuItem>
                </template>
            </div>
            <Link
                :href="settings()"
                class="block border-t px-4 py-2.5 text-center text-sm text-muted-foreground hover:text-foreground"
                >Choose what you hear about</Link
            >
        </DropdownMenuContent>
    </DropdownMenu>
</template>
