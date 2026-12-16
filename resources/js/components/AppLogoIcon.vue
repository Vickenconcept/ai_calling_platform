<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

defineProps<{ className?: HTMLAttributes['class'] }>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
    >
        <!-- A speech bubble with a voice in it. The bars are cut out of it. -->
        <path
            fill="currentColor"
            fill-rule="evenodd"
            d="M20 4C10.6 4 3 10.7 3 19c0 3.9 1.7 7.5 4.5 10.2L6 37l8.4-3.6c1.8.4 3.6.6 5.6.6 9.4 0 17-6.7 17-15S29.400 4 20 4ZM10.5 16h3v6h-3ZM15.5 12h3v14h-3ZM20.5 9h3v20h-3ZM25.5 13h3v12h-3Z"
        />
    </svg>
</template>
