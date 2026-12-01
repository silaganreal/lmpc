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

class BalanceSheetTest extends TestCase
{
    use RefreshDatabase;

    private FinancialStatementSection $assets;

    private FinancialStatementSection $currentAssets;

    private FinancialStatementSection $liabilities;

    private FinancialStatementSection $currentLiabilities;

    private FinancialStatementSection $equity;

    private FinancialStatementSection $paidUpCapital;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assets = $this->createSection(
            'assets',
            'ASSETS'
        );

        $this->currentAssets = $this->createSection(
            'current_assets',
            'Current Assets',
            $this->assets->id
        );

        $this->liabilities = $this->createSection(
            'liabilities',
            'LIABILITIES'
        );

        $this->currentLiabilities = $this->createSection(
            'current_liabilities',
            'Current Liabilities',
            $this->liabilities->id
        );

        $this->equity = $this->createSection(
            'equity',
            'EQUITY'
        );

        $this->paidUpCapital = $this->createSection(
            'paid_up_share_capital',
            'Paid-up Share Capital',
            $this->equity->id
        );
    }

    public function test_balance_sheet_calculates_assets_liabilities_and_equity(): void
    {
        $user = User::factory()->create();

        $cash = $this->createMappedAccount(
            '1000',
            'Cash',
            'asset',
            'debit',
            $this->currentAssets
        );

        $payable = $this->createMappedAccount(
            '2000',
            'Accounts Payable',
            'liability',
            'credit',
            $this->currentLiabilities
        );

        $capital = $this->createMappedAccount(
            '3000',
            'Paid Up Share Capital',
            'equity',
            'credit',
            $this->paidUpCapital
        );

        $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 15000, 'credit' => 0],
            ['account' => $payable, 'debit' => 0, 'credit' => 5000],
            ['account' => $capital, 'debit' => 0, 'credit' => 10000],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-03',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Balance-Sheet/Index')
                ->where('summary.total_assets', 15000)
                ->where('summary.total_liabilities', 5000)
                ->where('summary.total_equity', 10000)
                ->where('summary.total_liabilities_and_equity', 15000)
                ->where('summary.difference', 0)
                ->where('summary.is_balanced', true)
                ->where('filters.as_of_date', '2026-11-03')
            );
    }

    public function test_contra_asset_accounts_reduce_total_assets(): void
    {
        $user = User::factory()->create();

        $cash = $this->createMappedAccount(
            '1000',
            'Cash',
            'asset',
            'debit',
            $this->currentAssets
        );

        $allowance = $this->createMappedAccount(
            '1090',
            'Allowance for Probable Losses',
            'asset',
            'credit',
            $this->currentAssets
        );

        $capital = $this->createMappedAccount(
            '3000',
            'Paid Up Share Capital',
            'equity',
            'credit',
            $this->paidUpCapital
        );

        $this->createPostedEntry($user->id, '2026-11-01', [
            [
                'account' => $cash,
                'debit' => 100000,
                'credit' => 0,
            ],
            [
                'account' => $allowance,
                'debit' => 0,
                'credit' => 10000,
            ],
            [
                'account' => $capital,
                'debit' => 0,
                'credit' => 90000,
            ],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-03',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_assets', 90000)
                ->where('summary.total_equity', 90000)
            );
    }

    public function test_transactions_after_the_as_of_date_are_excluded(): void
    {
        $user = User::factory()->create();

        $cash = $this->createMappedAccount(
            '1000',
            'Cash',
            'asset',
            'debit',
            $this->currentAssets
        );

        $capital = $this->createMappedAccount(
            '3000',
            'Paid Up Share Capital',
            'equity',
            'credit',
            $this->paidUpCapital
        );

        $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 1000, 'credit' => 0],
            ['account' => $capital, 'debit' => 0, 'credit' => 1000],
        ]);

        $this->createPostedEntry($user->id, '2026-11-04', [
            ['account' => $cash, 'debit' => 500, 'credit' => 0],
            ['account' => $capital, 'debit' => 0, 'credit' => 500],
        ]);

        $this->actingAs($user)
            ->get(route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-03',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_assets', 1000)
                ->where('summary.total_equity', 1000)
            );
    }

    public function test_draft_journal_entries_are_excluded(): void
    {
        $user = User::factory()->create();

        $cash = $this->createMappedAccount(
            '1000',
            'Cash',
            'asset',
            'debit',
            $this->currentAssets
        );

        $capital = $this->createMappedAccount(
            '3000',
            'Paid Up Share Capital',
            'equity',
            'credit',
            $this->paidUpCapital
        );

        app(JournalEntryService::class)->createDraft([
            'entry_date' => '2026-11-01',
            'description' => 'Unposted transaction',
            'lines' => [
                [
                    'chart_of_account_id' => $cash->id,
                    'debit' => 5000,
                    'credit' => 0,
                ],
                [
                    'chart_of_account_id' => $capital->id,
                    'debit' => 0,
                    'credit' => 5000,
                ],
            ],
        ], $user->id);

        $this->actingAs($user)
            ->get(route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-03',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_assets', 0)
                ->where('summary.total_equity', 0)
                ->where('summary.is_balanced', true)
            );
    }

    public function test_original_and_reversal_entries_cancel_each_other(): void
    {
        $user = User::factory()->create();

        $cash = $this->createMappedAccount(
            '1000',
            'Cash',
            'asset',
            'debit',
            $this->currentAssets
        );

        $capital = $this->createMappedAccount(
            '3000',
            'Paid Up Share Capital',
            'equity',
            'credit',
            $this->paidUpCapital
        );

        $original = $this->createPostedEntry($user->id, '2026-11-01', [
            ['account' => $cash, 'debit' => 1500, 'credit' => 0],
            ['account' => $capital, 'debit' => 0, 'credit' => 1500],
        ]);

        app(JournalEntryService::class)->reverse(
            $original,
            $user->id,
            '2026-11-02',
            'Test reversal'
        );

        $this->actingAs($user)
            ->get(route('accounting.balance-sheet.index', [
                'as_of_date' => '2026-11-02',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_assets', 0)
                ->where('summary.total_equity', 0)
                ->where('summary.is_balanced', true)
            );
    }

    public function test_unauthenticated_users_cannot_view_balance_sheet(): void
    {
        $this->get(route('accounting.balance-sheet.index'))
            ->assertRedirect(route('login'));
    }

    private function createSection(
        string $key,
        string $name,
        ?int $parentId = null
    ): FinancialStatementSection {
        return FinancialStatementSection::create([
            'statement_type' => 'balance_sheet',
            'section_key' => $key,
            'name' => $name,
            'parent_id' => $parentId,
            'display_order' => 1,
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
        $account = ChartOfAccount::create([
            'account_code' => $code,
            'account_name' => $name,
            'account_type' => $type,
            'normal_balance' => $normalBalance,
            'is_posting_allowed' => true,
            'is_active' => true,
        ]);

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
            'description' => 'Balance sheet test transaction',
            'lines' => $entryLines,
        ], $userId);

        return $service->post($entry, $userId);
    }
}
