<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    ChevronRight,
    LogIn,
    Phone,
    PhoneCall,
    Plus,
    Users,
} from '@lucide/vue';
import { ref } from 'vue';
import AppModal from '@/components/calling/AppModal.vue';
import PageHeader from '@/components/calling/PageHeader.vue';
import StatCard from '@/components/calling/StatCard.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import Toggle from '@/components/calling/Toggle.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Customers', href: '/admin/users' }] },
});

type Row = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    suspended: boolean;
    admin: boolean;
    self: boolean;
    joined: string;
    teams_count: number;
    asked_for_number: boolean;
};

const props = defineProps<{
    users: {
        data: Row[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    counts: {
        all: number;
        unverified: number;
        suspended: number;
        requests: number;
    };
    totals: { workspaces: number; numbers: number; calls: number };
    search: string;
    filter: string;
}>();

const query = ref(props.search);
const show = (filter: string) =>
    router.get(
        '/admin/users',
        { search: query.value, filter },
        { preserveState: true },
    );
const go = (url: string | null) => url && router.get(url);
const filters = [
    { key: '', label: 'All', count: 'all' },
    { key: 'unverified', label: 'Unverified', count: 'unverified' },
    { key: 'suspended', label: 'Suspended', count: 'suspended' },
    { key: 'requests', label: 'Asked for a number', count: 'requests' },
] as const;

const open = ref(false);
const form = useForm({ name: '', email: '', password: '', verified: true });
const create = () => form.post('/admin/users');
const signInAs = (u: Row) => router.post(`/admin/users/${u.id}/impersonate`);
</script>

<template>
    <Head title="Customers" />
    <div class="flex flex-1 flex-col gap-6 p-6">
        <PageHeader
            title="Customers"
            description="Everyone with an account: sign-in, credit and numbers."
        >
            <Button class="rounded-full" @click="open = true"
                ><Plus />New customer</Button
            >
        </PageHeader>

        <button
            v-if="counts.requests && filter !== 'requests'"
            type="button"
            class="flex animate-rise items-center gap-3 surface border-amber-500/40 p-4 text-left"
            @click="show('requests')"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300"
                ><Phone class="size-5"
            /></span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold"
                    >{{ counts.requests }}
                    {{ counts.requests === 1 ? 'person wants' : 'people want' }}
                    their own number</span
                >
                <span class="block text-sm text-muted-foreground"
                    >Open them, then Allow or Decline.</span
                >
            </span>
            <ChevronRight class="size-4 shrink-0 text-muted-foreground" />
        </button>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard
                :index="0"
                :icon="Users"
                label="People"
                :value="counts.all"
            />
            <StatCard
                :index="1"
                tone="violet"
                :icon="Building2"
                label="Workspaces"
                :value="totals.workspaces"
            />
            <StatCard
                :index="2"
                tone="emerald"
                :icon="Phone"
                label="Phone numbers"
                :value="totals.numbers"
            />
            <StatCard
                :index="3"
                tone="amber"
                :icon="PhoneCall"
                label="Calls in 7 days"
                :value="totals.calls"
            />
        </div>

        <div class="surface p-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="f in filters"
                        :key="f.key"
                        size="sm"
                        class="rounded-full"
                        :variant="filter === f.key ? 'default' : 'outline'"
                        @click="show(f.key)"
                        >{{ f.label }} · {{ counts[f.count] }}</Button
                    >
                </div>
                <form class="flex gap-2" @submit.prevent="show(filter)">
                    <Input v-model="query" placeholder="Name or email" />
                    <Button type="submit">Search</Button>
                </form>
            </div>

            <p
                v-if="!users.data.length"
                class="py-8 text-center text-sm text-muted-foreground"
            >
                Nobody matches.
            </p>
            <ul class="divide-y">
                <li
                    v-for="u in users.data"
                    :key="u.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 text-sm"
                >
                    <span
                        class="flex size-10 items-center justify-center rounded-full bg-primary/10 font-semibold text-primary"
                        >{{ u.name.charAt(0).toUpperCase() }}</span
                    >
                    <span class="min-w-48 flex-1">
                        <span class="font-medium">{{ u.name }}</span>
                        <span class="block text-muted-foreground">{{
                            u.email
                        }}</span>
                    </span>
                    <span
                        v-if="u.asked_for_number"
                        class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-300"
                        >Asked for a number</span
                    >
                    <StatusBadge v-if="u.admin" status="admin" />
                    <StatusBadge
                        :status="
                            u.suspended
                                ? 'suspended'
                                : u.verified
                                  ? 'active'
                                  : 'unverified'
                        "
                    />
                    <span class="text-muted-foreground"
                        >Joined {{ u.joined }}</span
                    >
                    <span class="ml-auto flex gap-2">
                        <Button
                            v-if="
                                !u.self &&
                                !u.admin &&
                                u.verified &&
                                !u.suspended
                            "
                            size="sm"
                            variant="outline"
                            @click="signInAs(u)"
                            ><LogIn />Sign in as</Button
                        >
                        <Button size="sm" as-child
                            ><Link :href="`/admin/users/${u.id}`"
                                >Manage</Link
                            ></Button
                        >
                    </span>
                </li>
            </ul>
            <div class="mt-4 flex gap-2">
                <Button
                    v-if="users.prev_page_url"
                    variant="outline"
                    @click="go(users.prev_page_url)"
                    >Previous</Button
                >
                <Button
                    v-if="users.next_page_url"
                    variant="outline"
                    @click="go(users.next_page_url)"
                    >Next</Button
                >
            </div>
        </div>

        <AppModal
            v-model:open="open"
            title="New customer"
            description="They get their own workspace."
        >
            <form id="user-form" class="grid gap-4" @submit.prevent="create">
                <div class="grid gap-2">
                    <Label>Name</Label>
                    <Input v-model="form.name" placeholder="Full name" />
                </div>
                <div class="grid gap-2">
                    <Label>Email</Label>
                    <Input
                        v-model="form.email"
                        autocomplete="off"
                        placeholder="name@example.com"
                        type="email"
                    />
                </div>
                <div class="grid gap-2">
                    <Label>Password</Label>
                    <PasswordInput
                        v-model="form.password"
                        placeholder="At least 8 characters"
                        autocomplete="new-password"
                    />
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <Toggle v-model="form.verified" /> Email already verified
                </div>
                <p
                    v-for="(message, key) in form.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>
            </form>
            <template #footer>
                <Button variant="ghost" @click="open = false">Cancel</Button>
                <Button
                    type="submit"
                    form="user-form"
                    :disabled="form.processing"
                    >Create account</Button
                >
            </template>
        </AppModal>
    </div>
</template>
