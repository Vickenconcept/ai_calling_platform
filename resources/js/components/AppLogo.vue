<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { PhoneCall } from '@lucide/vue';

const page = usePage();
</script>

<template>
    <div
        class="flex aspect-square size-9 items-center justify-center rounded-xl bg-gradient-to-br from-sky-400 to-indigo-600 text-white shadow-lg shadow-indigo-500/30"
    >
        <PhoneCall class="size-5" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-semibold">{{ page.props.name }}</span>
        <span class="truncate text-xs text-muted-foreground">{{
            page.props.currentTeam?.name
        }}</span>
    </div>
</template>
