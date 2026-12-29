<script setup lang="ts">
import { Button } from '@/components/ui/button';

defineProps<{ page: number; lastPage: number }>();
defineEmits<{ go: [page: number] }>();
</script>

<template>
    <div
        v-if="lastPage > 1"
        class="flex items-center justify-end gap-2 border-t p-3 text-sm"
    >
        <Button
            size="sm"
            variant="outline"
            :disabled="page <= 1"
            @click="$emit('go', page - 1)"
            >Previous</Button
        >
        <span class="text-muted-foreground">{{ page }} / {{ lastPage }}</span>
        <Button
            size="sm"
            variant="outline"
            :disabled="page >= lastPage"
            @click="$emit('go', page + 1)"
            >Next</Button
        >
    </div>
</template>
