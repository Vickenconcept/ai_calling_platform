<script setup lang="ts">
import SearchSelect from '@/components/calling/SearchSelect.vue';

defineProps<{ placeholder?: string }>();
const model = defineModel<string>({ required: true });

/** Every half hour, shown the friendly way (9:00 AM) and saved as 24-hour 09:00. */
const label = (h: number, m: number) =>
    `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
const options = Array.from({ length: 48 }, (_, i) => {
    const h = Math.floor(i / 2);
    const m = (i % 2) * 30;

    return {
        value: `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`,
        label: label(h, m),
    };
});
const groups = [{ options }];
</script>

<template>
    <SearchSelect
        v-model="model"
        :groups="groups"
        :placeholder="placeholder ?? 'Choose a time'"
        search-placeholder="Search, like 9:00 AM"
    />
</template>
