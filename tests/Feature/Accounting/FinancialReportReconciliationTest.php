<?php

namespace Tests\Feature\Accounting;

use App\Models\ChartOfAccount;
use App\Models\User;
use App\Services\Accounting\JournalEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialReportReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_balance_and_general_ledger_agree_on_account_balances(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            'TEST-REC-1001',
            'Reconciliation Test Cash',
            'asset',
            'debit'
        );

        $payable = $this->createAccount(
            'TEST-REC-2001',
            'Reconciliation Test Payable',
            'liability',
            'credit'
        );

        // Create and post a balanced journal entry.
        $service = app(JournalEntryService::class);

        $entry = $service->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Financial report reconciliation test',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 1200,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $payable->id,
                    'debit' => 0,
                    'credit' => 1200,
                ],
            ],
        ], $user->id);

        $service->post($entry, $user->id);

        // 1. Verify Trial Balance totals.
        $trialBalanceResponse = $this->actingAs($user)->get(
            route('accounting.trial-balance.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $trialBalanceResponse->assertOk();

        $trialBalanceResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Trial-Balance/Index')
            ->where('summary.total_debits', 1200)
            ->where('summary.total_credits', 1200)
            ->where('summary.difference', 0)
            ->where('summary.is_balanced', true)
        );

        // 2. Verify Cash General Ledger.
        $cashResponse = $this->get(
            route('accounting.general-ledger.show', [
                'chartOfAccount' => $cash->id,
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])
        );

        $cashResponse->assertOk();

        $cashResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/General-Ledger/Show')
            ->where('openingBalance', 0)
            ->where('summary.total_debit', 1200)
            ->where('summary.total_credit', 0)
            ->where('summary.closing_balance', 1200)
        );

        // 3. Verify Accounts Payable General Ledger.
        $payableResponse = $this->get(
            route('accounting.general-ledger.show', [
                'chartOfAccount' => $payable->id,
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])
        );

        $payableResponse->assertOk();

        $payableResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/General-Ledger/Show')
            ->where('openingBalance', 0)
            ->where('summary.total_debit', 0)
            ->where('summary.total_credit', 1200)
            ->where('summary.closing_balance', 1200)
        );
    }

    public function test_balance_sheet_agrees_with_trial_balance(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            'TEST-REC-1101',
            'Reconciliation Test Cash',
            'asset',
            'debit'
        );

        $payable = $this->createAccount(
            'TEST-REC-2101',
            'Reconciliation Test Payable',
            'liability',
            'credit'
        );

        $capital = $this->createAccount(
            'TEST-REC-3101',
            'Reconciliation Test Share Capital',
            'equity',
            'credit'
        );

        // Create the official Balance Sheet hierarchy.
        $assets = $this->createStatementSection(
            'assets',
            'Assets'
        );

        $currentAssets = $this->createStatementSection(
            'current_assets',
            'Current Assets',
            $assets
        );

        $liabilities = $this->createStatementSection(
            'liabilities',
            'Liabilities'
        );

        $currentLiabilities = $this->createStatementSection(
            'current_liabilities',
            'Current Liabilities',
            $liabilities
        );

        $equity = $this->createStatementSection(
            'equity',
            'Equity'
        );

        $paidUpCapital = $this->createStatementSection(
            'paid_up_share_capital',
            'Paid-up Share Capital',
            $equity
        );

        // Map the accounts to their respective statement sections.
        $this->mapAccount($currentAssets, $cash->id);
        $this->mapAccount($currentLiabilities, $payable->id);
        $this->mapAccount($paidUpCapital, $capital->id);

        // Create and post a balanced journal entry.
        $service = app(JournalEntryService::class);

        $entry = $service->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Balance Sheet reconciliation test',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 1200,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $payable->id,
                    'debit' => 0,
                    'credit' => 700,
                ],
                [
                    'chart_of_account_id' => $capital->id,
                    'debit' => 0,
                    'credit' => 500,
                ],
            ],
        ], $user->id);

        $service->post($entry, $user->id);

        // Verify the Trial Balance.
        $trialBalanceResponse = $this->actingAs($user)->get(
            route('accounting.trial-balance.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $trialBalanceResponse->assertOk();

        $trialBalanceResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Trial-Balance/Index')
            ->has('accounts', 3)
            ->where('accounts.0.account_code', 'TEST-REC-1101')
            ->where('accounts.0.debit_balance', 1200)
            ->where('accounts.0.credit_balance', 0)
            ->where('accounts.1.account_code', 'TEST-REC-2101')
            ->where('accounts.1.debit_balance', 0)
            ->where('accounts.1.credit_balance', 700)
            ->where('accounts.2.account_code', 'TEST-REC-3101')
            ->where('accounts.2.debit_balance', 0)
            ->where('accounts.2.credit_balance', 500)
            ->where('summary.total_debits', 1200)
            ->where('summary.total_credits', 1200)
            ->where('summary.difference', 0)
            ->where('summary.is_balanced', true)
        );

        // Verify the Balance Sheet.
        $balanceSheetResponse = $this->get(
            route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $balanceSheetResponse->assertOk();

        $balanceSheetResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Balance-Sheet/Index')
            ->has('sections', 3)
            ->has('sections.0.children.0.accounts', 1)
            ->where('sections.0.children.0.accounts.0.account_code', 'TEST-REC-1101')
            ->where('sections.0.children.0.accounts.0.balance', 1200)
            ->has('sections.1.children.0.accounts', 1)
            ->where('sections.1.children.0.accounts.0.account_code', 'TEST-REC-2101')
            ->where('sections.1.children.0.accounts.0.balance', 700)
            ->has('sections.2.children.0.accounts', 1)
            ->where('sections.2.children.0.accounts.0.account_code', 'TEST-REC-3101')
            ->where('sections.2.children.0.accounts.0.balance', 500)
            ->where('summary.total_assets', 1200)
            ->where('summary.total_liabilities', 700)
            ->where('summary.total_equity', 500)
            ->where('summary.total_liabilities_and_equity', 1200)
            ->where('summary.difference', 0)
            ->where('summary.is_balanced', true)
        );
    }

    public function test_income_statement_agrees_with_trial_balance(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            'TEST-REC-1201',
            'Reconciliation Test Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createAccount(
            'TEST-REC-4201',
            'Reconciliation Test Interest Income',
            'income',
            'credit'
        );

        $expense = $this->createAccount(
            'TEST-REC-5201',
            'Reconciliation Test Administrative Expense',
            'expense',
            'debit'
        );

        // Create Income Statement sections.
        $revenueSection = $this->createIncomeStatementSection(
            'revenue',
            'Revenue'
        );

        $expensesSection = $this->createIncomeStatementSection(
            'expenses',
            'Expenses'
        );

        $administrativeCosts = $this->createIncomeStatementSection(
            'administrative_costs',
            'Administrative Costs',
            $expensesSection
        );

        // Map the accounts to their respective sections.
        $this->mapAccount($revenueSection, $revenue->id);
        $this->mapAccount($administrativeCosts, $expense->id);

        // Create and post a balanced journal entry.
        $service = app(JournalEntryService::class);

        $entry = $service->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Income Statement reconciliation test',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 1000,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $revenue->id,
                    'debit' => 0,
                    'credit' => 1000,
                ],
                [
                    'chart_of_account_id' => $expense->id,
                    'debit' => 200,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 0,
                    'credit' => 200,
                ],
            ],
        ], $user->id);

        $service->post($entry, $user->id);

        // Verify the Trial Balance.
        $trialBalanceResponse = $this->actingAs($user)->get(
            route('accounting.trial-balance.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $trialBalanceResponse->assertOk();

        $trialBalanceResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Trial-Balance/Index')
            ->has('accounts', 3)

            // Cash: ₱800 debit balance.
            ->where('accounts.0.account_code', 'TEST-REC-1201')
            ->where('accounts.0.debit_balance', 800)
            ->where('accounts.0.credit_balance', 0)

            // Revenue: ₱1,000 credit balance.
            ->where('accounts.1.account_code', 'TEST-REC-4201')
            ->where('accounts.1.debit_balance', 0)
            ->where('accounts.1.credit_balance', 1000)

            // Expense: ₱200 debit balance.
            ->where('accounts.2.account_code', 'TEST-REC-5201')
            ->where('accounts.2.debit_balance', 200)
            ->where('accounts.2.credit_balance', 0)

            ->where('summary.total_debits', 1000)
            ->where('summary.total_credits', 1000)
            ->where('summary.difference', 0)
            ->where('summary.is_balanced', true)
        );

        // Verify the Income Statement.
        $incomeStatementResponse = $this->get(
            route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ])
        );

        $incomeStatementResponse->assertOk();

        $incomeStatementResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Income-Statement/Index')

            // Revenue account.
            ->where(
                'sections.0.accounts.0.account_code',
                'TEST-REC-4201'
            )
            ->where(
                'sections.0.accounts.0.balance',
                1000
            )

            // Administrative expense account.
            ->where(
                'sections.1.children.0.accounts.0.account_code',
                'TEST-REC-5201'
            )
            ->where(
                'sections.1.children.0.accounts.0.balance',
                200
            )

            // Income Statement totals.
            ->where('summary.total_revenue', 1000)
            ->where('summary.total_expenses', 200)
            ->where('summary.net_surplus_before_other_items', 800)
            ->where('summary.total_other_items', 0)
            ->where('summary.net_surplus', 800)
            ->where('summary.total_allocations', 240)
            ->where('summary.remaining_surplus', 560)
        );
    }

    public function test_unmapped_balance_sheet_account_is_visible_in_trial_balance_but_not_balance_sheet(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            'TEST-REC-1301',
            'Reconciliation Test Cash',
            'asset',
            'debit'
        );

        $capital = $this->createAccount(
            'TEST-REC-3301',
            'Reconciliation Test Capital',
            'equity',
            'credit'
        );

        $unmappedAsset = $this->createAccount(
            'TEST-REC-1302',
            'Reconciliation Test Unmapped Asset',
            'asset',
            'debit'
        );

        // Create the Balance Sheet hierarchy.
        $assets = $this->createStatementSection(
            'assets',
            'Assets'
        );

        $currentAssets = $this->createStatementSection(
            'current_assets',
            'Current Assets',
            $assets
        );

        $equity = $this->createStatementSection(
            'equity',
            'Equity'
        );

        $paidUpCapital = $this->createStatementSection(
            'paid_up_share_capital',
            'Paid-up Share Capital',
            $equity
        );

        // Map only Cash and Capital.
        $this->mapAccount($currentAssets, $cash->id);
        $this->mapAccount($paidUpCapital, $capital->id);

        // Post a balanced entry that includes the unmapped asset.
        $service = app(JournalEntryService::class);

        $entry = $service->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Unmapped account reconciliation test',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 1000,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $unmappedAsset->id,
                    'debit' => 500,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $capital->id,
                    'debit' => 0,
                    'credit' => 1500,
                ],
            ],
        ], $user->id);

        $service->post($entry, $user->id);

        // The unmapped account must still appear in the Trial Balance.
        $trialBalanceResponse = $this->actingAs($user)->get(
            route('accounting.trial-balance.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $trialBalanceResponse->assertOk();

        $trialBalanceResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Trial-Balance/Index')
            ->has('accounts', 3)
            ->where('accounts.1.account_code', 'TEST-REC-1302')
            ->where('accounts.1.debit_balance', 500)
            ->where('summary.total_debits', 1500)
            ->where('summary.total_credits', 1500)
            ->where('summary.is_balanced', true)
        );

        // The Balance Sheet must only include mapped accounts.
        $balanceSheetResponse = $this->get(
            route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-30',
            ])
        );

        $balanceSheetResponse->assertOk();

        $balanceSheetResponse->assertInertia(fn (Assert $page) => $page
            ->component('Accounting/Balance-Sheet/Index')
            ->where(
                'sections.0.children.0.accounts.0.account_code',
                'TEST-REC-1301'
            )
            ->where(
                'sections.1.children.0.accounts.0.account_code',
                'TEST-REC-3301'
            )
            ->where('summary.total_assets', 1000)
            ->where('summary.total_equity', 1500)
            ->where('summary.difference', -500)
            ->where('summary.is_balanced', false)
        );
    }

    private function createAccount(
        string $code,
        string $name,
        string $type,
        string $normalBalance
    ): ChartOfAccount {
        return ChartOfAccount::create([
            'account_code' => $code,
            'account_name' => $name,
            'account_type' => $type,
            'normal_balance' => $normalBalance,
            'is_posting_allowed' => true,
            'is_active' => true,
        ]);
    }

    private function createStatementSection(
        string $key,
        string $name,
        ?int $parentId = null
    ): int {
        return DB::table('financial_statement_sections')->insertGetId([
            'statement_type' => 'balance_sheet',
            'section_key' => $key,
            'name' => $name,
            'parent_id' => $parentId,
            'display_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createIncomeStatementSection(
        string $key,
        string $name,
        ?int $parentId = null
    ): int {
        return DB::table('financial_statement_sections')->insertGetId([
            'statement_type' => 'income_statement',
            'section_key' => $key,
            'name' => $name,
            'parent_id' => $parentId,
            'display_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function mapAccount(int $sectionId, int $accountId): void
    {
        DB::table('financial_statement_account_mappings')->insert([
            'section_id' => $sectionId,
            'chart_of_account_id' => $accountId,
            'display_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
