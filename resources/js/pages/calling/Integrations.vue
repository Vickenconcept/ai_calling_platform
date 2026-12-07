<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { AudioLines, Phone, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import HomeCountry from '@/components/calling/HomeCountry.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';
import { useRegion } from '@/composables/useRegion';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Setup & billing', href: '#' }] },
});

type Provider = {
    key: string;
    label: string;
    is_stub: boolean;
    mode: string;
    enabled: boolean;
    is_default: boolean;
    has_credentials: boolean;
    platform_configured: boolean;
};
const props = defineProps<{
    voiceProviders: Provider[];
    telephonyProviders: Provider[];
    settings: {
        kill_switch: boolean;
        recording_enabled: boolean;
        test_number: string | null;
        test_number_confirmed_at: string | null;
    };
    webhookBase: string | null;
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

const groups = computed(() => [
    {
        kind: 'voice_agent',
        title: 'Voice engine',
        icon: AudioLines,
        items: props.voiceProviders,
    },
    {
        kind: 'telephony',
        title: 'Phone carriers',
        icon: Phone,
        items: props.telephonyProviders,
    },
]);
const modes = [
    { value: 'managed', label: 'We provide it' },
    { value: 'byo', label: 'Use my own account' },
];
const editing = ref<{ kind: string; provider: Provider } | null>(null);
const providerOpen = ref(false);
const providerForm = useForm({
    mode: 'managed',
    enabled: true,
    is_default: false,
    credentials: { api_key: '' },
});
const edit = (kind: string, provider: Provider) => {
    editing.value = { kind, provider };
    Object.assign(providerForm, {
        mode: provider.mode,
        enabled: provider.enabled,
        is_default: provider.is_default,
        credentials: { api_key: '' },
    });
    providerForm.clearErrors();
    providerOpen.value = true;
};
const saveProvider = () => {
    if (!editing.value) {
        return;
    }

    providerForm.put(
        teamUrl(
            `/calling/integrations/${editing.value.kind}/${editing.value.provider.key}`,
        ),
        { preserveScroll: true, onSuccess: () => (providerOpen.value = false) },
    );
};
</script>

<template>
    <Head title="Integrations" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Setup & billing"
            description="Voice engine, phone carrier and safety options."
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
                            : 'Add your own number to try agents'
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

        <section v-for="g in groups" :key="g.kind">
            <h2 class="mb-3 flex items-center gap-2 font-semibold">
                <component :is="g.icon" class="size-4 text-primary" />{{
                    g.title
                }}
            </h2>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <button
                    v-for="(p, i) in g.items"
                    :key="p.key"
                    type="button"
                    class="surface-hover animate-rise surface p-5 text-left"
                    :style="{ '--i': i }"
                    @click="edit(g.kind, p)"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ p.label }}</span>
                        <span class="flex gap-1"
                            ><StatusBadge
                                v-if="p.is_default"
                                status="default" /><StatusBadge
                                v-if="p.is_stub"
                                status="coming soon"
                        /></span>
                    </div>
                    <p class="mt-2 text-sm text-muted-foreground">
                        {{
                            p.mode === 'byo'
                                ? 'Using your own account'
                                : 'Provided by us'
                        }}
                        · Configure
                    </p>
                </button>
            </div>
        </section>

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
                        ><input
                            v-model="safety.confirm_test_number"
                            type="checkbox"
                            class="accent-primary"
                        />
                        This is my own number and I agree to receive test
                        calls</label
                    >
                </div>
                <label class="flex items-center gap-2"
                    ><input
                        v-model="safety.recording_enabled"
                        type="checkbox"
                        class="accent-primary"
                    />
                    Record calls (tell people they are recorded)</label
                >
                <label
                    class="flex items-center gap-2 font-medium text-destructive"
                    ><input v-model="safety.kill_switch" type="checkbox" /> Stop
                    all calling now</label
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

        <AppModal
            v-model:open="providerOpen"
            :title="editing?.provider.label ?? 'Provider'"
        >
            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label>Account</Label
                    ><SelectField
                        v-model="providerForm.mode"
                        :options="modes"
                    />
                </div>
                <div
                    v-if="providerForm.mode === 'byo'"
                    class="grid animate-rise gap-2"
                >
                    <Label
                        >API key
                        {{
                            editing?.provider.has_credentials
                                ? '(saved: leave blank to keep)'
                                : ''
                        }}</Label
                    >
                    <Input
                        v-model="providerForm.credentials.api_key"
                        type="password"
                        autocomplete="off"
                    />
                </div>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="providerForm.is_default"
                        type="checkbox"
                        class="accent-primary"
                    />
                    Use as default</label
                >
            </div>
            <template #footer>
                <Button variant="ghost" @click="providerOpen = false"
                    >Cancel</Button
                >
                <Button
                    class="rounded-full"
                    :disabled="providerForm.processing"
                    @click="saveProvider"
                    >Save</Button
                >
            </template>
        </AppModal>
    </div>
</template>
