<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\FinancialStatementAccountMapping;
use App\Models\FinancialStatementSection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FinancialStatementAccountMappingSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->mapBalanceSheetAccounts();
            $this->mapIncomeStatementAccounts();
        });
    }

    private function mapBalanceSheetAccounts(): void
    {
        $mappings = [
            'current_assets' => [
                'Cash',
                'Cash in Bank',
                'Cash in Bank II',
                'Loans Receivable - Current',
                'Loans Receivable - Past Due',
                'Other Funds and Deposits',
                'Allowance for Probable Losses',
                'Trade Receivables',
                'Other Receivables - Officer',
                'Unused Office Supplies',
                'Inventory - Load',
            ],

            'non_current_assets' => [
                'Office Equipment',
                'Accumulated Depreciation - Office Equipment',
            ],

            'current_liabilities' => [
                'Members Deposits',
                'Notarial Payable',
                'Accrued Expense Payable - General Assembly',
                'Accrued Expense Payable - Professional Fee',
                'Accrued Interest Expense Payable - Members Deposit',
                'Accrued Expense Payable - Officers/Members Benefits',
                'Insurance Premium Payable',
                'Accounts Payable',
                'SSS/Pag-IBIG/PhilHealth Premium Payable',
                // 'Retirement Fund Payable',
                // 'Mutual Aid Fund Payable',
                'Interest on Share Capital and Patronage Refund',
            ],

            'non_current_liabilities' => [
                'Retirement Fund Payable',
                'Mutual Aid Fund Payable',
            ],

            'paid_up_share_capital' => [
                'Paid Up Share Capital',
            ],

            'statutory_funds' => [
                'General Reserve Fund',
                'Cooperative Education and Training Fund',
                'Optional Fund - Community Development (3%)',
                'Optional Fund - Land and Building (7%)',
            ],

            // 'other_equity' => [
            //     'Interest on Share Capital and Patronage Refund',
            // ],
        ];

        $this->createMappings('balance_sheet', $mappings);
    }

    private function mapIncomeStatementAccounts(): void
    {
        $mappings = [
            'revenue' => [
                'INTEREST INCOME FROM LOANS',
                'SERVICE FEE',
                'FINES/PENALTIES',
                'MEMBERSHIP FEE',
                'MISC. INCOME',
                'SALES(LOAD)',
            ],

            'interest_expenses' => [
                'INTEREST EXPENSE ON MEMBERS DEPOSIT',
            ],

            'administrative_costs' => [
                'SALARIES &WAGES',
                'OVERTIME',
                'EMPLOYEES BENEFIT (MEAL & LOAD ALLOWANCE/BONUS)',
                'MEMBERS BENEFITS',
                'OFFICERS BENEFIT/MEMBERS BENEFIT',
                'EMPLOYEES BENEFITS (SSS/PAG.IBIG/PHILHEALTH)-CONTRIBUTION',
                'MUTUAL AID BENEFITS',
                'RETIREMENT BENEFITS',
                'OFFICE SUPPLIES',
                'TAXES & LICENSES',
                'TRAVEL & TRANSPORTATION',
                'GENERAL ASSEMBLY EXPENSE',
                'MEETING & CONFERENCES',
                'RERESENTATION EXPENSE',
                'PROFESSIONAL FEE EXPENSE',
                'AFFILIATION FEE',
                'REPAIR & MAINTENANCE',
                'PROVISION FOR LOAN LOSS',
                'DEPRECIATION EXPENSE (Office Equipment)',
                'COMMUNICATION EXPENSE',
                'MISCELLANEOUS EXPENSE',
                'PURCHASES(LOAD)',
            ],
        ];

        $this->createMappings('income_statement', $mappings);
    }

    /**
     * @param  array<string, array<int, string>>  $mappings
     */
    private function createMappings(
        string $statementType,
        array $mappings
    ): void {
        foreach ($mappings as $sectionKey => $accountNames) {
            $section = FinancialStatementSection::query()
                ->where('statement_type', $statementType)
                ->where('section_key', $sectionKey)
                ->where('is_active', true)
                ->firstOrFail();

            foreach ($accountNames as $index => $accountName) {
                $account = ChartOfAccount::query()
                    ->where('account_name', $accountName)
                    ->where('is_active', true)
                    ->where('is_posting_allowed', true)
                    ->sole();

                // Preserve any existing mapping within this statement.
                $existingMapping = FinancialStatementAccountMapping::query()
                    ->where('chart_of_account_id', $account->id)
                    ->whereHas('section', function ($query) use ($statementType) {
                        $query->where('statement_type', $statementType);
                    })
                    ->exists();

                if ($existingMapping) {
                    continue;
                }

                FinancialStatementAccountMapping::create([
                    'section_id' => $section->id,
                    'chart_of_account_id' => $account->id,
                    'display_order' => $index + 1,
                ]);
            }
        }
    }
}
