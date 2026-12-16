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
            class="flex max-h-[90dvh] flex-col gap-0 overflow-hidden rounded-2xl border-primary/10 bg-card p-0 shadow-2xl shadow-primary/20 max-sm:top-auto max-sm:bottom-0 max-sm:max-w-full max-sm:translate-y-0 max-sm:rounded-t-3xl max-sm:rounded-b-none max-sm:pb-[env(safe-area-inset-bottom)]"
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
            <div
                class="min-h-0 [scrollbar-width:thin] overflow-y-auto px-6 py-5"
            >
                <slot />
            </div>
            <div
                v-if="$slots.footer"
                class="flex justify-end gap-2 border-t bg-muted/40 px-6 py-4"
            >
                <slot name="footer" />
            </div>
        </DialogContent>
    </Dialog>
</template>
