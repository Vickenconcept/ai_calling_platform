<script setup lang="ts">
import {
    Check,
    ChevronsUpDown,
    LoaderCircle,
    Play,
    Search,
    Square,
} from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxLabel,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { computed, ref } from 'vue';

export type SearchOption = {
    value: string;
    label: string;
    hint?: string;
    keywords?: string;
};
export type SearchGroup = { label?: string; options: SearchOption[] };

const props = defineProps<{
    modelValue: string;
    groups: SearchGroup[];
    placeholder?: string;
    searchPlaceholder?: string;
    /** Shows a play button on every option; the parent plays the sound. */
    previewable?: boolean;
    previewing?: string | null;
    previewLoading?: string | null;
}>();
const emit = defineEmits<{
    'update:modelValue': [value: string];
    preview: [value: string];
}>();

const open = ref(false);
const search = ref('');

const selected = computed(() =>
    props.groups
        .flatMap((g) => g.options)
        .find((o) => o.value === props.modelValue),
);
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();

    return props.groups
        .map((g) => ({
            ...g,
            options: g.options.filter((o) =>
                `${o.label} ${o.keywords ?? ''}`.toLowerCase().includes(q),
            ),
        }))
        .filter((g) => g.options.length);
});
const toggle = (value: boolean) => {
    open.value = value;
    search.value = '';
};
</script>

<template>
    <ComboboxRoot
        :open="open"
        :model-value="modelValue"
        ignore-filter
        :reset-search-term-on-blur="false"
        :reset-search-term-on-select="false"
        @update:open="toggle"
        @update:model-value="(v) => v && emit('update:modelValue', String(v))"
    >
        <ComboboxAnchor class="w-full">
            <ComboboxTrigger
                class="flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <span
                    class="truncate"
                    :class="{ 'text-muted-foreground': !selected }"
                    >{{ selected?.label ?? placeholder ?? 'Choose' }}</span
                >
                <ChevronsUpDown class="size-4 shrink-0 opacity-50" />
            </ComboboxTrigger>
        </ComboboxAnchor>
        <ComboboxPortal>
            <ComboboxContent
                position="popper"
                :side-offset="4"
                class="z-50 w-[max(var(--reka-combobox-trigger-width),17rem)] animate-in overflow-hidden rounded-xl border bg-popover text-popover-foreground shadow-xl shadow-primary/15 fade-in-0 zoom-in-95"
            >
                <div class="flex items-center gap-2 border-b px-3">
                    <Search class="size-4 shrink-0 opacity-50" />
                    <ComboboxInput
                        v-model="search"
                        :display-value="() => search"
                        auto-focus
                        class="h-10 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                        :placeholder="searchPlaceholder ?? 'Search'"
                    />
                </div>
                <ComboboxViewport class="max-h-64 overflow-y-auto p-1">
                    <p
                        v-if="!filtered.length"
                        class="px-3 py-6 text-center text-sm text-muted-foreground"
                    >
                        Nothing found
                    </p>
                    <ComboboxGroup v-for="(g, i) in filtered" :key="i">
                        <ComboboxLabel
                            v-if="g.label"
                            class="px-2 pt-2 pb-1 text-xs font-semibold text-primary"
                            >{{ g.label }}</ComboboxLabel
                        >
                        <ComboboxItem
                            v-for="o in g.options"
                            :key="o.value"
                            :value="o.value"
                            class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm outline-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
                        >
                            <button
                                v-if="previewable"
                                type="button"
                                class="grid size-7 shrink-0 place-items-center rounded-full bg-primary/10 text-primary transition-colors hover:bg-primary hover:text-primary-foreground"
                                :class="{
                                    'bg-primary text-primary-foreground':
                                        previewing === o.value,
                                }"
                                :aria-label="
                                    previewing === o.value
                                        ? `Stop ${o.label}`
                                        : `Hear ${o.label}`
                                "
                                @pointerdown.stop.prevent
                                @click.stop.prevent="emit('preview', o.value)"
                            >
                                <LoaderCircle
                                    v-if="previewLoading === o.value"
                                    class="size-3.5 animate-spin"
                                />
                                <Square
                                    v-else-if="previewing === o.value"
                                    class="size-3 fill-current"
                                />
                                <Play v-else class="size-3.5 fill-current" />
                            </button>
                            <span class="flex-1 truncate">{{ o.label }}</span>
                            <span
                                v-if="o.hint"
                                class="shrink-0 text-xs text-muted-foreground"
                                >{{ o.hint }}</span
                            >
                            <ComboboxItemIndicator
                                ><Check class="size-4"
                            /></ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxGroup>
                </ComboboxViewport>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>
