<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { AudioLines, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCallingNav } from '@/composables/useCallingNav';

const { adminTabs } = useCallingNav();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Platform', href: '/admin/numbers' }] },
});

type Provider = {
    key: string;
    label: string;
    mode: string;
    enabled: boolean;
    is_default: boolean;
    has_credentials: boolean;
    platform_configured: boolean;
    capabilities: { search: boolean };
};
const props = defineProps<{
    workspace: number;
    workspaces: { id: number; name: string }[];
    voiceProviders: Provider[];
    telephonyProviders: Provider[];
    webhookBase: string | null;
    mainCarrier: string;
}>();
const carriers = computed(() =>
    props.telephonyProviders
        .filter((p) => p.key !== 'fake')
        .map((p) => ({ value: p.key, label: p.label })),
);
const carrierError = ref('');
const useCarrier = (carrier: string) =>
    router.put(
        '/admin/services/carrier',
        { carrier },
        {
            preserveScroll: true,
            onSuccess: () => (carrierError.value = ''),
            onError: (errors) => (carrierError.value = errors.carrier),
        },
    );
const choose = (id: string) => router.get('/admin/services', { workspace: id });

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
    { value: 'managed', label: 'Platform account' },
    { value: 'byo', label: 'Separate account' },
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
        `/admin/services/${props.workspace}/${editing.value.kind}/${editing.value.provider.key}`,
        { preserveScroll: true, onSuccess: () => (providerOpen.value = false) },
    );
};
</script>

<template>
    <Head title="Services" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Platform"
            description="The voice and phone services behind the app. Customers never see this."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <div class="grid gap-3 surface p-5 sm:max-w-md">
            <Label>New numbers come from</Label>
            <SelectField
                :model-value="mainCarrier"
                :options="carriers"
                @update:model-value="useCarrier"
            />
            <p
                v-if="carrierError"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ carrierError }}
            </p>
            <p class="text-sm text-muted-foreground">
                For every workspace. Numbers already bought stay where they are.
                SignalWire covers the US, Canada, the UK, Australia, Ireland and
                New Zealand. Other countries keep using Zernio, and Nigeria
                keeps PressOne.
            </p>
        </div>

        <div class="grid gap-3 surface p-5 sm:max-w-md">
            <Label>Workspace to set up</Label>
            <SelectField
                :model-value="String(workspace)"
                :options="
                    workspaces.map((w) => ({
                        value: String(w.id),
                        label: w.name,
                    }))
                "
                @update:model-value="choose"
            />
            <p class="text-sm text-muted-foreground">
                Nothing to do here for normal use: platform keys come from the
                server settings. Incoming results are
                {{ webhookBase ? `sent to ${webhookBase}` : 'not set up yet' }}.
            </p>
        </div>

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
                        <StatusBadge v-if="p.is_default" status="default" />
                    </div>
                    <p class="mt-2 text-sm text-muted-foreground">
                        {{
                            p.mode === 'byo'
                                ? 'Own account'
                                : p.platform_configured
                                  ? 'Platform key set'
                                  : 'Needs setup'
                        }}
                        · Configure
                    </p>
                </button>
            </div>
        </section>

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
                    ><Toggle v-model="providerForm.is_default" /> Use as
                    default</label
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
