<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { route } from 'ziggy-js';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type StatementType = 'balance_sheet' | 'income_statement';

interface ChartOfAccount {
    id: number;
    account_code: string;
    account_name: string;
    account_type: string;
    normal_balance: string;
    is_active: boolean;
    is_posting_allowed: boolean;
}

interface AccountMapping {
    id: number;
    section_id: number;
    chart_of_account_id: number;
    display_order: number;
    chart_of_account: ChartOfAccount | null;
}

interface FinancialStatementSection {
    id: number;
    statement_type: StatementType;
    section_key: string;
    name: string;
    parent_id: number | null;
    display_order: number;
    allows_account_mapping: boolean;
    account_mappings: AccountMapping[];
    children: FinancialStatementSection[];
}

interface Props {
    sections: FinancialStatementSection[];
    unmappedAccounts: ChartOfAccount[];
    filters: {
        statement_type: StatementType;
    };
}

const props = defineProps<Props>();

const assignmentSelections = reactive<Record<number, number | ''>>({});

const assignmentForm = useForm({
    section_id: 0,
    chart_of_account_id: 0,
});

// dialog
const showRemoveDialog = ref(false);
const selectedMapping = ref<AccountMapping | null>(null);
const isRemoving = ref(false);

const statementType = computed(() => props.filters.statement_type);

const statementLabel = computed(() =>
    statementType.value === 'balance_sheet'
        ? 'Balance Sheet'
        : 'Income Statement',
);

const eligibleSections = computed(() => {
    const result: FinancialStatementSection[] = [];

    props.sections.forEach((section) => {
        if (section.allows_account_mapping) {
            result.push(section);
        }

        section.children?.forEach((child) => {
            if (child.allows_account_mapping) {
                result.push(child);
            }
        });
    });

    return result;
});

function compatibleSectionsFor(mapping: AccountMapping) {
    const account = mapping.chart_of_account;

    if (!account) {
        return [];
    }

    return eligibleSections.value.filter((section) => {
        // Keep the current assignment visible, including legacy mappings.
        if (section.id === mapping.section_id) {
            return true;
        }

        let rootKey = section.section_key;

        const parent = props.sections.find((item) =>
            item.children?.some((child) => child.id === section.id),
        );

        if (parent) {
            rootKey = parent.section_key;
        }

        const allowedTypes: Record<string, string[]> = {
            assets: ['asset'],
            liabilities: ['liability'],
            equity: ['equity'],
            revenue: ['income'],
            expenses: ['expense'],
        };

        return (allowedTypes[rootKey] ?? []).includes(account.account_type);
    });
}

