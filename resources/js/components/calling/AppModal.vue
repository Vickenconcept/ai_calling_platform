<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{ title: string; description?: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[90vh] gap-0 overflow-y-auto rounded-2xl border-primary/10 p-0 shadow-2xl shadow-primary/20"
            :class="wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'"
        >
            <DialogHeader
                class="border-b bg-gradient-to-br from-primary/10 via-transparent to-transparent px-6 py-5"
            >
                <DialogTitle class="text-lg">{{ title }}</DialogTitle>
                <DialogDescription v-if="description">{{
                    description
                }}</DialogDescription>
            </DialogHeader>
            <div class="px-6 py-5"><slot /></div>
            <div
                v-if="$slots.footer"
                class="flex justify-end gap-2 border-t bg-muted/40 px-6 py-4"
            >
                <slot name="footer" />
            </div>
        </DialogContent>
    </Dialog>
</template>
