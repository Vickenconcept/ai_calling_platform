<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import HomeCountry from '@/components/calling/HomeCountry.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});

const props = defineProps<{
    settings: {
        kill_switch: boolean;
        recording_enabled: boolean;
        test_number: string | null;
        test_number_confirmed_at: string | null;
    };
}>();
const { teamUrl } = useTeamUrl();
const { setupTabs } = useCallingNav();

const { info } = useRegion();
const safetyOpen = ref(false);
const safety = useForm({
    test_number: props.settings.test_number ?? '',
    confirm_test_number: !!props.settings.test_number_confirmed_at,
    recording_enabled: props.settings.recording_enabled,
    kill_switch: props.settings.kill_switch,
});
const saveSafety = () =>
    safety.put(teamUrl('/calling/settings'), {
        preserveScroll: true,
        onSuccess: () => (safetyOpen.value = false),
    });
</script>

<template>
    <Head title="Settings" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            description="Test calls, safety and your country."
        />
        <div><SectionTabs :tabs="setupTabs" /></div>

        <div
            class="relative flex animate-rise flex-wrap items-center gap-4 overflow-hidden surface p-6"
        >
            <div
                class="pointer-events-none absolute -top-12 right-10 size-40 animate-orb rounded-full bg-emerald-400/20 blur-3xl"
            />
            <span
                class="flex size-12 items-center justify-center rounded-2xl bg-emerald-500/15 text-emerald-600"
                ><ShieldCheck class="size-6"
            /></span>
            <div class="flex-1">
                <h2 class="font-semibold">Test calls and safety</h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        settings.test_number_confirmed_at
                            ? `Test calls ring ${settings.test_number}`
                            : 'Add your test number to hear your agents'
                    }}
                    · Recording {{ settings.recording_enabled ? 'on' : 'off' }}
                    <span
                        v-if="settings.kill_switch"
                        class="font-semibold text-destructive"
                        >· All calling is stopped</span
                    >
                </p>
            </div>
            <Button class="relative rounded-full" @click="safetyOpen = true"
                >Manage</Button
            >
        </div>

        <HomeCountry />

        <AppModal v-model:open="safetyOpen" title="Test calls and safety">
            <form
                id="safety-form"
                class="grid gap-4 text-sm"
                @submit.prevent="saveSafety"
            >
                <div class="grid gap-2">
                    <Label
                        >Your own phone number (test calls only ring
                        this)</Label
                    >
                    <Input
                        v-model="safety.test_number"
                        :placeholder="`+${info?.dial ?? '1'} …`"
                    />
                    <label class="flex items-center gap-2"
                        ><Toggle v-model="safety.confirm_test_number" /> This is
                        my own number and I agree to receive test calls</label
                    >
                </div>
                <label class="flex items-center gap-2"
                    ><Toggle v-model="safety.recording_enabled" /> Record calls
                    (tell people they are recorded)</label
                >
                <label
                    class="flex items-center gap-2 font-medium text-destructive"
                    ><Toggle v-model="safety.kill_switch" /> Stop all calling
                    now</label
                >
            </form>
            <template #footer>
                <Button variant="ghost" @click="safetyOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="safety-form"
                    class="rounded-full"
                    :disabled="safety.processing"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>
