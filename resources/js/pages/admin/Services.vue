<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { AudioLines, CircleCheck, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import SectionTabs from '@/components/calling/SectionTabs.vue';
import SelectField from '@/components/calling/SelectField.vue';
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
};
type Choice = {
    key: string;
    label: string;
    ready: boolean;
    covers: string | null;
    backup: boolean;
};
const props = defineProps<{
    workspace: number;
    workspaces: { id: number; name: string }[];
    voiceProviders: Provider[];
    telephonyProviders: Provider[];
    webhookBase: string | null;
    mainCarrier: string;
    mainVoice: string;
    numberCarriers: {
        choices: Choice[];
        rules: { country: string; label: string; ready: boolean }[];
    };
}>();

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
const voiceError = ref('');
const useVoice = (voice: string) =>
    router.put(
        '/admin/services/voice',
        { voice },
        {
            preserveScroll: true,
            onSuccess: () => (voiceError.value = ''),
            onError: (errors) => (voiceError.value = errors.voice),
        },
    );
const backup = computed(() =>
    props.numberCarriers.choices.find((c) => c.backup),
);

const choose = (id: string) => router.get('/admin/services', { workspace: id });
// A separate account needs one key; SignalWire needs several, so it is only ever the platform's.
const singleKey = (items: Provider[]) =>
    items.filter((p) => !['signalwire', 'elevenlabs', 'africastalking'].includes(p.key));
const groups = computed(() => [
    {
        kind: 'voice_agent',
        title: 'AI voice',
        items: singleKey(props.voiceProviders),
    },
    {
        kind: 'telephony',
        title: 'Phone carriers',
        items: singleKey(props.telephonyProviders),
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
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Platform"
            description="The voice and phone services behind the app. Customers never see this."
        />
        <div><SectionTabs :tabs="adminTabs" /></div>

        <section class="grid gap-4">
            <h2 class="flex items-center gap-2 font-semibold">
                <Phone class="size-4 text-primary" /> Phone numbers
            </h2>
            <p class="text-sm text-muted-foreground">
                Pick who sells new numbers. Choosing one switches the others
                off. Numbers already bought stay where they are.
            </p>
            <div
                class="grid gap-3 sm:grid-cols-2"
                role="radiogroup"
                aria-label="New numbers come from"
            >
                <button
                    v-for="c in numberCarriers.choices"
                    :key="c.key"
                    type="button"
                    role="radio"
                    :aria-checked="c.key === mainCarrier"
                    :disabled="!c.ready && c.key !== mainCarrier"
                    class="surface p-5 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        c.key === mainCarrier
                            ? 'ring-2 ring-primary'
                            : 'surface-hover'
                    "
                    @click="c.key !== mainCarrier && useCarrier(c.key)"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ c.label }}</span>
                        <span
                            v-if="c.key === mainCarrier"
                            class="flex items-center gap-1 text-sm font-medium text-primary"
                            ><CircleCheck class="size-4" /> In use</span
                        >
                        <span
                            v-else-if="!c.ready"
                            class="text-sm text-muted-foreground"
                            >Add its keys to the server settings first</span
                        >
                        <span v-else class="text-sm text-muted-foreground"
                            >Use this</span
                        >
                    </span>
                    <span class="mt-2 block text-sm text-muted-foreground">
                        {{
                            c.covers
                                ? `Sells numbers in ${c.covers}.`
                                : 'Sells numbers in most countries.'
                        }}
                    </span>
                </button>
            </div>
            <p
                v-if="carrierError"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ carrierError }}
            </p>

            <div class="surface p-5 text-sm">
                <p class="mb-2 font-medium">Always the same</p>
                <ul class="grid gap-1 text-muted-foreground">
                    <li v-for="r in numberCarriers.rules" :key="r.country">
                        {{ r.country }}: {{ r.label }}
                        <span v-if="!r.ready">(needs its keys)</span>
                    </li>
                    <li v-if="backup && backup.key !== mainCarrier">
                        Countries the one in use does not cover:
                        {{ backup.label }}
                    </li>
                </ul>
            </div>
        </section>

        <section class="grid gap-3">
            <h2 class="flex items-center gap-2 font-semibold">
                <AudioLines class="size-4 text-primary" /> AI voice
            </h2>
            <p class="text-sm text-muted-foreground">
                Pick who talks on calls. If one stops working, switch to the
                other and agents move over by themselves. Nigeria stays as it
                is.
            </p>
            <div
                class="grid gap-3 sm:grid-cols-2"
                role="radiogroup"
                aria-label="Calls are answered and made by"
            >
                <button
                    v-for="p in voiceProviders"
                    :key="p.key"
                    type="button"
                    role="radio"
                    :aria-checked="p.key === mainVoice"
                    :disabled="!p.platform_configured && p.key !== mainVoice"
                    class="surface p-5 text-left transition disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        p.key === mainVoice
                            ? 'ring-2 ring-primary'
                            : 'surface-hover'
                    "
                    @click="p.key !== mainVoice && useVoice(p.key)"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ p.label }}</span>
                        <span
                            v-if="p.key === mainVoice"
                            class="flex items-center gap-1 text-sm font-medium text-primary"
                            ><CircleCheck class="size-4" /> In use</span
                        >
                        <span
                            v-else-if="!p.platform_configured"
                            class="text-sm text-muted-foreground"
                            >Add its keys to the server settings first</span
                        >
                        <span v-else class="text-sm text-muted-foreground"
                            >Use this</span
                        >
                    </span>
                </button>
            </div>
            <p v-if="voiceError" role="alert" class="text-sm text-destructive">
                {{ voiceError }}
            </p>
        </section>

        <details class="surface p-5">
            <summary class="cursor-pointer font-semibold">
                Advanced: a separate account for one workspace
            </summary>
            <div class="mt-4 grid gap-4">
                <p class="text-sm text-muted-foreground">
                    Only for a customer who brings their own account. Normal use
                    needs nothing here. Incoming results are
                    {{
                        webhookBase
                            ? `sent to ${webhookBase}`
                            : 'not set up yet'
                    }}.
                </p>
                <div class="grid max-w-md gap-2">
                    <Label>Workspace</Label>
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
                </div>
                <div v-for="g in groups" :key="g.kind" class="grid gap-2">
                    <p class="text-sm font-medium">{{ g.title }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="p in g.items"
                            :key="p.key"
                            variant="outline"
                            size="sm"
                            @click="edit(g.kind, p)"
                        >
                            {{ p.label }}
                            <span class="text-muted-foreground">{{
                                p.mode === 'byo' ? 'own account' : 'platform'
                            }}</span>
                        </Button>
                    </div>
                </div>
            </div>
        </details>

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
