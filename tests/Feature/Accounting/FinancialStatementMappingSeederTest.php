<?php

namespace Tests\Feature\Accounting;

use App\Models\ChartOfAccount;
use App\Models\FinancialStatementAccountMapping;
use App\Models\FinancialStatementSection;
use Database\Seeders\ChartOfAccountSeeder;
use Database\Seeders\FinancialStatementAccountMappingSeeder;
use Database\Seeders\FinancialStatementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialStatementMappingSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_preserves_existing_manual_mappings(): void
    {
        // Prepare the required chart of accounts and statement sections.
        $this->seed([
            ChartOfAccountSeeder::class,
            FinancialStatementSeeder::class,
        ]);

        $section = FinancialStatementSection::query()
            ->where('statement_type', 'balance_sheet')
            ->where('section_key', 'current_assets')
            ->firstOrFail();

        // Create an account that is not included in the mapping seeder.
        $manualAccount = ChartOfAccount::create([
            'account_code' => 'TEST-MANUAL',
            'account_name' => 'Manual Test Account',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'is_posting_allowed' => true,
            'is_active' => true,
        ]);

        // Create a manual mapping.
        $manualMapping = FinancialStatementAccountMapping::create([
            'section_id' => $section->id,
            'chart_of_account_id' => $manualAccount->id,
            'display_order' => 50,
        ]);

        // Run the mapping seeder.
        $this->seed(FinancialStatementAccountMappingSeeder::class);

        // Verify that the manual mapping was preserved.
        $this->assertDatabaseHas('financial_statement_account_mappings', [
            'id' => $manualMapping->id,
            'section_id' => $section->id,
            'chart_of_account_id' => $manualAccount->id,
            'display_order' => 50,
        ]);
    }

    public function test_seeder_does_not_move_an_existing_account_mapping(): void
    {
        $this->seed([
            ChartOfAccountSeeder::class,
            FinancialStatementSeeder::class,
        ]);

        $currentAssets = FinancialStatementSection::query()
            ->where('statement_type', 'balance_sheet')
            ->where('section_key', 'current_assets')
            ->firstOrFail();

        $officeEquipment = ChartOfAccount::query()
            ->where('account_name', 'Office Equipment')
            ->firstOrFail();

        // Manually move Office Equipment to Current Assets.
        $mapping = FinancialStatementAccountMapping::create([
            'section_id' => $currentAssets->id,
            'chart_of_account_id' => $officeEquipment->id,
            'display_order' => 50,
        ]);

        $this->seed(FinancialStatementAccountMappingSeeder::class);

        // The seeder must not move it back to Non-Current Assets.
        $this->assertDatabaseHas('financial_statement_account_mappings', [
            'id' => $mapping->id,
            'section_id' => $currentAssets->id,
            'chart_of_account_id' => $officeEquipment->id,
            'display_order' => 50,
        ]);

        // There must still be exactly one mapping for this account
        // within the Balance Sheet.
        $this->assertSame(
            1,
            FinancialStatementAccountMapping::query()
                ->where('chart_of_account_id', $officeEquipment->id)
                ->whereHas('section', function ($query) {
                    $query->where('statement_type', 'balance_sheet');
                })
                ->count()
        );
    }
}
