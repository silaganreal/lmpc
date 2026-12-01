<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\FinancialStatementSection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type IncomeAccount object{
 *     id: int,
 *     section_id: int,
 *     account_code: string,
 *     account_name: string,
 *     account_type: string,
 *     normal_balance: string,
 *     total_debit: mixed,
 *     total_credit: mixed,
 *     balance: float
 * }
 */
class IncomeStatementController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $toDate = $validated['to_date'] ?? now()->toDateString();
        $fromDate = $validated['from_date']
            ?? now()->startOfYear()->toDateString();

        /** @var Collection<int, FinancialStatementSection> $sections */
        $sections = FinancialStatementSection::query()
            ->where('statement_type', 'income_statement')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();

        $accountBalances = DB::table('financial_statement_account_mappings as mappings')
            ->join(
                'financial_statement_sections as sections',
                'sections.id',
                '=',
                'mappings.section_id'
            )
            ->join(
                'chart_of_accounts as accounts',
                'accounts.id',
                '=',
                'mappings.chart_of_account_id'
            )
            ->leftJoinSub(
                DB::table('journal_entry_lines as lines')
                    ->join(
                        'journal_entries as entries',
                        'entries.id',
                        '=',
                        'lines.journal_entry_id'
                    )
                    ->whereIn('entries.status', ['posted', 'reversed'])
                    ->whereDate('entries.entry_date', '>=', $fromDate)
                    ->whereDate('entries.entry_date', '<=', $toDate)
                    ->groupBy('lines.chart_of_account_id')
                    ->select('lines.chart_of_account_id')
                    ->selectRaw('SUM(lines.debit) as total_debit')
                    ->selectRaw('SUM(lines.credit) as total_credit'),
                'balances',
                'balances.chart_of_account_id',
                '=',
                'accounts.id'
            )
            ->where('sections.statement_type', 'income_statement')
            ->where('sections.is_active', true)
            ->where('accounts.is_active', true)
            ->where('accounts.is_posting_allowed', true)
            ->select([
                'mappings.section_id',
                'accounts.id',
                'accounts.account_code',
                'accounts.account_name',
                'accounts.account_type',
                'accounts.normal_balance',
            ])
            ->selectRaw('
                COALESCE(balances.total_debit, 0) as total_debit,
                COALESCE(balances.total_credit, 0) as total_credit
            ')
            ->orderBy('mappings.display_order')
            ->get()
            ->map(function ($account) {
                $debit = (float) $account->total_debit;
                $credit = (float) $account->total_credit;

                // Revenue normally has a credit balance.
                // Expenses normally have a debit balance.
                $account->balance = match ($account->account_type) {
                    'income' => round($credit - $debit, 2),
                    'expense' => round($debit - $credit, 2),
                    default => round(
                        $account->normal_balance === 'credit'
                            ? $credit - $debit
                            : $debit - $credit,
                        2
                    ),
                };

                return $account;
            });

        /** @var Collection<array-key, Collection<int, IncomeAccount>> $accountsBySection */
        $accountsBySection = $accountBalances->groupBy('section_id');

        $revenueSection = $sections->firstWhere(
            'section_key',
            'revenue'
        );

        $expensesSection = $sections->firstWhere(
            'section_key',
            'expenses'
        );

        $otherItemsSection = $sections->firstWhere(
            'section_key',
            'other_items'
        );

        $totalRevenue = $this->sumSection(
            $revenueSection,
            $sections,
            $accountsBySection
        );

        $totalExpenses = $this->sumSection(
            $expensesSection,
            $sections,
            $accountsBySection
        );

        $netSurplusBeforeOtherItems = round(
            $totalRevenue - $totalExpenses,
            2
        );

        // Income accounts increase surplus; expense accounts
        // mapped to Other Items reduce surplus.
        $totalOtherItems = $this->sumOtherItems(
            $otherItemsSection,
            $sections,
            $accountsBySection
        );

        $netSurplus = round(
            $netSurplusBeforeOtherItems + $totalOtherItems,
            2
        );

        $allocationBase = max($netSurplus, 0);

        $allocations = [
            'general_reserve_fund_allocation' => round(
                $allocationBase * 0.10,
                2
            ),
            'education_training_fund_allocation' => round(
                $allocationBase * 0.10,
                2
            ),
            'land_building_fund_allocation' => round(
                $allocationBase * 0.07,
                2
            ),
            'community_development_fund_allocation' => round(
                $allocationBase * 0.03,
                2
            ),
        ];

        $totalAllocations = round(
            array_sum($allocations),
            2
        );

        $reportSections = $sections
            ->whereNull('parent_id')
            ->map(function ($section) use (
                $sections,
                $accountsBySection,
                $allocations,
                $netSurplusBeforeOtherItems,
                $totalOtherItems,
                $netSurplus,
                $totalRevenue,
                $totalExpenses,
                $totalAllocations
            ) {
                $key = $section->section_key;

                if ($key === 'net_surplus_before_other_items') {
                    return $this->calculatedSection(
                        $section,
                        $netSurplusBeforeOtherItems
                    );
                }

                if ($key === 'total_other_items') {
                    return $this->calculatedSection(
                        $section,
                        $totalOtherItems
                    );
                }

                if ($key === 'net_surplus') {
                    return $this->calculatedSection(
                        $section,
                        $netSurplus
                    );
                }

                if ($key === 'allocation_of_net_surplus') {
                    return $this->formatAllocationSection(
                        $section,
                        $sections,
                        $allocations,
                        $totalAllocations
                    );
                }

                $total = match ($key) {
                    'revenue' => $totalRevenue,
                    'expenses' => $totalExpenses,
                    default => $this->sumSection(
                        $section,
                        $sections,
                        $accountsBySection
                    ),
                };

                return $this->formatSection(
                    $section,
                    $sections,
                    $accountsBySection,
                    $total
                );
            })
            ->values();

        return Inertia::render(
            'Accounting/Income-Statement/Index',
            [
                'sections' => $reportSections,
                'summary' => [
                    'total_revenue' => $totalRevenue,
                    'total_expenses' => $totalExpenses,
                    'net_surplus_before_other_items' => $netSurplusBeforeOtherItems,
                    'total_other_items' => $totalOtherItems,
                    'net_surplus' => $netSurplus,
                    'total_allocations' => $totalAllocations,
                    'remaining_surplus' => round(
                        $netSurplus - $totalAllocations,
                        2
                    ),
                ],
                'filters' => [
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                ],
            ]
        );
    }

    /**
     * @param  Collection<int, FinancialStatementSection>  $sections
     * @param  Collection<array-key, Collection<int, IncomeAccount>>  $accountsBySection
     */
    private function sumSection(
        ?FinancialStatementSection $section,
        Collection $sections,
        Collection $accountsBySection
    ): float {
        if (! $section) {
            return 0;
        }

        $accountsTotal = $accountsBySection
            ->get($section->id, collect())
            ->sum('balance');

        $childrenTotal = $sections
            ->where('parent_id', $section->id)
            ->sum(fn ($child) => $this->sumSection(
                $child,
                $sections,
                $accountsBySection
            ));

        return round($accountsTotal + $childrenTotal, 2);
    }

    /**
     * @param  Collection<int, FinancialStatementSection>  $sections
     * @param  Collection<array-key, Collection<int, IncomeAccount>>  $accountsBySection
     */
    private function sumOtherItems(
        ?FinancialStatementSection $section,
        Collection $sections,
        Collection $accountsBySection
    ): float {
        if (! $section) {
            return 0;
        }

        $accountsTotal = $accountsBySection
            ->get($section->id, collect())
            ->sum(function ($account) {
                return $account->account_type === 'expense'
                    ? -$account->balance
                    : $account->balance;
            });

        $childrenTotal = $sections
            ->where('parent_id', $section->id)
            ->sum(fn ($child) => $this->sumOtherItems(
                $child,
                $sections,
                $accountsBySection
            ));

        return round($accountsTotal + $childrenTotal, 2);
    }

    /**
     * @param  Collection<int, FinancialStatementSection>  $sections
     * @param  Collection<array-key, Collection<int, IncomeAccount>>  $accountsBySection
     * @return array<string, mixed>
     */
    private function formatSection(
        FinancialStatementSection $section,
        Collection $sections,
        Collection $accountsBySection,
        ?float $total = null
    ): array {
        $accounts = $accountsBySection
            ->get($section->id, collect())
            ->map(fn ($account) => [
                'id' => $account->id,
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'total_debit' => (float) $account->total_debit,
                'total_credit' => (float) $account->total_credit,
                'balance' => (float) $account->balance,
            ])
            ->values();

        $children = $sections
            ->where('parent_id', $section->id)
            ->map(fn ($child) => $this->formatSection(
                $child,
                $sections,
                $accountsBySection
            ))
            ->values();

        $sectionTotal = $total ?? round(
            $accounts->sum('balance')
                + $children->sum('total'),
            2
        );

        return [
            'id' => $section->id,
            'section_key' => $section->section_key,
            'name' => $section->name,
            'total' => $sectionTotal,
            'accounts' => $accounts,
            'children' => $children,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calculatedSection(
        FinancialStatementSection $section,
        float $amount
    ): array {
        return [
            'id' => $section->id,
            'section_key' => $section->section_key,
            'name' => $section->name,
            'total' => round($amount, 2),
            'accounts' => [],
            'children' => [],
        ];
    }

    /**
     * @param  Collection<int, FinancialStatementSection>  $sections
     * @param  array<string, float>  $allocations
     * @return array<string, mixed>
     */
    private function formatAllocationSection(
        FinancialStatementSection $section,
        Collection $sections,
        array $allocations,
        float $total
    ): array {
        $children = $sections
            ->where('parent_id', $section->id)
            ->map(function ($child) use ($allocations) {
                return $this->calculatedSection(
                    $child,
                    $allocations[$child->section_key] ?? 0
                );
            })
            ->values();

        return [
            'id' => $section->id,
            'section_key' => $section->section_key,
            'name' => $section->name,
            'total' => $total,
            'accounts' => [],
            'children' => $children,
        ];
    }
}
