<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AddressModal from '@/components/profile/AddressModal.vue';
import BankTab from '@/components/profile/BankTab.vue';
import FamilyTab from '@/components/profile/FamilyTab.vue';
import ProfileTab from '@/components/profile/ProfileTab.vue';
import RelationModal from '@/components/profile/RelationModal.vue';
import { useProfileEditors } from '@/composables/useProfileEditors';
import AppLayout from '@/layouts/AppLayout.vue';
import { provideProfileBase } from '@/lib/profileBase';
import { describeMissing } from '@/lib/profileFields';
import type {
    EmployeeAddress,
    EmployeeProfile,
    EmployeeRelation,
    ProfileOptions,
    ProfileTab as Tab,
    RelationKind,
} from '@/types';

const props = defineProps<{
    profile: EmployeeProfile;
    relations: Record<RelationKind, EmployeeRelation[]>;
    addresses: EmployeeAddress[];
    options: ProfileOptions;
    missing_fields: string[];
    is_complete: boolean;
    /**
     * Set when a super admin has a member of staff's record open rather than
     * their own: whose it is, where its forms save, and the way back.
     */
    editing?: { id: number; name: string; base: string; back: string } | null;
}>();

const base = props.editing?.base ?? '/profile';

// Every form, modal and the photo picker below saves to this address.
provideProfileBase(base);

const heading = computed(() =>
    props.editing ? `${props.editing.name}'s profile` : 'My profile',
);

const tabs: Array<{ id: Tab; label: string }> = [
    { id: 'profile', label: 'Profile' },
    { id: 'family', label: 'Family' },
    { id: 'bank', label: 'Bank Account' },
];

function tabFromUrl(): Tab {
    const wanted = new URLSearchParams(window.location.search).get('tab');

    return tabs.some((tab) => tab.id === wanted) ? (wanted as Tab) : 'profile';
}

const tab = ref<Tab>(tabFromUrl());

/**
 * Every tab's data ships with the page, so switching is a local move. The URL
 * follows along without a visit so a tab can still be linked to and survives
 * a reload.
 */
function open(next: Tab) {
    tab.value = next;

    const url = new URL(window.location.href);
    url.searchParams.set('tab', next);
    window.history.replaceState({}, '', url);
}

const outstanding = computed(() => describeMissing(props.missing_fields));

// Relations and addresses are edited in a modal.
const {
    relationOpen,
    relationKind,
    editingRelation,
    addressOpen,
    editingAddress,
    addRelation,
    editRelation,
    removeRelation,
    editAddress,
    removeAddress,
} = useProfileEditors(base);
</script>

<template>
    <Head :title="heading" />

    <AppLayout
        :heading="heading"
        :lede="
            editing
                ? 'Their record with the people team, kept by you as a super admin'
                : 'Your record with the people team, kept by you'
        "
    >
        <Link
            v-if="editing"
            :href="editing.back"
            class="mb-4 inline-flex items-center gap-1.5 text-[13px] text-muted transition-colors hover:text-text"
        >
            <svg
                class="size-3.5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <path d="M15 18l-6-6 6-6" />
            </svg>
            Back to {{ editing.name }}
        </Link>

        <!-- The gate that sent them here says why, so the page is not just a
             form they were dropped into for no visible reason. -->
        <div
            v-if="!is_complete"
            class="mb-5 flex items-start gap-3 rounded-2xl border border-brass/40 bg-brass-soft px-4 py-3.5"
        >
            <svg
                class="mt-0.5 size-[18px] shrink-0 text-brass"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
            >
                <circle cx="12" cy="12" r="8.5" />
                <path d="M12 8v4.5M12 16h.01" />
            </svg>

            <div class="min-w-0 text-[13px] leading-relaxed">
                <template v-if="editing">
                    <p class="font-semibold">
                        {{ editing.name }}'s profile is not complete
                    </p>
                    <p class="mt-0.5 text-muted">
                        Still needed: {{ outstanding }}. Until these are filled
                        in, they will be asked for them the next time they sign
                        in.
                    </p>
                </template>
                <template v-else>
                    <p class="font-semibold">
                        Please complete your profile to carry on
                    </p>
                    <p class="mt-0.5 text-muted">
                        Still needed: {{ outstanding }}. The rest of the app
                        opens up once these are filled in. Anything not marked
                        with * is optional.
                    </p>
                </template>
            </div>
        </div>

        <!-- Tabs -->
        <!-- overflow-y-hidden: the tabs sit 1px into the border (-mb-px), which
             overflow-x-auto would otherwise turn into a vertical scrollbar. -->
        <div
            class="mb-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-line"
        >
            <button
                v-for="item in tabs"
                :key="item.id"
                type="button"
                :aria-current="tab === item.id ? 'page' : undefined"
                :class="[
                    'relative -mb-px shrink-0 px-4 py-3 text-[13.5px] font-medium',
                    'transition-colors duration-200 ease-out',
                    tab === item.id
                        ? 'text-text'
                        : 'text-muted hover:text-text',
                ]"
                @click="open(item.id)"
            >
                {{ item.label }}
                <span
                    :class="[
                        'absolute inset-x-3 bottom-0 h-[2px] rounded-t-full bg-brand',
                        'transition-all duration-300 ease-out',
                        tab === item.id ? 'opacity-100' : 'scale-x-0 opacity-0',
                    ]"
                />
            </button>
        </div>

        <ProfileTab
            v-if="tab === 'profile'"
            :profile="profile"
            :addresses="addresses"
            :options="options"
            :missing-fields="missing_fields"
            @edit-address="editAddress"
        />

        <FamilyTab
            v-else-if="tab === 'family'"
            :relations="relations"
            :options="options"
            @add="addRelation"
            @edit="editRelation"
        />

        <BankTab v-else :profile="profile" :options="options" />

        <RelationModal
            :open="relationOpen"
            :kind="relationKind"
            :relation="editingRelation"
            :options="options"
            @close="relationOpen = false"
            @removed="removeRelation"
        />

        <AddressModal
            :open="addressOpen"
            :address="editingAddress"
            :options="options"
            @close="addressOpen = false"
            @removed="removeAddress"
        />
    </AppLayout>
</template>
