<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Ban, PhoneCall, ShieldCheck, Trash2 } from '@lucide/vue';
import InitialsAvatar from '@/components/calling/InitialsAvatar.vue';
import StatusBadge from '@/components/calling/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useTeamUrl } from '@/composables/useTeamUrl';
import type { Contact } from '@/types';

defineProps<{
    contact: Contact;
    /** Pass true or false to show a tick box; leave out for none. */
    selected?: boolean;
    showLists?: boolean;
}>();
defineEmits<{ toggle: [] }>();
const { teamUrl } = useTeamUrl();

const dnc = (c: Contact) =>
    confirm(`Never call ${c.phone_e164} again?`) &&
    router.post(
        teamUrl(`/calling/contacts/${c.id}/do-not-call`),
        {},
        { preserveScroll: true },
    );
const allow = (c: Contact) =>
    confirm(
        `Has ${c.name ?? c.phone_e164} agreed to be called again? Your name is kept as the person who confirmed it.`,
    ) &&
    router.post(
        teamUrl(`/calling/contacts/${c.id}/allow`),
        { agreed: true },
        { preserveScroll: true },
    );
const remove = (c: Contact) =>
    confirm(
        `Delete ${c.name ?? c.phone_e164}? They leave every list and campaign. Past calls stay.`,
    ) &&
    router.delete(teamUrl(`/calling/contacts/${c.id}`), {
        preserveScroll: true,
    });
const consent = (c: Contact) =>
    router.post(
        teamUrl(`/calling/contacts/${c.id}/consent`),
        { status: 'granted', source: 'dashboard' },
        { preserveScroll: true },
    );
</script>

<template>
    <li
        class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 transition-colors hover:bg-accent/40 sm:px-5"
    >
        <input
            v-if="selected !== undefined"
            type="checkbox"
            class="size-4 accent-primary"
            :checked="selected"
            :aria-label="`Select ${contact.name ?? contact.phone_e164}`"
            @change="$emit('toggle')"
        />
        <InitialsAvatar :name="contact.name ?? contact.phone_e164" />
        <div class="min-w-0 flex-1">
            <p class="truncate font-medium">
                {{ contact.name ?? contact.phone_e164 }}
            </p>
            <p class="truncate text-sm text-muted-foreground tabular-nums">
                {{ contact.name ? contact.phone_e164 : 'No name'
                }}{{ contact.company ? ` · ${contact.company}` : '' }}
            </p>
            <p
                v-if="showLists && contact.lists?.length"
                class="mt-0.5 truncate text-xs text-muted-foreground"
            >
                In
                {{
                    contact.lists
                        .slice(0, 2)
                        .map((l) => l.name)
                        .join(', ')
                }}<template v-if="contact.lists.length > 2">
                    and {{ contact.lists.length - 2 }} more</template
                >
            </p>
            <StatusBadge
                class="mt-1 sm:!hidden"
                :status="
                    contact.do_not_call ? 'do not call' : contact.consent_status
                "
            />
        </div>
        <StatusBadge
            class="!hidden sm:!inline-flex"
            :status="
                contact.do_not_call ? 'do not call' : contact.consent_status
            "
        />
        <div class="flex w-full gap-1 pl-13 sm:w-auto sm:pl-0">
            <Button
                v-if="
                    !contact.do_not_call && contact.consent_status !== 'granted'
                "
                size="sm"
                variant="outline"
                class="rounded-full"
                title="This person agreed to be called"
                @click="consent(contact)"
                ><ShieldCheck />They agreed</Button
            >
            <Button
                v-if="!contact.do_not_call"
                size="sm"
                variant="ghost"
                class="rounded-full text-muted-foreground"
                @click="dnc(contact)"
                ><Ban />Do not call</Button
            >
            <Button
                v-else
                size="sm"
                variant="ghost"
                class="rounded-full text-muted-foreground"
                @click="allow(contact)"
                ><PhoneCall />Allow calls</Button
            >
            <Button
                size="icon-sm"
                variant="ghost"
                class="rounded-full text-muted-foreground"
                :aria-label="`Delete ${contact.name ?? contact.phone_e164}`"
                @click="remove(contact)"
                ><Trash2
            /></Button>
        </div>
    </li>
</template>
