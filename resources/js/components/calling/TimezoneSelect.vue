<script setup lang="ts">
import { computed } from 'vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';

const model = defineModel<string>({ required: true });

const zones = computed(() => {
    const all =
        (
            Intl as unknown as { supportedValuesOf?: (k: string) => string[] }
        ).supportedValuesOf?.('timeZone') ?? [];

    return all.includes(model.value) ? all : [model.value, ...all];
});
const groups = computed(() => [
    {
        options: zones.value.map((z) => ({
            value: z,
            label: z.replace(/_/g, ' ').replace('/', ' · '),
            keywords: z,
        })),
    },
]);
</script>

<template>
    <SearchSelect
        v-model="model"
        :groups="groups"
        placeholder="Choose a time zone"
        search-placeholder="Search, like Lagos"
    />
</template>
