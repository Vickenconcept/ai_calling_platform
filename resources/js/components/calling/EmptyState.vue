<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div
        class="relative animate-rise overflow-hidden surface border-dashed p-12 text-center"
    >
        <div
            class="pointer-events-none absolute -top-16 left-1/2 size-48 -translate-x-1/2 animate-orb rounded-full bg-primary/15 blur-3xl"
        />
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
