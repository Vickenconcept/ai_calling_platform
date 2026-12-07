<script setup lang="ts">
import { computed } from 'vue';
import SearchSelect from '@/components/calling/SearchSelect.vue';
import { useRegion } from '@/composables/useRegion';

const props = defineProps<{ modelValue: string; allowAll?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const { countries } = useRegion();

const groups = computed(() => [
    ...(props.allowAll
        ? [{ options: [{ value: 'ALL', label: 'All countries' }] }]
        : []),
    {
        options: countries.value.map((c) => ({
            value: c.code,
            label: c.name,
            hint: `+${c.dial}`,
            keywords: `${c.code} +${c.dial}`,
        })),
    },
]);
</script>

<template>
    <div>
        <SearchSelect
            :model-value="modelValue"
            :groups="groups"
            placeholder="Choose a country"
            search-placeholder="Search countries"
            @update:model-value="(v) => emit('update:modelValue', v)"
        />
    </div>
</template>
