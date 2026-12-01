<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AddressModal from '@/components/profile/AddressModal.vue';
import BankTab from '@/components/profile/BankTab.vue';
import FamilyTab from '@/components/profile/FamilyTab.vue';
import ProfileTab from '@/components/profile/ProfileTab.vue';
import RelationModal from '@/components/profile/RelationModal.vue';
import AppButton from '@/components/ui/AppButton.vue';
import { useProfileEditors } from '@/composables/useProfileEditors';
import AppLayout from '@/layouts/AppLayout.vue';
import { describeMissing } from '@/lib/profileFields';
import type {
    EmployeeAddress,
    EmployeeProfile,
    EmployeeRelation,
    ProfileOptions,
    RelationKind,
} from '@/types';

const props = defineProps<{
    profile: EmployeeProfile;
    relations: Record<RelationKind, EmployeeRelation[]>;
    addresses: EmployeeAddress[];
    options: ProfileOptions;
    missing_fields: string[];
    steps_complete: Record<'profile' | 'family' | 'bank', boolean>;
    is_complete: boolean;
}>();

type Step = 'profile' | 'family' | 'bank' | 'done';

/**
 * Every step is required: the app stays closed until all three are done. They
 * are taken in order, and nobody moves on past a step that is not finished.
 */
const steps: Array<{ id: Exclude<Step, 'done'>; label: string; lede: string }> =
    [
        {
            id: 'profile',
            label: 'About you',
            lede: 'Your personal details, where you are from, a number we can reach you on and your home address. Fields marked * are required.',
        },
        {
            id: 'family',
            label: 'Family',
            lede: 'Add at least one next of kin: who we should call in an emergency. Dependants and other family members are optional.',
        },
        {
            id: 'bank',
            label: 'Bank account',
            lede: 'Where your pay goes: your bank, account number, the name on the account and your BVN.',
        },
    ];

/** A step can be opened once every step before it is finished. */
function canOpen(target: Step): boolean {
    if (target === 'done') {
        return props.is_complete;
    }

    const position = steps.findIndex((item) => item.id === target);

    return steps
        .slice(0, position)
        .every((item) => props.steps_complete[item.id]);
}

/** The first step still to be finished, or the end if there is none. */
function firstOpen(): Step {
    return steps.find((item) => !props.steps_complete[item.id])?.id ?? 'done';
}

function stepFromUrl(): Step {
    const wanted = new URLSearchParams(window.location.search).get('step');

    // Nobody skips a required step by editing the address bar.
    if (
        (wanted === 'profile' ||
            wanted === 'family' ||
            wanted === 'bank' ||
            wanted === 'done') &&
        canOpen(wanted)
    ) {
        return wanted;
    }

    return firstOpen();
}

const step = ref<Step>(stepFromUrl());

const index = computed(() => steps.findIndex((item) => item.id === step.value));
const current = computed(() => steps[index.value] ?? null);
const progress = computed(() =>
    step.value === 'done'
        ? 100
        : Math.round(((index.value + 1) / (steps.length + 1)) * 100),
);

/**
 * Saving a step reloads the page's props, so the URL is what carries the step
 * across that reload. Moving between steps is local and only rewrites it.
 */
function go(next: Step) {
    step.value = next;

    const url = new URL(window.location.href);
    url.searchParams.set('step', next);
    window.history.replaceState({}, '', url);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function afterProfile() {
    if (props.steps_complete.profile) {
        go('family');
    }
}

function afterBank() {
    if (props.is_complete) {
        go('done');
    }
}

const outstanding = computed(() => describeMissing(props.missing_fields));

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
} = useProfileEditors();
</script>

