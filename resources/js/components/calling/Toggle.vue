<script setup lang="ts">
const on = defineModel<boolean>({ required: true });
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="on"
        class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full p-0.5 transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
        :class="on ? 'bg-primary' : 'bg-input'"
        @click="on = !on"
    >
        <span
            class="size-5 rounded-full bg-white shadow transition-transform duration-200"
            :class="on ? 'translate-x-5' : ''"
        />
    </button>
</template>
