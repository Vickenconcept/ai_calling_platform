<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{ status: string | null }>();

const variant = computed(() => {
    if (
        [
            'published',
            'active',
            'running',
            'completed',
            'interested',
            'appointment_booked',
            'granted',
        ].includes(props.status ?? '')
    ) {
        return 'default';
    }

    if (
        [
            'failed',
            'opted_out',
            'wrong_number',
            'revoked',
            'cancelled',
        ].includes(props.status ?? '')
    ) {
        return 'destructive';
    }

    return 'secondary';
});
</script>

<template>
    <Badge :variant="variant">{{ (status ?? '—').replaceAll('_', ' ') }}</Badge>
</template>
