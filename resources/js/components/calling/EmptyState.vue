<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div
        class="relative animate-rise overflow-hidden surface border-dashed p-12 text-center"
    >
        <p class="relative text-lg font-medium">{{ title }}</p>
        <p
            v-if="description"
            class="relative mt-1 text-sm text-muted-foreground"
        >
            {{ description }}
        </p>
        <div class="relative mt-5 flex justify-center gap-2"><slot /></div>
    </div>
</template>
