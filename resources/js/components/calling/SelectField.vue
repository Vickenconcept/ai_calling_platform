<script setup lang="ts">
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

defineProps<{
    modelValue: string;
    options: { value: string; label: string }[];
    placeholder?: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <Select
        :model-value="modelValue"
        @update:model-value="(v) => emit('update:modelValue', String(v))"
    >
        <SelectTrigger class="w-full">
            <SelectValue :placeholder="placeholder ?? 'Choose'" />
        </SelectTrigger>
        <SelectContent>
            <SelectItem v-for="o in options" :key="o.value" :value="o.value">
                {{ o.label }}
            </SelectItem>
        </SelectContent>
    </Select>
</template>
