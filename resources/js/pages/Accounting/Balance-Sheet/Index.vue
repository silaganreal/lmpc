<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface BalanceSheetAccount {
    id: number;
    account_code: string;
    account_name: string;
    normal_balance: string;
    total_debit: number;
    total_credit: number;
    balance: number;
}

interface ReportSection {
    id: number;
    section_key: string;
    name: string;
    total: number;
    accounts: BalanceSheetAccount[];
    children: ReportSection[];
}

interface Summary {
    total_assets: number;
    total_liabilities: number;
    total_equity: number;
    total_liabilities_and_equity: number;
    difference: number;
    is_balanced: boolean;
}

const props = defineProps<{
    sections: ReportSection[];
    summary: Summary;
    filters: {
        as_of_date: string;
    };
}>();

const asOfDate = ref(props.filters.as_of_date);

const breadcrumbs = [
    { title: 'Accounting', href: '#' },
    { title: 'Balance Sheet', href: '/accounting/balance-sheet' },
];

const formatAmount = (amount: number): string => {
    return new Intl.NumberFormat('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount ?? 0));
};

const formatDate = (date: string): string => {
    if (!date) return '';

    return new Date(`${date}T00:00:00`).toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
};

interface ReportRow {
    id: string;
    type: 'section' | 'account';
    name: string;
    code?: string;
    amount: number;
    depth: number;
    isRoot?: boolean;
}

const reportRows = computed<ReportRow[]>(() => {
    const rows: ReportRow[] = [];

    const addSection = (section: ReportSection, depth: number) => {
        rows.push({
            id: `section-${section.id}`,
            type: 'section',
            name: section.name,
            amount: section.total,
            depth,
            isRoot: depth === 0,
        });

        section.accounts.forEach((account) => {
            rows.push({
                id: `account-${account.id}-section-${section.id}`,
                type: 'account',
                name: account.account_name,
                code: account.account_code,
                amount: account.balance,
                depth: depth + 1,
            });
        });

        section.children.forEach((child) => {
            addSection(child, depth + 1);
        });
    };

    props.sections.forEach((section) => addSection(section, 0));

    return rows;
});

const generateReport = () => {
    router.get(
        '/accounting/balance-sheet',
        { as_of_date: asOfDate.value },
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
};

const printReport = () => {
    window.print();
};
</script>

<template>
    <Head title="Balance Sheet" />

    <div class="space-y-6 p-4 md:p-6">
        <!-- Page Heading -->
        <div
            class="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Balance Sheet</h1>
                <p class="text-muted-foreground text-sm">
                    Statement of Financial Position
                </p>
            </div>
        </div>

        <!-- Report Filters -->
        <div class="bg-card no-print rounded-xl border p-4 shadow-sm">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                <div class="w-full sm:max-w-xs">
                    <label
                        for="as_of_date"
                        class="mb-2 block text-sm font-medium"
                    >
                        As of Date
                    </label>

                    <input
                        id="as_of_date"
                        v-model="asOfDate"
                        type="date"
                        class="border-input bg-background h-10 w-full rounded-md border px-3 text-sm shadow-sm"
                    />
                </div>

                <div class="flex gap-2">
                    <button
                        type="button"
                        @click="generateReport"
                        class="bg-primary text-primary-foreground hover:bg-primary/90 inline-flex h-10 items-center justify-center rounded-md px-5 text-sm font-medium shadow"
                    >
                        Generate Report
                    </button>

                    <button
                        type="button"
                        @click="printReport"
                        class="bg-background hover:bg-accent inline-flex h-10 items-center justify-center rounded-md border px-5 text-sm font-medium shadow-sm"
                    >
                        Print Report
                    </button>
                </div>
            </div>
        </div>

        <!-- Printable Report Header -->
        <div class="print-only text-center">
            <h1 class="text-xl font-bold">
                LAND BANKERS MULTI-PURPOSE COOPERATIVE
            </h1>
            <p class="text-sm">Statement of Financial Position</p>
            <p class="mt-1 text-sm">
                As of {{ formatDate(filters.as_of_date) }}
            </p>
        </div>

        <!-- Summary Cards -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="bg-card rounded-xl border p-5 shadow-sm">
                <p class="text-muted-foreground text-sm font-medium">
                    Total Assets
                </p>
                <p class="mt-2 text-2xl font-bold tabular-nums">
                    ₱{{ formatAmount(summary.total_assets) }}
                </p>
            </div>

            <div class="bg-card rounded-xl border p-5 shadow-sm">
                <p class="text-muted-foreground text-sm font-medium">
                    Total Liabilities
                </p>
                <p class="mt-2 text-2xl font-bold tabular-nums">
                    ₱{{ formatAmount(summary.total_liabilities) }}
                </p>
            </div>

            <div class="bg-card rounded-xl border p-5 shadow-sm">
                <p class="text-muted-foreground text-sm font-medium">
                    Total Equity
                </p>
                <p class="mt-2 text-2xl font-bold tabular-nums">
                    ₱{{ formatAmount(summary.total_equity) }}
                </p>
            </div>
        </div>

        <!-- Balance Verification -->
        <div
            class="flex flex-col gap-2 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
            :class="
                summary.is_balanced
                    ? 'border-green-300 bg-green-50 dark:border-green-900 dark:bg-green-950/20'
                    : 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/20'
            "
        >
            <div>
                <p class="font-semibold">
                    {{
                        summary.is_balanced
                            ? 'Balance Sheet is Balanced'
                            : 'Balance Sheet is Not Balanced'
                    }}
                </p>
                <p class="text-muted-foreground text-sm">
                    Assets must equal Liabilities plus Equity.
                </p>
            </div>

            <div class="text-left sm:text-right">
                <p class="text-muted-foreground text-xs">Difference</p>
                <p class="text-lg font-bold tabular-nums">
                    ₱{{ formatAmount(summary.difference) }}
                </p>
            </div>
        </div>

        <!-- Balance Sheet Details -->
        <div class="bg-card overflow-hidden rounded-xl border shadow-sm">
            <div class="border-b p-4">
                <h2 class="font-semibold">Statement of Financial Position</h2>
                <p class="text-muted-foreground text-sm">
                    As of {{ formatDate(filters.as_of_date) }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">
                                Account Code
                            </th>
                            <th class="px-4 py-3 text-left font-semibold">
                                Account / Particulars
                            </th>
                            <th class="px-4 py-3 text-right font-semibold">
                                Amount (₱)
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="row in reportRows"
                            :key="row.id"
                            :class="
                                row.type === 'section'
                                    ? 'bg-muted/30 font-semibold'
                                    : 'hover:bg-muted/20'
                            "
                            class="border-t"
                        >
                            <td
                                class="text-muted-foreground px-4 py-3 whitespace-nowrap"
                            >
                                {{ row.code ?? '' }}
                            </td>

                            <td
                                class="px-4 py-3"
                                :style="{
                                    paddingLeft: `${16 + row.depth * 24}px`,
                                }"
                            >
                                {{ row.name }}
                            </td>

                            <td
                                class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ formatAmount(row.amount) }}
                            </td>
                        </tr>

                        <tr v-if="reportRows.length === 0">
                            <td
                                colspan="3"
                                class="text-muted-foreground px-4 py-10 text-center"
                            >
                                No Balance Sheet sections available.
                            </td>
                        </tr>
                    </tbody>

                    <tfoot class="bg-muted/40 border-t-2 font-bold">
                        <tr>
                            <td colspan="2" class="px-4 py-3">TOTAL ASSETS</td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ formatAmount(summary.total_assets) }}
                            </td>
                        </tr>

                        <tr>
                            <td colspan="2" class="px-4 py-3">
                                TOTAL LIABILITIES AND EQUITY
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{
                                    formatAmount(
                                        summary.total_liabilities_and_equity,
                                    )
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Print Signatories -->
        <div
            class="hidden print:grid print:grid-cols-3 print:gap-10 print:pt-16"
        >
            <div class="text-center">
                <div class="mb-2 border-b border-black"></div>
                <p class="font-semibold">Prepared by</p>
                <p class="text-xs">Accounting Staff</p>
            </div>

            <div class="text-center">
                <div class="mb-2 border-b border-black"></div>
                <p class="font-semibold">Reviewed by</p>
                <p class="text-xs">General Manager</p>
            </div>

            <div class="text-center">
                <div class="mb-2 border-b border-black"></div>
                <p class="font-semibold">Approved by</p>
                <p class="text-xs">Board of Directors</p>
            </div>
        </div>
    </div>
</template>

<style>
.print-only {
    display: none;
}

@media print {
    @page {
        size: A4 portrait;
        margin: 15mm;
    }

    body {
        background: white !important;
        color: black !important;
    }

    .no-print {
        display: none !important;
    }

    .print-only {
        display: block !important;
        margin-bottom: 24px;
    }

    .print\:grid {
        display: grid !important;
    }

    main {
        padding: 0 !important;
        margin: 0 !important;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    thead {
        display: table-header-group;
    }

    tr {
        break-inside: avoid;
    }

    th,
    td {
        color: black !important;
        border-color: #ccc !important;
    }

    .rounded-xl {
        border-radius: 0 !important;
        box-shadow: none !important;
    }
}
</style>
