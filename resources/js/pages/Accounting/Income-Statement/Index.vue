<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface ReportAccount {
    id: number;
    account_code: string;
    account_name: string;
    balance: number;
}

interface ReportSection {
    id: number;
    section_key: string;
    name: string;
    total: number;
    accounts?: ReportAccount[];
    children?: ReportSection[];
}

interface Props {
    sections: ReportSection[];
    summary: {
        total_revenue: number;
        total_expenses: number;
        net_surplus_before_other_items: number;
        total_other_items: number;
        net_surplus: number;
        total_allocations: number;
        remaining_surplus: number;
    };
    filters: {
        from_date: string;
        to_date: string;
    };
}

const props = defineProps<Props>();

const allocationSection = computed(() =>
    props.sections.find(
        (section) => section.section_key === 'allocation_of_net_surplus',
    ),
);

const fromDate = ref(props.filters.from_date);
const toDate = ref(props.filters.to_date);

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
    }).format(Number(value || 0));

function generateReport() {
    router.get(
        '/accounting/income-statement',
        {
            from_date: fromDate.value,
            to_date: toDate.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
}

function printReport() {
    window.print();
}
</script>

<template>
    <Head title="Income Statement" />

    <div class="space-y-6 p-4 md:p-6">
        <div
            class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Income Statement
                </h1>
                <p class="text-muted-foreground text-sm">
                    Statement of revenue, expenses, and surplus
                </p>
            </div>

            <button
                type="button"
                class="hover:bg-muted rounded-md border px-4 py-2 text-sm font-medium"
                @click="printReport"
            >
                Print Report
            </button>
        </div>

        <div class="rounded-lg border p-4">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="mb-1 block text-sm font-medium"
                        >From Date</label
                    >
                    <input
                        v-model="fromDate"
                        type="date"
                        class="bg-background w-full rounded-md border px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium"
                        >To Date</label
                    >
                    <input
                        v-model="toDate"
                        type="date"
                        class="bg-background w-full rounded-md border px-3 py-2 text-sm"
                    />
                </div>

                <div class="flex items-end">
                    <button
                        type="button"
                        class="bg-primary text-primary-foreground w-full rounded-md px-4 py-2 text-sm font-medium hover:opacity-90"
                        @click="generateReport"
                    >
                        Generate Report
                    </button>
                </div>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-lg border p-4">
                <p class="text-muted-foreground text-sm">Total Revenue</p>
                <p class="mt-2 text-xl font-bold">
                    {{ formatCurrency(summary.total_revenue) }}
                </p>
            </div>

            <div class="rounded-lg border p-4">
                <p class="text-muted-foreground text-sm">Total Expenses</p>
                <p class="mt-2 text-xl font-bold">
                    {{ formatCurrency(summary.total_expenses) }}
                </p>
            </div>

            <div class="rounded-lg border p-4">
                <p class="text-muted-foreground text-sm">Net Surplus</p>
                <p class="mt-2 text-xl font-bold">
                    {{ formatCurrency(summary.net_surplus) }}
                </p>
            </div>
        </div>

        <div class="bg-background rounded-lg border p-6">
            <div class="mb-6 text-center">
                <h2 class="text-lg font-bold">
                    LAND BANKERS MULTI-PURPOSE COOPERATIVE
                </h2>
                <h3 class="mt-1 font-semibold">INCOME STATEMENT</h3>
                <p class="text-muted-foreground text-sm">
                    For the period {{ fromDate }} to {{ toDate }}
                </p>
            </div>

            <div class="space-y-5">
                <template
                    v-for="section in sections.filter(
                        (section) =>
                            ![
                                'net_surplus_before_other_items',
                                'total_other_items',
                                'net_surplus',
                                'allocation_of_net_surplus',
                            ].includes(section.section_key),
                    )"
                    :key="section.id"
                >
                    <div>
                        <div
                            class="flex justify-between border-b pb-2 font-bold"
                        >
                            <span>{{ section.name }}</span>
                            <span>{{ formatCurrency(section.total) }}</span>
                        </div>

                        <div
                            v-for="account in section.accounts || []"
                            :key="account.id"
                            class="flex justify-between py-1 pl-5 text-sm"
                        >
                            <span
                                >{{ account.account_code }} -
                                {{ account.account_name }}</span
                            >
                            <span>{{ formatCurrency(account.balance) }}</span>
                        </div>

                        <div
                            v-for="child in section.children || []"
                            :key="child.id"
                            class="mt-3"
                        >
                            <div
                                class="flex justify-between py-1 pl-3 font-medium"
                            >
                                <span>{{ child.name }}</span>
                                <span>{{ formatCurrency(child.total) }}</span>
                            </div>

                            <div
                                v-for="account in child.accounts || []"
                                :key="account.id"
                                class="flex justify-between py-1 pl-7 text-sm"
                            >
                                <span
                                    >{{ account.account_code }} -
                                    {{ account.account_name }}</span
                                >
                                <span>{{
                                    formatCurrency(account.balance)
                                }}</span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-8 space-y-3 border-t pt-4">
                <div class="flex justify-between font-semibold">
                    <span>NET SURPLUS BEFORE OTHER ITEMS</span>
                    <span>{{
                        formatCurrency(summary.net_surplus_before_other_items)
                    }}</span>
                </div>

                <div class="flex justify-between">
                    <span>ADD / (DEDUCT) OTHER ITEMS</span>
                    <span>{{ formatCurrency(summary.total_other_items) }}</span>
                </div>

                <div
                    class="flex justify-between border-t pt-3 text-lg font-bold"
                >
                    <span>NET SURPLUS</span>
                    <span>{{ formatCurrency(summary.net_surplus) }}</span>
                </div>

                <div class="pt-4">
                    <h3 class="mb-3 font-bold">ALLOCATION OF NET SURPLUS</h3>

                    <div
                        v-for="child in allocationSection?.children || []"
                        :key="child.id"
                        class="flex justify-between py-1 text-sm"
                    >
                        <span>{{ child.name }}</span>
                        <span>{{ formatCurrency(child.total) }}</span>
                    </div>

                    <div
                        class="mt-3 flex justify-between border-t pt-3 font-bold"
                    >
                        <span>TOTAL ALLOCATIONS</span>
                        <span>{{
                            formatCurrency(summary.total_allocations)
                        }}</span>
                    </div>

                    <div class="flex justify-between font-bold">
                        <span>REMAINING SURPLUS</span>
                        <span>{{
                            formatCurrency(summary.remaining_surplus)
                        }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    @page {
        size: portrait;
        margin: 15mm;
    }

    body {
        background: white !important;
    }

    button,
    input {
        display: none !important;
    }

    .rounded-lg {
        border: none !important;
    }
}
</style>
