<?php

namespace Tests\Feature\Accounting;

use App\Models\ChartOfAccount;
use App\Models\FinancialStatementAccountMapping;
use App\Models\FinancialStatementSection;
use App\Models\User;
use App\Services\Accounting\JournalEntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IncomeStatementTest extends TestCase
{
    use RefreshDatabase;

    private FinancialStatementSection $revenue;

    private FinancialStatementSection $expenses;

    private FinancialStatementSection $interestExpenses;

    private FinancialStatementSection $administrativeCosts;

    private FinancialStatementSection $otherItems;

    private FinancialStatementSection $allocation;

    private FinancialStatementSection $generalReserve;

    private FinancialStatementSection $educationFund;

    private FinancialStatementSection $landBuildingFund;

    private FinancialStatementSection $communityDevelopmentFund;

    protected function setUp(): void
    {
        parent::setUp();

        $this->revenue = $this->createSection(
            'revenue',
            'REVENUE'
        );

        $this->expenses = $this->createSection(
            'expenses',
            'EXPENSES'
        );

        $this->interestExpenses = $this->createSection(
            'interest_expenses',
            'Interest Expenses on Members Deposit',
            $this->expenses->id
        );

        $this->administrativeCosts = $this->createSection(
            'administrative_costs',
            'Administrative Costs',
            $this->expenses->id
        );

        $this->createSection(
            'net_surplus_before_other_items',
            'NET SURPLUS BEFORE OTHER ITEMS'
        );

        $this->otherItems = $this->createSection(
            'other_items',
            'ADD/DEDUCT OTHER ITEMS'
        );

        $this->createSection(
            'total_other_items',
            'TOTAL OTHER ITEMS'
        );

        $this->createSection(
            'net_surplus',
            'NET SURPLUS'
        );

        $this->allocation = $this->createSection(
            'allocation_of_net_surplus',
            'ALLOCATION OF NET SURPLUS'
        );

        $this->generalReserve = $this->createSection(
            'general_reserve_fund_allocation',
            'General Reserve Fund (10%)',
            $this->allocation->id
        );

        $this->educationFund = $this->createSection(
            'education_training_fund_allocation',
            'Education and Training Fund (10%)',
            $this->allocation->id
        );

        $this->landBuildingFund = $this->createSection(
            'land_building_fund_allocation',
            'Optional Fund - Land & Building (7%)',
            $this->allocation->id
        );

        $this->communityDevelopmentFund = $this->createSection(
            'community_development_fund_allocation',
            'Community Development Fund (3%)',
            $this->allocation->id
        );
    }

    public function test_income_statement_calculates_revenue_expenses_and_net_surplus(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createMappedAccount(
            '4000',
            'Interest Income',
            'income',
            'credit',
            $this->revenue
        );

        $expense = $this->createMappedAccount(
            '5000',
            'Interest Expense on Members Deposit',
            'expense',
            'debit',
            $this->interestExpenses
        );

        $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 1000, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 1000],
        ]);

        $this->createPostedEntry($user->id, '2026-11-02', [
            ['account' => $expense, 'debit' => 200, 'credit' => 0],
            ['account' => $cash, 'debit' => 0, 'credit' => 200],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Income-Statement/Index')
                ->where('summary.total_revenue', 1000)
                ->where('summary.total_expenses', 200)
                ->where('summary.net_surplus_before_other_items', 800)
                ->where('summary.total_other_items', 0)
                ->where('summary.net_surplus', 800)
                ->where('summary.total_allocations', 240)
                ->where('summary.remaining_surplus', 560)
                ->where('filters.from_date', '2026-11-01')
                ->where('filters.to_date', '2026-11-30')
            );
    }

    public function test_income_statement_calculates_other_item_expenses(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createMappedAccount(
            '4000',
            'Interest Income',
            'income',
            'credit',
            $this->revenue
        );

        $expense = $this->createMappedAccount(
            '5000',
            'Administrative Expense',
            'expense',
            'debit',
            $this->administrativeCosts
        );

        $otherExpense = $this->createMappedAccount(
            '5020',
            'Other Expense',
            'expense',
            'debit',
            $this->otherItems
        );

        $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 1000, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 1000],
        ]);

        $this->createPostedEntry($user->id, '2026-11-02', [
            ['account' => $expense, 'debit' => 200, 'credit' => 0],
            ['account' => $cash, 'debit' => 0, 'credit' => 200],
        ]);

        $this->createPostedEntry($user->id, '2026-11-03', [
            ['account' => $otherExpense, 'debit' => 50, 'credit' => 0],
            ['account' => $cash, 'debit' => 0, 'credit' => 50],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 1000)
                ->where('summary.total_expenses', 200)
                ->where('summary.net_surplus_before_other_items', 800)
                ->where('summary.total_other_items', -50)
                ->where('summary.net_surplus', 750)
                ->where('summary.total_allocations', 225)
                ->where('summary.remaining_surplus', 525)
            );
    }

    public function test_transactions_outside_the_selected_period_are_excluded(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createMappedAccount(
            '4000',
            'Interest Income',
            'income',
            'credit',
            $this->revenue
        );

        $this->createPostedEntry($user->id, '2026-10-31', [
            ['account' => $cash, 'debit' => 500, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 500],
        ]);

        $this->createPostedEntry($user->id, '2026-11-15', [
            ['account' => $cash, 'debit' => 1000, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 1000],
        ]);

        $this->createPostedEntry($user->id, '2026-12-01', [
            ['account' => $cash, 'debit' => 300, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 300],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 1000)
                ->where('summary.total_expenses', 0)
                ->where('summary.net_surplus', 1000)
            );
    }

    public function test_draft_journal_entries_are_excluded(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createMappedAccount(
            '4000',
            'Interest Income',
            'income',
            'credit',
            $this->revenue
        );

        app(JournalEntryService::class)->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Unposted income transaction',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 5000,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $revenue->id,
                    'debit' => 0,
                    'credit' => 5000,
                ],
            ],
        ], $user->id);

        $this->actingAs($user)
            ->get(route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 0)
                ->where('summary.total_expenses', 0)
                ->where('summary.net_surplus', 0)
            );
    }

    public function test_original_and_reversal_entries_cancel_each_other(): void
    {
        $user = User::factory()->create();

        $cash = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            'debit'
        );

        $revenue = $this->createMappedAccount(
            '4000',
            'Interest Income',
            'income',
            'credit',
            $this->revenue
        );

        $original = $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 1500, 'credit' => 0],
            ['account' => $revenue, 'debit' => 0, 'credit' => 1500],
        ]);

        app(JournalEntryService::class)->reverse(
            $original,
            $user->id,
            '2026-11-02',
            'Test reversal'
        );

        $this->actingAs($user)
            ->get(route('accounting.income-statement.index', [
                'from_date' => '2026-11-01',
                'to_date' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 0)
                ->where('summary.total_expenses', 0)
                ->where('summary.net_surplus', 0)
            );
    }

    public function test_unauthenticated_users_cannot_view_income_statement(): void
    {
        $this->get(route('accounting.income-statement.index'))
            ->assertRedirect(route('login'));
    }

    private function createSection(
        string $key,
        string $name,
        ?int $parentId = null
    ): FinancialStatementSection {
        return FinancialStatementSection::create([
            'statement_type' => 'income_statement',
            'section_key' => $key,
            'name' => $name,
            'parent_id' => $parentId,
            'display_order' => 1,
            'is_active' => true,
        ]);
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

    private function createMappedAccount(
        string $code,
        string $name,
        string $type,
        string $normalBalance,
        FinancialStatementSection $section
    ): ChartOfAccount {
        $account = $this->createAccount(
            $code,
            $name,
            $type,
            $normalBalance
        );

        FinancialStatementAccountMapping::create([
            'section_id' => $section->id,
            'chart_of_account_id' => $account->id,
            'display_order' => 1,
        ]);

        return $account;
    }

    /**
     * @param array<int, array{
     *     account: ChartOfAccount,
     *     debit: int|float,
     *     credit: int|float
     * }> $lines
     */
    private function createPostedEntry(
        int $userId,
        string $date,
        array $lines
    ) {
        $entryLines = array_map(
            fn (array $line) => [
                'chart_of_account_id' => $line['account']->id,
                'debit' => $line['debit'],
                'credit' => $line['credit'],
            ],
            $lines
        );

        $service = app(JournalEntryService::class);

        $entry = $service->createDraft([
            'entry_date' => $date,
            'description' => 'Income statement test transaction',
            'lines' => $entryLines,
        ], $userId);

        return $service->post($entry, $userId);
    }
}
