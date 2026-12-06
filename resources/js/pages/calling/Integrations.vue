<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import PageHeader from '@/components/calling/PageHeader.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTeamUrl } from '@/composables/useTeamUrl';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Integrations', href: '#' }] },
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

const settingsForm = useForm({
    test_number: props.settings.test_number ?? '',
    confirm_test_number: !!props.settings.test_number_confirmed_at,
    recording_enabled: props.settings.recording_enabled,
    kill_switch: props.settings.kill_switch,
});
const saveSettings = () =>
    settingsForm.put(teamUrl('/calling/settings'), { preserveScroll: true });

const modes = [
    { value: 'managed', label: 'We provide it' },
    { value: 'byo', label: 'Use my own account' },
];
const forms: Record<string, ReturnType<typeof useForm>> = {};
const formFor = (kind: string, p: Provider) =>
    (forms[`${kind}:${p.key}`] ??= useForm({
        mode: p.mode,
        enabled: p.enabled,
        is_default: p.is_default,
        credentials: { api_key: '' } as Record<string, string>,
    }));
const save = (kind: string, p: Provider) =>
    formFor(kind, p).put(teamUrl(`/calling/integrations/${kind}/${p.key}`), {
        preserveScroll: true,
    });
</script>

<template>
    <Head title="Integrations" />
    <div class="flex flex-1 flex-col gap-6 p-4">
        <PageHeader
            title="Integrations"
            description="Choose the voice engine and phone carrier, and set your safety options."
        />

        <form
            class="grid gap-4 rounded-xl border bg-card p-5 md:grid-cols-2"
            @submit.prevent="saveSettings"
        >
            <h2 class="font-medium md:col-span-2">Test calls and safety</h2>
            <div class="grid gap-2">
                <Label>Your own phone number (test calls only ring this)</Label>
                <Input
                    v-model="settingsForm.test_number"
                    placeholder="+2348012345678"
                />
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="settingsForm.confirm_test_number"
                        type="checkbox"
                    />
                    This is my own number and I agree to receive test
                    calls</label
                >
            </div>
            <div class="grid content-start gap-3 text-sm">
                <label class="flex items-center gap-2"
                    ><input
                        v-model="settingsForm.recording_enabled"
                        type="checkbox"
                    />
                    Record calls (make sure you tell people they are
                    recorded)</label
                >
                <label class="flex items-center gap-2"
                    ><input
                        v-model="settingsForm.kill_switch"
                        type="checkbox"
                    />
                    Stop all calling now</label
                >
            </div>
            <div>
                <Button type="submit" :disabled="settingsForm.processing"
                    >Save</Button
                >
            </div>
        </form>

        <template
            v-for="group in [
                {
                    kind: 'voice_agent',
                    title: 'Voice engine',
                    items: voiceProviders,
                },
                {
                    kind: 'telephony',
                    title: 'Phone carriers',
                    items: telephonyProviders,
                },
            ]"
            :key="group.kind"
        >
            <h2 class="font-medium">{{ group.title }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div
                    v-for="p in group.items"
                    :key="p.key"
                    class="rounded-xl border bg-card p-5"
                >
                    <div class="flex items-center justify-between">
                        <div class="font-medium">{{ p.label }}</div>
                        <div class="flex gap-1">
                            <StatusBadge
                                v-if="p.is_default"
                                status="default"
                            /><StatusBadge
                                v-if="p.is_stub"
                                status="coming soon"
                            />
                        </div>
                    </div>
                    <div class="mt-3 grid gap-3">
                        <SelectField
                            v-model="formFor(group.kind, p).mode"
                            :options="modes"
                        />
                        <div
                            v-if="formFor(group.kind, p).mode === 'byo'"
                            class="grid gap-2"
                        >
                            <Label
                                >API key
                                {{
                                    p.has_credentials
                                        ? '(saved: leave blank to keep)'
                                        : ''
                                }}</Label
                            >
                            <Input
                                v-model="
                                    formFor(group.kind, p).credentials.api_key
                                "
                                type="password"
                                autocomplete="off"
                            />
                        </div>
                        <label class="flex items-center gap-2 text-sm"
                            ><input
                                v-model="formFor(group.kind, p).is_default"
                                type="checkbox"
                            />
                            Use as default</label
                        >
                        <div>
                            <Button size="sm" @click="save(group.kind, p)"
                                >Save</Button
                            >
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
