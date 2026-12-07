<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Globe } from '@lucide/vue';
import { ref } from 'vue';
import CountrySelect from '@/components/calling/CountrySelect.vue';
import { Button } from '@/components/ui/button';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';

const { teamUrl } = useTeamUrl();
const { saved, country } = useRegion();
const choice = ref(country.value ?? '');
const saving = ref(false);

const save = () =>
    router.put(
        teamUrl('/calling/settings'),
        { country: choice.value },
        {
            preserveScroll: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
        },
    );
</script>

<template>
    <div class="flex animate-rise flex-wrap items-center gap-4 surface p-6">
        <span
            class="flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary"
            ><Globe class="size-6"
        /></span>
        <div class="min-w-56 flex-1">
            <h2 class="font-semibold">Your country</h2>
            <p class="text-sm text-muted-foreground">
                Shows its voices first and reads local phone numbers. You can
                still call and pick voices for any country.
            </p>
        </div>
        <CountrySelect v-model="choice" class="w-56" />
        <Button
            class="rounded-full"
            :disabled="!choice || choice === saved || saving"
            @click="save"
            >Save</Button
        >
    </div>
</template>