function changeStatement(value: StatementType) {
    router.get(
        route('accounting.financial-statement-mapping.index'),
        { statement_type: value },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function assignAccount(section: FinancialStatementSection) {
    const accountId = assignmentSelections[section.id];

    if (!accountId) {
        return;
    }

    assignmentForm.section_id = section.id;
    assignmentForm.chart_of_account_id = Number(accountId);

    assignmentForm.post(route('accounting.financial-statement-mapping.store'), {
        preserveScroll: true,
        onSuccess: () => {
            assignmentSelections[section.id] = '';
            assignmentForm.reset();
        },
    });
}

function moveAccount(mapping: AccountMapping, sectionId: number) {
    if (!sectionId || sectionId === mapping.section_id) {
        return;
    }

    router.patch(
        route('accounting.financial-statement-mapping.update', mapping.id),
        { section_id: sectionId },
        {
            preserveScroll: true,
        },
    );
}

function removeMapping(mapping: AccountMapping) {
    selectedMapping.value = mapping;
    showRemoveDialog.value = true;
}

function confirmRemoveMapping() {
    if (!selectedMapping.value || isRemoving.value) {
        return;
    }

    isRemoving.value = true;

    router.delete(
        route(
            'accounting.financial-statement-mapping.destroy',
            selectedMapping.value.id,
        ),
        {
            preserveScroll: true,
            onSuccess: () => {
                showRemoveDialog.value = false;
                selectedMapping.value = null;
            },
            onFinish: () => {
                isRemoving.value = false;
            },
        },
    );
}

function accountTypeLabel(type: string): string {
    return type
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}
</script>

<template>
    <Head title="Financial Statement Mapping" />

    <div class="space-y-6 p-4 md:p-6">
        <!-- Page Header -->
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-2xl font-semibold text-gray-900">
                    Financial Statement Mapping
                </h1>
                <p class="mt-1 text-sm text-gray-500">
                    Manage which Chart of Accounts appear in each financial
                    statement section.
                </p>
            </div>

            <div class="w-full sm:w-64">
                <label
                    for="statement_type"
                    class="mb-1 block text-sm font-medium text-gray-700"
                >
                    Financial Statement
                </label>

                <select
                    id="statement_type"
                    :value="statementType"
                    @change="
                        changeStatement(
                            ($event.target as HTMLSelectElement)
                                .value as StatementType,
                        )
                    "
                    class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 focus:outline-none"
                >
                    <option value="balance_sheet">Balance Sheet</option>
                    <option value="income_statement">Income Statement</option>
                </select>
            </div>
        </div>

        <!-- Summary -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-lg border bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Statement</p>
                <p class="mt-1 text-lg font-semibold text-gray-900">
                    {{ statementLabel }}
                </p>
            </div>

            <div class="rounded-lg border bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Unmapped Accounts</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">
                    {{ unmappedAccounts.length }}
                </p>
            </div>

            <div class="rounded-lg border bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Sections Accepting Mappings</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">
                    {{ eligibleSections.length }}
                </p>
            </div>
        </div>

        <!-- Validation Errors -->
        <div
            v-if="Object.keys(assignmentForm.errors).length"
            class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700"
        >
            <p v-for="(error, key) in assignmentForm.errors" :key="key">
                {{ error }}
            </p>
        </div>

        <!-- Section Hierarchy -->
        <div class="space-y-5">
            <div
                v-for="section in sections"
                :key="section.id"
                class="overflow-hidden rounded-lg border bg-white shadow-sm"
            >
                <!-- Parent Section -->
                <div class="border-b bg-gray-50 px-5 py-3">
                    <h2 class="font-semibold text-gray-900">
                        {{ section.name }}
                    </h2>
                </div>

                <div class="space-y-4 p-4">
                    <!-- Parent mappings, if applicable -->
                    <div
                        v-if="section.allows_account_mapping"
                        class="space-y-3"
                    >
                        <h3 class="text-sm font-medium text-gray-700">
                            {{ section.name }} Accounts
                        </h3>

                        <div
                            v-if="section.account_mappings?.length"
                            class="overflow-x-auto"
                        >
                            <table class="w-full text-left text-sm">
                                <thead
                                    class="border-b bg-gray-50 text-gray-600"
                                >
                                    <tr>
                                        <th class="px-3 py-2">Account Code</th>
                                        <th class="px-3 py-2">Account Name</th>
                                        <th class="px-3 py-2">Type</th>
                                        <th class="px-3 py-2">Move To</th>
                                        <th class="px-3 py-2 text-right">
                                            Action
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr
                                        v-for="mapping in section.account_mappings"
                                        :key="mapping.id"
                                    >
                                        <td class="px-3 py-2 font-medium">
                                            {{
                                                mapping.chart_of_account
                                                    ?.account_code
                                            }}
                                        </td>
                                        <td class="px-3 py-2">
                                            {{
                                                mapping.chart_of_account
                                                    ?.account_name
                                            }}
                                        </td>
                                        <td class="px-3 py-2">
                                            {{
                                                accountTypeLabel(
                                                    mapping.chart_of_account
                                                        ?.account_type ?? '',
                                                )
                                            }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <select
                                                :value="mapping.section_id"
                                                @change="
                                                    moveAccount(
                                                        mapping,
                                                        Number(
                                                            (
                                                                $event.target as HTMLSelectElement
                                                            ).value,
                                                        ),
                                                    )
                                                "
                                                class="rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                                            >
                                                <option
                                                    v-for="target in compatibleSectionsFor(
                                                        mapping,
                                                    )"
                                                    :key="target.id"
                                                    :value="target.id"
                                                >
                                                    {{ target.name }}
                                                </option>
                                            </select>
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <button
                                                type="button"
                                                @click="removeMapping(mapping)"
                                                class="text-sm font-medium text-red-600 hover:text-red-800"
                                            >
                                                Remove
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div
                            v-else
                            class="rounded-md bg-gray-50 p-3 text-sm text-gray-500"
                        >
                            No accounts mapped to this section.
                        </div>

                        <div
                            v-if="unmappedAccounts.length"
                            class="flex flex-col gap-2 sm:flex-row"
                        >
                            <select
                                v-model="assignmentSelections[section.id]"
                                class="min-w-0 flex-1 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm"
                            >
                                <option value="">
                                    Select an unmapped account
                                </option>
                                <option
                                    v-for="account in unmappedAccounts"
                                    :key="account.id"
                                    :value="account.id"
                                >
                                    {{ account.account_code }} -
                                    {{ account.account_name }}
                                </option>
                            </select>

                            <button
                                type="button"
                                :disabled="
                                    !assignmentSelections[section.id] ||
                                    assignmentForm.processing
                                "
                                @click="assignAccount(section)"
                                class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                Assign Account
                            </button>
                        </div>
                    </div>

                    <!-- Child Sections -->
                    <div
                        v-for="child in section.children"
                        :key="child.id"
                        class="rounded-md border"
                    >
                        <div
                            class="flex flex-col justify-between gap-2 border-b bg-gray-50 px-4 py-3 sm:flex-row sm:items-center"
                        >
                            <div>
                                <h3 class="font-medium text-gray-800">
                                    {{ child.name }}
                                </h3>
                                <p class="text-xs text-gray-500">
                                    {{
                                        child.allows_account_mapping
                                            ? 'Accepts account mappings'
                                            : 'Mapping disabled'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="child.allows_account_mapping"
                            class="space-y-3 p-4"
                        >
                            <div
                                v-if="child.account_mappings?.length"
                                class="overflow-x-auto"
                            >
                                <table class="w-full text-left text-sm">
                                    <thead
                                        class="border-b bg-gray-50 text-gray-600"
                                    >
                                        <tr>
                                            <th class="px-3 py-2">
                                                Account Code
                                            </th>
                                            <th class="px-3 py-2">
                                                Account Name
                                            </th>
                                            <th class="px-3 py-2">Type</th>
                                            <th class="px-3 py-2">Move To</th>
                                            <th class="px-3 py-2 text-right">
                                                Action
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y">
                                        <tr
                                            v-for="mapping in child.account_mappings"
                                            :key="mapping.id"
                                        >
                                            <td class="px-3 py-2 font-medium">
                                                {{
                                                    mapping.chart_of_account
                                                        ?.account_code
                                                }}
                                            </td>
                                            <td class="px-3 py-2">
                                                {{
                                                    mapping.chart_of_account
                                                        ?.account_name
                                                }}
                                            </td>
                                            <td class="px-3 py-2">
                                                {{
                                                    accountTypeLabel(
                                                        mapping.chart_of_account
                                                            ?.account_type ??
                                                            '',
                                                    )
                                                }}
                                            </td>
                                            <td class="px-3 py-2">
                                                <select
                                                    :value="mapping.section_id"
                                                    @change="
                                                        moveAccount(
                                                            mapping,
                                                            Number(
                                                                (
                                                                    $event.target as HTMLSelectElement
                                                                ).value,
                                                            ),
                                                        )
                                                    "
                                                    class="rounded-md border border-gray-300 px-2 py-1.5 text-sm"
                                                >
                                                    <option
                                                        v-for="target in compatibleSectionsFor(
                                                            mapping,
                                                        )"
                                                        :key="target.id"
                                                        :value="target.id"
                                                    >
                                                        {{ target.name }}
                                                    </option>
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <button
                                                    type="button"
                                                    @click="
                                                        removeMapping(mapping)
                                                    "
                                                    class="text-sm font-medium text-red-600 hover:text-red-800"
                                                >
                                                    Remove
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div
                                v-else
                                class="rounded-md bg-gray-50 p-3 text-sm text-gray-500"
                            >
                                No accounts mapped to this section.
                            </div>

                            <div
                                v-if="unmappedAccounts.length"
                                class="flex flex-col gap-2 sm:flex-row"
                            >
                                <select
                                    v-model="assignmentSelections[child.id]"
                                    class="min-w-0 flex-1 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm"
                                >
                                    <option value="">
                                        Select an unmapped account
                                    </option>
                                    <option
                                        v-for="account in unmappedAccounts"
                                        :key="account.id"
                                        :value="account.id"
                                    >
                                        {{ account.account_code }} -
                                        {{ account.account_name }}
                                    </option>
                                </select>

                                <button
                                    type="button"
                                    :disabled="
                                        !assignmentSelections[child.id] ||
                                        assignmentForm.processing
                                    "
                                    @click="assignAccount(child)"
                                    class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    Assign Account
                                </button>
                            </div>
                        </div>

                        <div v-else class="p-4 text-sm text-gray-500">
                            This section is not configured to accept direct
                            account mappings.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="!sections.length"
            class="rounded-lg border bg-white p-8 text-center text-sm text-gray-500"
        >
            No active sections found for this financial statement.
        </div>

        <!-- Remove Mapping Confirmation Dialog -->
        <Dialog v-model:open="showRemoveDialog">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Remove Account Mapping</DialogTitle>

                    <DialogDescription>
                        Are you sure you want to remove this account from the
                        financial statement?
                    </DialogDescription>
                </DialogHeader>

                <div
                    v-if="selectedMapping?.chart_of_account"
                    class="rounded-md border bg-gray-50 p-3"
                >
                    <p class="text-sm font-semibold text-gray-900">
                        {{ selectedMapping.chart_of_account.account_code }}
                        -
                        {{ selectedMapping.chart_of_account.account_name }}
                    </p>

                    <p class="mt-1 text-xs text-gray-500">
                        This will only remove the financial statement mapping.
                        The Chart of Accounts record will not be deleted.
                    </p>
                </div>

                <DialogFooter>
                    <button
                        type="button"
                        @click="showRemoveDialog = false"
                        :disabled="isRemoving"
                        class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                    >
                        Cancel
                    </button>

                    <button
                        type="button"
                        @click="confirmRemoveMapping"
                        :disabled="isRemoving"
                        class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ isRemoving ? 'Removing...' : 'Remove Mapping' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
