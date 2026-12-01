<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type BalanceSection object{
 *     id: int,
 *     parent_id: int|null,
 *     section_key: string,
 *     name: string,
 *     display_order: int
 * }
 * @phpstan-type BalanceAccount array{
 *     id: int,
 *     section_id: int,
 *     account_code: string,
 *     account_name: string,
 *     normal_balance: string,
 *     total_debit: float,
 *     total_credit: float,
 *     balance: float
 * }
 */
class BalanceSheetController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'as_of_date' => ['nullable', 'date'],
        ]);

        $asOfDate = $validated['as_of_date']
            ?? now()->toDateString();

        /** @var Collection<int, BalanceSection> $sections */
        $sections = DB::table('financial_statement_sections')
            ->where('statement_type', 'balance_sheet')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();

        // Load mapped accounts and their posted journal activity.
        // Draft entries are excluded. Reversed entries and their
        // corresponding reversal entries are both included.
        $accountRows = DB::table('financial_statement_account_mappings as mapping')
            ->join(
                'financial_statement_sections as section',
                'mapping.section_id',
                '=',
                'section.id'
            )
            ->join(
                'chart_of_accounts as account',
                'mapping.chart_of_account_id',
                '=',
                'account.id'
            )
            ->leftJoin(
                'journal_entry_lines as line',
                'account.id',
                '=',
                'line.chart_of_account_id'
            )
            ->leftJoin('journal_entries as entry', function ($join) use ($asOfDate) {
                $join->on('line.journal_entry_id', '=', 'entry.id')
                    ->whereIn('entry.status', ['posted', 'reversed'])
                    ->whereDate('entry.entry_date', '<=', $asOfDate);
            })
            ->where('section.statement_type', 'balance_sheet')
            ->where('section.is_active', true)
            ->where('account.is_active', true)
            ->where('account.is_posting_allowed', true)
            ->select([
                'mapping.id as mapping_id',
                'mapping.display_order as mapping_order',
                'section.id as section_id',
                'section.section_key',
                'account.id as account_id',
                'account.account_code',
                'account.account_name',
                'account.normal_balance',
            ])
            ->selectRaw('
                COALESCE(
                    SUM(
                        CASE
                            WHEN entry.id IS NOT NULL
                            THEN line.debit
                            ELSE 0
                        END
                    ),
                    0
                ) as total_debit
            ')
            ->selectRaw('
                COALESCE(
                    SUM(
                        CASE
                            WHEN entry.id IS NOT NULL
                            THEN line.credit
                            ELSE 0
                        END
                    ),
                    0
                ) as total_credit
            ')
            ->groupBy(
                'mapping.id',
                'mapping.display_order',
                'section.id',
                'section.section_key',
                'account.id',
                'account.account_code',
                'account.account_name',
                'account.normal_balance'
            )
            ->orderBy('mapping.display_order')
            ->orderBy('account.account_code')
            ->get();

        /** @var Collection<array-key, Collection<int, BalanceAccount>> $accountsBySection */
        $accountsBySection = $accountRows
            ->map(function ($account) use ($sections) {
                $debit = (float) $account->total_debit;
                $credit = (float) $account->total_credit;

                // Determine whether this account belongs to Assets,
                // Liabilities, or Equity.
                $section = $sections->firstWhere('id', $account->section_id);

                $parent = $section
                    ? $sections->firstWhere('id', $section->parent_id)
                    : null;

                $rootKey = $parent
                    ? $parent->section_key
                    : $account->section_key;

                // Assets: debit minus credit.
                // Liabilities and Equity: credit minus debit.
                $balance = $rootKey === 'assets'
                    ? $debit - $credit
                    : $credit - $debit;

                return [
                    'id' => $account->account_id,
                    'section_id' => $account->section_id,
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'normal_balance' => $account->normal_balance,
                    'total_debit' => round($debit, 2),
                    'total_credit' => round($credit, 2),
                    'balance' => round($balance, 2),
                ];
            })
            ->groupBy('section_id');

        // Build the report hierarchy, including empty sections.
        $rootSections = $sections
            ->whereNull('parent_id')
            ->sortBy('display_order')
            ->values();

        $reportSections = $rootSections
            ->map(function ($section) use ($sections, $accountsBySection) {
                return $this->formatSection(
                    $section,
                    $sections,
                    $accountsBySection
                );
            })
            ->values();

        $totalAssets = (float) (
            $reportSections->firstWhere('section_key', 'assets')['total'] ?? 0
        );

        $totalLiabilities = (float) (
            $reportSections->firstWhere('section_key', 'liabilities')['total'] ?? 0
        );

        $totalEquity = (float) (
            $reportSections->firstWhere('section_key', 'equity')['total'] ?? 0
        );

        $totalLiabilitiesAndEquity = $totalLiabilities + $totalEquity;
        $difference = $totalAssets - $totalLiabilitiesAndEquity;

        return Inertia::render('Accounting/Balance-Sheet/Index', [
            'sections' => $reportSections,
            'summary' => [
                'total_assets' => round($totalAssets, 2),
                'total_liabilities' => round($totalLiabilities, 2),
                'total_equity' => round($totalEquity, 2),
                'total_liabilities_and_equity' => round(
                    $totalLiabilitiesAndEquity,
                    2
                ),
                'difference' => round($difference, 2),
                'is_balanced' => abs($difference) < 0.005,
            ],
            'filters' => [
                'as_of_date' => $asOfDate,
            ],
        ]);
    }

    /**
     * @param  BalanceSection  $section
     * @param  iterable<int, BalanceSection>  $sections
     * @param  Collection<array-key, Collection<int, BalanceAccount>>  $accountsBySection
     * @return array<string, mixed>
     */
    private function formatSection(
        object $section,
        iterable $sections,
        Collection $accountsBySection
    ): array {
        // Convert to a collection locally to retain Laravel collection methods.
        $sectionCollection = collect($sections);

        $children = $sectionCollection
            ->where('parent_id', $section->id)
            ->sortBy('display_order')
            ->values();

        $accounts = ($accountsBySection->get($section->id) ?? collect())
            ->values();

        $childSections = $children->map(function ($child) use (
            $sections,
            $accountsBySection
        ) {
            return $this->formatSection(
                $child,
                $sections,
                $accountsBySection
            );
        })->values();

        $total = $children->isNotEmpty()
            ? $childSections->sum('total')
            : $accounts->sum('balance');

        return [
            'id' => $section->id,
            'section_key' => $section->section_key,
            'name' => $section->name,
            'total' => round((float) $total, 2),
            'accounts' => $accounts,
            'children' => $childSections,
        ];
    }
}