<template>
    <Head title="Getting set up" />

    <AppLayout
        heading="Getting set up"
        lede="A few details for the people team, one step at a time"
    >
        <!-- Where they are, and how far there is to go. -->
        <div class="mb-6">
            <div class="flex items-baseline justify-between gap-4">
                <p class="eyebrow">
                    <template v-if="current">
                        Step {{ index + 1 }} of {{ steps.length }}
                    </template>
                    <template v-else>Done</template>
                </p>
                <p class="tabular text-[12px] text-faint">{{ progress }}%</p>
            </div>

            <div
                class="mt-2 h-1.5 overflow-hidden rounded-full bg-line-soft"
                role="progressbar"
                :aria-valuenow="progress"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div
                    class="h-full rounded-full bg-brand transition-[width] duration-500 ease-out"
                    :style="{ width: `${progress}%` }"
                />
            </div>

            <ol class="mt-3 flex flex-wrap gap-x-5 gap-y-1">
                <li
                    v-for="(item, position) in steps"
                    :key="item.id"
                    class="flex items-center gap-1.5 text-[12.5px]"
                    :class="
                        item.id === step
                            ? 'font-medium text-text'
                            : position < index || step === 'done'
                              ? 'text-muted'
                              : 'text-faint'
                    "
                >
                    <span
                        class="grid size-4 place-items-center rounded-full text-[10px]"
                        :class="
                            position < index || step === 'done'
                                ? 'bg-signal text-white'
                                : item.id === step
                                  ? 'bg-brand text-white'
                                  : 'bg-line-soft text-faint'
                        "
                        aria-hidden="true"
                    >
                        {{
                            position < index || step === 'done'
                                ? '✓'
                                : position + 1
                        }}
                    </span>
                    {{ item.label }}
                </li>
            </ol>
        </div>

        <!-- Why they are here, and exactly what is still owed. -->
        <div
            v-if="!is_complete"
            class="mb-6 flex items-start gap-3 rounded-2xl border border-brass/40 bg-brass-soft px-4 py-3.5"
            role="status"
        >
            <svg
                class="mt-0.5 size-[18px] shrink-0 text-brass"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="8.5" />
                <path d="M12 8v4.5M12 16h.01" />
            </svg>

            <div class="min-w-0 text-[13px] leading-relaxed">
                <p class="font-semibold">
                    Please fill in your details before you continue
                </p>
                <p class="mt-0.5 text-muted">
                    Once these are filled in, you can carry on to your
                    dashboard.
                </p>
                <p class="mt-1.5">
                    <span class="font-medium">Still needed:</span>
                    {{ outstanding }}.
                </p>
            </div>
        </div>

        <template v-if="current">
            <div class="mb-5">
                <h2
                    class="font-display text-[19px] font-semibold tracking-tight"
                >
                    {{ current.label }}
                </h2>
                <p class="mt-1 max-w-2xl text-[13.5px] text-muted">
                    {{ current.lede }}
                </p>
            </div>

            <ProfileTab
                v-if="step === 'profile'"
                :profile="profile"
                :addresses="addresses"
                :options="options"
                :missing-fields="missing_fields"
                @edit-address="editAddress"
                @saved="afterProfile"
            />

            <template v-else-if="step === 'family'">
                <FamilyTab
                    :relations="relations"
                    :options="options"
                    @add="addRelation"
                    @edit="editRelation"
                />

                <div class="mt-6 flex items-center justify-between gap-3">
                    <AppButton variant="ghost" @click="go('profile')">
                        Back
                    </AppButton>
                    <div class="flex items-center gap-3">
                        <p
                            v-if="!steps_complete.family"
                            class="text-[12.5px] text-muted"
                        >
                            Add a next of kin to continue.
                        </p>
                        <AppButton
                            :disabled="!steps_complete.family"
                            @click="go('bank')"
                        >
                            Continue
                        </AppButton>
                    </div>
                </div>
            </template>

            <template v-else-if="step === 'bank'">
                <BankTab
                    :profile="profile"
                    :options="options"
                    @saved="afterBank"
                />

                <div class="mt-6 flex items-center justify-between gap-3">
                    <AppButton variant="ghost" @click="go('family')">
                        Back
                    </AppButton>
                    <AppButton
                        v-if="is_complete"
                        variant="secondary"
                        @click="go('done')"
                    >
                        Continue
                    </AppButton>
                </div>
            </template>
        </template>

        <!-- The end: the dashboard shows them round the first time they
             land on it, so nothing more is needed here. -->
        <div
            v-else
            class="rounded-2xl border border-line bg-panel px-6 py-10 text-center shadow-panel"
        >
            <span
                class="mx-auto grid size-11 place-items-center rounded-full bg-signal/15 text-signal"
                aria-hidden="true"
            >
                <svg
                    class="size-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <path d="m5 12.5 4.5 4.5L19 7.5" />
                </svg>
            </span>
            <h2
                class="mt-4 font-display text-[21px] font-semibold tracking-tight"
            >
                You are all set
            </h2>
            <p class="mx-auto mt-1.5 max-w-md text-[13.5px] text-muted">
                Thank you. Your details are with the people team. You can update
                them any time from My profile, in the menu under your name.
            </p>
            <Link href="/dashboard" class="mt-6 inline-block">
                <AppButton size="lg">Go to the dashboard</AppButton>
            </Link>
        </div>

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
