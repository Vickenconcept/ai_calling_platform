<script setup lang="ts">
import { Bot } from '@lucide/vue';
import { useRegion } from '@/composables/useRegion';
import { avatar, persona } from '@/lib/agentPersonas';

// `country` overrides the workspace's own, for a choice not saved yet.
defineProps<{ template?: string | null; country?: string | null }>();
const { country: home } = useRegion();
</script>

<template>
    <span
        v-if="persona(template).blank"
        class="flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-sky-400 to-indigo-600 text-white shadow-md ring-4 ring-card"
        ><Bot class="size-1/2"
    /></span>
    <img
        v-else
        :src="avatar(template, country && country !== 'ALL' ? country : home)"
        alt=""
        class="shrink-0 rounded-full object-cover shadow-md ring-4 ring-card"
    />
</template>
