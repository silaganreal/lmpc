<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { dashboard, login } from '@/routes';

const modules = [
    {
        number: '01',
        title: 'Membership Management',
        description:
            'Manage member profiles, membership information, and cooperative records.',
        icon: 'users',
    },
    {
        number: '02',
        title: 'Savings and Deposits',
        description:
            'Monitor member savings, deposits, withdrawals, and account transactions.',
        icon: 'wallet',
    },
    {
        number: '03',
        title: 'Loan Management',
        description:
            'Manage loan applications, computations, amortization schedules, and balances.',
        icon: 'landmark',
    },
    {
        number: '04',
        title: 'Collections and Payments',
        description:
            'Record loan payments and monitor collection transactions.',
        icon: 'receipt',
    },
    {
        number: '05',
        title: 'Accounting Management',
        description:
            'Manage chart of accounts, journal entries, and general ledger records.',
        icon: 'calculator',
    },
    {
        number: '06',
        title: 'Financial Reports',
        description:
            'Generate trial balance, balance sheet, income statement, and other reports.',
        icon: 'chart',
    },
];
</script>

<template>
    <Head title="Welcome to LMPC" />

    <div class="min-h-screen bg-[#F5F8F6] text-[#18352B]">
        <!-- Navigation -->
        <header class="border-b border-[#E4ECE7] bg-white">
            <div
                class="mx-auto flex max-w-7xl items-center justify-between px-6 py-4 lg:px-8"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-12 w-12 items-center justify-center rounded-xl bg-[#176B50] text-lg font-bold text-white shadow-sm"
                    >
                        LM
                    </div>

                    <div>
                        <h1
                            class="text-lg font-bold tracking-wide text-[#18352B]"
                        >
                            LMPC
                        </h1>
                        <p class="text-xs text-gray-500">
                            Cooperative Management System
                        </p>
                    </div>
                </div>

                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    class="rounded-lg bg-[#176B50] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#12563F]"
                >
                    Go to Dashboard
                </Link>

                <Link
                    v-else
                    :href="login()"
                    class="rounded-lg bg-[#176B50] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#12563F]"
                >
                    Login to System
                </Link>
            </div>
        </header>

        <!-- Hero Section -->
        <main>
            <section class="relative overflow-hidden bg-[#102C46]">
                <div
                    class="absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#176B50] opacity-20 blur-3xl"
                ></div>

                <div
                    class="absolute -bottom-32 -left-24 h-80 w-80 rounded-full bg-[#D6A84B] opacity-10 blur-3xl"
                ></div>

                <div
                    class="relative mx-auto grid max-w-7xl items-center gap-12 px-6 py-20 lg:grid-cols-2 lg:px-8 lg:py-28"
                >
                    <div>
                        <div
                            class="mb-6 inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2 text-sm text-green-100"
                        >
                            <span
                                class="h-2 w-2 rounded-full bg-[#D6A84B]"
                            ></span>
                            Cooperative Management and Lending System
                        </div>

                        <h2
                            class="max-w-2xl text-4xl leading-tight font-bold tracking-tight text-white sm:text-5xl lg:text-6xl"
                        >
                            Empowering Members.
                            <span class="text-[#D6A84B]">
                                Strengthening
                                <span class="whitespace-nowrap"
                                    >Cooperation.</span
                                >
                            </span>
                        </h2>

                        <p
                            class="mt-6 max-w-xl text-base leading-8 text-slate-300 sm:text-lg"
                        >
                            A centralized digital platform designed to support
                            cooperative operations, simplify financial
                            management, and improve the delivery of services to
                            LMPC members.
                        </p>

                        <div class="mt-9 flex flex-wrap items-center gap-4">
                            <Link
                                v-if="$page.props.auth.user"
                                :href="dashboard()"
                                class="rounded-lg bg-[#D6A84B] px-7 py-3.5 text-sm font-bold text-[#102C46] shadow-lg transition hover:bg-[#E6BC65]"
                            >
                                Access Dashboard
                            </Link>

                            <Link
                                v-else
                                :href="login()"
                                class="rounded-lg bg-[#D6A84B] px-7 py-3.5 text-sm font-bold text-[#102C46] shadow-lg transition hover:bg-[#E6BC65]"
                            >
                                Access the System
                            </Link>

                            <a
                                href="#about"
                                class="rounded-lg border border-white/30 px-7 py-3.5 text-sm font-semibold text-white transition hover:bg-white/10"
                            >
                                Explore the System
                            </a>
                        </div>
                    </div>

                    <!-- Hero Information Card -->
                    <div class="relative">
                        <div
                            class="rounded-2xl border border-white/10 bg-white/10 p-6 shadow-2xl backdrop-blur-sm sm:p-8"
                        >
                            <div class="mb-8 flex items-center justify-between">
                                <div>
                                    <p class="text-sm text-slate-300">
                                        Welcome to
                                    </p>
                                    <h3
                                        class="mt-1 text-2xl font-bold text-white"
                                    >
                                        LMPC Digital Services
                                    </h3>
                                </div>

                                <div
                                    class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#D6A84B] text-xl font-bold text-[#102C46]"
                                >
                                    LM
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div
                                    class="rounded-xl border border-white/10 bg-white/10 p-5"
                                >
                                    <div
                                        class="text-2xl font-bold text-[#D6A84B]"
                                    >
                                        01
                                    </div>
                                    <p
                                        class="mt-2 text-sm font-semibold text-white"
                                    >
                                        Membership
                                    </p>
                                    <p class="mt-1 text-xs text-slate-300">
                                        Member records
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl border border-white/10 bg-white/10 p-5"
                                >
                                    <div
                                        class="text-2xl font-bold text-[#D6A84B]"
                                    >
                                        02
                                    </div>
                                    <p
                                        class="mt-2 text-sm font-semibold text-white"
                                    >
                                        Savings
                                    </p>
                                    <p class="mt-1 text-xs text-slate-300">
                                        Deposits and accounts
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl border border-white/10 bg-white/10 p-5"
                                >
                                    <div
                                        class="text-2xl font-bold text-[#D6A84B]"
                                    >
                                        03
                                    </div>
                                    <p
                                        class="mt-2 text-sm font-semibold text-white"
                                    >
                                        Lending
                                    </p>
                                    <p class="mt-1 text-xs text-slate-300">
                                        Loans and payments
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl border border-white/10 bg-white/10 p-5"
                                >
                                    <div
                                        class="text-2xl font-bold text-[#D6A84B]"
                                    >
                                        04
                                    </div>
                                    <p
                                        class="mt-2 text-sm font-semibold text-white"
                                    >
                                        Accounting
                                    </p>
                                    <p class="mt-1 text-xs text-slate-300">
                                        Financial reports
                                    </p>
                                </div>
                            </div>

                            <div
                                class="mt-5 rounded-xl border border-white/10 bg-[#176B50]/40 p-5"
                            >
                                <p class="text-sm font-semibold text-white">
                                    One integrated platform
                                </p>
                                <p
                                    class="mt-1 text-sm leading-6 text-slate-300"
                                >
                                    Connecting cooperative operations and
                                    financial information in one system.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- About Section -->
            <section id="about" class="px-6 py-20 lg:px-8">
                <div class="mx-auto max-w-7xl">
                    <div class="mx-auto max-w-3xl text-center">
                        <p
                            class="text-sm font-bold tracking-[0.2em] text-[#176B50] uppercase"
                        >
                            About the System
                        </p>

                        <h2
                            class="mt-3 text-3xl font-bold tracking-tight text-[#18352B] sm:text-4xl"
                        >
                            A Smarter Way to Manage Cooperative Operations
                        </h2>

                        <p class="mt-5 leading-8 text-gray-600">
                            The LMPC Cooperative Management and Lending System
                            brings essential cooperative processes into one
                            centralized platform. It is designed to help
                            organize member information, manage financial
                            transactions, and support accurate financial
                            reporting.
                        </p>
                    </div>

                    <!-- Modules -->
                    <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        <div
                            v-for="module in modules"
                            :key="module.number"
                            class="group rounded-2xl border border-[#E2EBE5] bg-white p-7 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-[#176B50]/40 hover:shadow-lg"
                        >
                            <div class="flex items-center justify-between">
                                <div
                                    class="flex h-12 w-12 items-center justify-center rounded-xl bg-[#EAF3ED] text-lg font-bold text-[#176B50]"
                                >
                                    {{ module.number }}
                                </div>

                                <span
                                    class="text-xs font-semibold tracking-wider text-gray-400 uppercase"
                                >
                                    LMPC
                                </span>
                            </div>

                            <h3 class="mt-6 text-lg font-bold text-[#18352B]">
                                {{ module.title }}
                            </h3>

                            <p class="mt-3 text-sm leading-7 text-gray-600">
                                {{ module.description }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Closing Banner -->
            <section class="px-6 pb-20 lg:px-8">
                <div
                    class="mx-auto max-w-7xl overflow-hidden rounded-2xl bg-[#176B50] px-8 py-12 text-center sm:px-12"
                >
                    <h2 class="text-2xl font-bold text-white sm:text-3xl">
                        Building a Stronger, More Connected Cooperative
                    </h2>

                    <p class="mx-auto mt-4 max-w-2xl leading-7 text-green-50">
                        Supporting efficient operations, organized financial
                        records, and better cooperative management through
                        technology.
                    </p>

                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="mt-8 inline-flex rounded-lg bg-white px-7 py-3 font-semibold text-[#176B50] transition hover:bg-green-50"
                    >
                        Go to Dashboard
                    </Link>

                    <Link
                        v-else
                        :href="login()"
                        class="mt-8 inline-flex rounded-lg bg-white px-7 py-3 font-semibold text-[#176B50] transition hover:bg-green-50"
                    >
                        Login to LMPC
                    </Link>
                </div>
            </section>
        </main>

        <!-- Footer -->
        <footer class="border-t border-[#E2EBE5] bg-white">
            <div
                class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-6 py-7 text-center sm:flex-row sm:text-left lg:px-8"
            >
                <div>
                    <p class="font-bold text-[#18352B]">
                        LMPC Cooperative Management System
                    </p>
                    <p class="mt-1 text-xs text-gray-500">
                        Digital solutions for cooperative operations.
                    </p>
                </div>

                <p class="text-xs text-gray-500">
                    © {{ new Date().getFullYear() }} LMPC. All rights reserved.
                </p>
            </div>
        </footer>
    </div>
</template>
