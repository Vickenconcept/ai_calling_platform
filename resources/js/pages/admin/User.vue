<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { LogIn, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Customers', href: '/admin/users' }] },
});

const props = defineProps<{
    account: {
        id: number;
        name: string;
        email: string;
        verified: boolean;
        suspended: boolean;
        admin: boolean;
        self: boolean;
        joined: string;
    };
    workspaces: {
        id: number;
        name: string;
        role: string;
        balance_cents: number;
        numbers: string[];
        agents: number;
        calls: number;
        own_numbers_enabled: boolean;
        own_for_all: boolean;
        requested: boolean;
        shared: string[];
    }[];
}>();

const form = useForm({
    name: props.account.name,
    email: props.account.email,
    password: '',
    verified: props.account.verified,
});
const base = () => `/admin/users/${props.account.id}`;
const save = () =>
    form.put(base(), {
        preserveScroll: true,
        onSuccess: () => form.reset('password'),
    });
const signInAs = () => router.post(`${base()}/impersonate`);
const setSuspended = (suspended: boolean) =>
    confirm(
        suspended
            ? `Suspend ${props.account.name}? They are signed out and cannot sign in.`
            : `Let ${props.account.name} sign in again?`,
    ) &&
    router.put(`${base()}/suspension`, { suspended }, { preserveScroll: true });
const remove = () =>
    confirm(
        `Delete ${props.account.name} and the workspaces only they belong to? This cannot be undone.`,
    ) && router.delete(base());
const amounts = ref<Record<number, string>>({});
const addCredit = (id: number, name: string) =>
    confirm(`Add $${amounts.value[id]} to ${name}?`) &&
    router.post(
        `/admin/workspaces/${id}/credit`,
        { amount: amounts.value[id] },
        { preserveScroll: true, onSuccess: () => delete amounts.value[id] },
    );
const allow = (id: number, enabled: boolean) =>
    router.put(
        `/admin/workspaces/${id}/own-numbers`,
        { enabled },
        { preserveScroll: true },
    );
const callsFrom = (w: { numbers: string[]; shared: string[] }) => {
    if (w.numbers.length) {
        return `Their own number: ${w.numbers.join(', ')}`;
    }

    return w.shared.length
        ? `Your shared number: ${w.shared.join(', ')}`
        : 'Nothing yet';
};
</script>

<template>
    <Head :title="account.name" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader :title="account.name" :description="account.email">
            <StatusBadge v-if="account.admin" status="admin" />
            <StatusBadge
                :status="
                    account.suspended
                        ? 'suspended'
                        : account.verified
                          ? 'active'
                          : 'unverified'
                "
            />
            <template v-if="!account.self && !account.admin">
                <Button
                    v-if="account.verified && !account.suspended"
                    @click="signInAs"
                    ><LogIn />Sign in as</Button
                >
                <Button
                    variant="outline"
                    @click="setSuspended(!account.suspended)"
                    >{{ account.suspended ? 'Reactivate' : 'Suspend' }}</Button
                >
                <Button variant="destructive" @click="remove"
                    ><Trash2 />Delete</Button
                >
            </template>
        </PageHeader>

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <form class="grid gap-4 surface p-6" @submit.prevent="save">
                <h2 class="text-lg font-semibold">Account</h2>
                <div class="grid gap-2">
                    <Label>Name</Label>
                    <Input v-model="form.name" />
                </div>
                <div class="grid gap-2">
                    <Label>Email</Label>
                    <Input v-model="form.email" type="email" />
                </div>
                <div class="grid gap-2">
                    <Label>New password</Label>
                    <Input
                        v-model="form.password"
                        type="password"
                        autocomplete="new-password"
                        placeholder="Leave blank to keep"
                    />
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <Toggle v-model="form.verified" /> Email verified
                </div>
                <p
                    v-for="(message, key) in form.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
                <div>
                    <Button type="submit" :disabled="form.processing"
                        >Save changes</Button
                    >
                </div>
                <p class="text-sm text-muted-foreground">
                    Joined {{ account.joined }}
                </p>
            </form>

            <div class="grid gap-4 lg:col-span-2">
                <div v-for="w in workspaces" :key="w.id" class="surface p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold">{{ w.name }}</h2>
                        <span
                            class="text-sm text-muted-foreground capitalize"
                            >{{ w.role }}</span
                        >
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Balance</dt>
                            <dd class="text-xl font-semibold">
                                ${{ (w.balance_cents / 100).toFixed(2) }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Agents</dt>
                            <dd class="text-xl font-semibold">
                                {{ w.agents }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-muted/60 p-3">
                            <dt class="text-muted-foreground">Calls</dt>
                            <dd class="text-xl font-semibold">{{ w.calls }}</dd>
                        </div>
                    </dl>
                    <form
                        class="mt-4 flex gap-2"
                        @submit.prevent="addCredit(w.id, w.name)"
                    >
                        <Input
                            v-model="amounts[w.id]"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="Amount in $"
                            class="w-36"
                        />
                        <Button type="submit" :disabled="!amounts[w.id]"
                            >Add credit</Button
                        >
                    </form>

                    <div class="mt-4 border-t pt-4 text-sm">
                        <p class="text-muted-foreground">
                            Calls from: {{ callsFrom(w) }}
                        </p>
                        <div
                            v-if="w.requested && !w.own_numbers_enabled"
                            class="mt-3 flex flex-wrap items-center gap-2"
                        >
                            <span class="font-medium"
                                >Asked for their own number</span
                            >
                            <Button size="sm" @click="allow(w.id, true)"
                                >Allow</Button
                            >
                            <Button
                                size="sm"
                                variant="outline"
                                @click="allow(w.id, false)"
                                >Decline</Button
                            >
                        </div>
                        <p
                            v-if="!w.requested"
                            class="mt-1 text-muted-foreground"
                        >
                            {{
                                w.own_numbers_enabled
                                    ? 'They can buy a number and pay for it from their credit.'
                                    : 'They use your shared number. Switch this on to let them buy one.'
                            }}
                        </p>
                        <div
                            v-if="!w.requested || w.own_numbers_enabled"
                            class="mt-3 flex items-center gap-3"
                        >
                            <Toggle
                                :model-value="w.own_numbers_enabled"
                                :disabled="w.own_for_all"
                                :aria-label="`${w.name} may buy a number`"
                                @update:model-value="
                                    (value) => allow(w.id, Boolean(value))
                                "
                            />
                            <span>{{
                                w.own_for_all
                                    ? 'Everyone may buy their own number'
                                    : 'May buy their own number'
                            }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
