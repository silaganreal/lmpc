<?php

namespace Tests\Feature\Accounting;

use App\Models\ChartOfAccount;
use App\Models\FinancialStatementAccountMapping;
use App\Models\FinancialStatementSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialStatementMappingTest extends TestCase
{
    use RefreshDatabase;

    private FinancialStatementSection $assets;

    private FinancialStatementSection $currentAssets;

    private FinancialStatementSection $nonCurrentAssets;

    private FinancialStatementSection $liabilities;

    private FinancialStatementSection $currentLiabilities;

    private FinancialStatementSection $revenue;

    private FinancialStatementSection $expenses;

    private FinancialStatementSection $administrativeCosts;

    private FinancialStatementSection $calculatedSection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assets = $this->createSection(
            'balance_sheet',
            'assets',
            'ASSETS',
            allowsMapping: false
        );

        $this->currentAssets = $this->createSection(
            'balance_sheet',
            'current_assets',
            'Current Assets',
            $this->assets->id
        );

        $this->nonCurrentAssets = $this->createSection(
            'balance_sheet',
            'non_current_assets',
            'Non-Current Assets',
            $this->assets->id
        );

        $this->liabilities = $this->createSection(
            'balance_sheet',
            'liabilities',
            'LIABILITIES',
            allowsMapping: false
        );

        $this->currentLiabilities = $this->createSection(
            'balance_sheet',
            'current_liabilities',
            'Current Liabilities',
            $this->liabilities->id
        );

        $this->revenue = $this->createSection(
            'income_statement',
            'revenue',
            'REVENUE'
        );

        $this->expenses = $this->createSection(
            'income_statement',
            'expenses',
            'EXPENSES',
            allowsMapping: false
        );

        $this->administrativeCosts = $this->createSection(
            'income_statement',
            'administrative_costs',
            'Administrative Costs',
            $this->expenses->id
        );

        $this->calculatedSection = $this->createSection(
            'income_statement',
            'net_surplus',
            'NET SURPLUS',
            allowsMapping: false
        );
    }

    public function test_mapping_page_displays_sections_and_unmapped_accounts(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1000',
            'Cash',
            'asset'
        );

        $this->actingAs($user)
            ->get(route('accounting.financial-statement-mapping.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Financial-Statement-Mapping/Index')
                ->where('filters.statement_type', 'balance_sheet')
                ->has('sections')
                ->has('unmappedAccounts', 1)
                ->where('unmappedAccounts.0.account_code', '1000')
            );
    }

    public function test_unauthenticated_users_cannot_view_mapping_page(): void
    {
        $this->get(route('accounting.financial-statement-mapping.index'))
            ->assertRedirect(route('login'));
    }

    public function test_user_can_create_account_mapping(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1000',
            'Cash',
            'asset'
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->currentAssets->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('financial_statement_account_mappings', [
            'section_id' => $this->currentAssets->id,
            'chart_of_account_id' => $account->id,
        ]);
    }

    public function test_existing_mapping_is_moved_instead_of_duplicated(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1010',
            'Office Equipment',
            'asset'
        );

        $mapping = $this->createMapping(
            $account,
            $this->currentAssets
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->nonCurrentAssets->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('financial_statement_account_mappings', [
            'id' => $mapping->id,
            'section_id' => $this->nonCurrentAssets->id,
            'chart_of_account_id' => $account->id,
        ]);

        $this->assertDatabaseCount('financial_statement_account_mappings', 1);
    }

    public function test_user_can_update_existing_mapping(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1010',
            'Office Equipment',
            'asset'
        );

        $mapping = $this->createMapping(
            $account,
            $this->currentAssets
        );

        $this->actingAs($user)
            ->patch(
                route('accounting.financial-statement-mapping.update', $mapping),
                [
                    'section_id' => $this->nonCurrentAssets->id,
                ]
            )
            ->assertRedirect();

        $this->assertDatabaseHas('financial_statement_account_mappings', [
            'id' => $mapping->id,
            'section_id' => $this->nonCurrentAssets->id,
        ]);
    }

    public function test_user_can_remove_mapping_without_deleting_account(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1000',
            'Cash',
            'asset'
        );

        $mapping = $this->createMapping(
            $account,
            $this->currentAssets
        );

        $this->actingAs($user)
            ->delete(
                route('accounting.financial-statement-mapping.destroy', $mapping)
            )
            ->assertRedirect();

        $this->assertDatabaseMissing('financial_statement_account_mappings', [
            'id' => $mapping->id,
        ]);

        $this->assertDatabaseHas('chart_of_accounts', [
            'id' => $account->id,
            'account_code' => '1000',
        ]);
    }

    public function test_inactive_accounts_cannot_be_mapped(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            isActive: false
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->currentAssets->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('financial_statement_account_mappings', [
            'chart_of_account_id' => $account->id,
        ]);
    }

    public function test_non_posting_accounts_cannot_be_mapped(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '1000',
            'Cash',
            'asset',
            isPostingAllowed: false
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->currentAssets->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('financial_statement_account_mappings', [
            'chart_of_account_id' => $account->id,
        ]);
    }

    public function test_incompatible_account_types_cannot_be_mapped(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '4000',
            'Interest Income',
            'income'
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->currentAssets->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertSessionHasErrors('chart_of_account_id');

        $this->assertDatabaseMissing('financial_statement_account_mappings', [
            'chart_of_account_id' => $account->id,
        ]);
    }

    public function test_sections_that_do_not_accept_mappings_reject_accounts(): void
    {
        $user = User::factory()->create();

        $account = $this->createAccount(
            '4000',
            'Interest Income',
            'income'
        );

        $this->actingAs($user)
            ->post(route('accounting.financial-statement-mapping.store'), [
                'section_id' => $this->calculatedSection->id,
                'chart_of_account_id' => $account->id,
            ])
            ->assertSessionHasErrors('section_id');

        $this->assertDatabaseMissing('financial_statement_account_mappings', [
            'chart_of_account_id' => $account->id,
        ]);
    }

    private function createSection(
        string $statementType,
        string $key,
        string $name,
        ?int $parentId = null,
        bool $allowsMapping = true
    ): FinancialStatementSection {
        return FinancialStatementSection::create([
            'statement_type' => $statementType,
            'section_key' => $key,
            'name' => $name,
            'parent_id' => $parentId,
            'display_order' => 1,
            'is_active' => true,
            'allows_account_mapping' => $allowsMapping,
        ]);
    }

    private function createAccount(
        string $code,
        string $name,
        string $type,
        bool $isActive = true,
        bool $isPostingAllowed = true
    ): ChartOfAccount {
        return ChartOfAccount::create([
            'account_code' => $code,
            'account_name' => $name,
            'account_type' => $type,
            'normal_balance' => in_array($type, ['asset', 'expense'], true)
                ? 'debit'
                : 'credit',
            'is_posting_allowed' => $isPostingAllowed,
            'is_active' => $isActive,
        ]);
    }

    private function createMapping(
        ChartOfAccount $account,
        FinancialStatementSection $section
    ): FinancialStatementAccountMapping {
        return FinancialStatementAccountMapping::create([
            'section_id' => $section->id,
            'chart_of_account_id' => $account->id,
            'display_order' => 1,
        ]);
    }
}
