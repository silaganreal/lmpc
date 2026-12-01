<?php

namespace Database\Seeders;

use App\Models\FinancialStatementSection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FinancialStatementSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->seedBalanceSheet();
            $this->seedIncomeStatement();
        });
    }

    private function seedBalanceSheet(): void
    {
        $statement = 'balance_sheet';

        $sections = [
            [
                'key' => 'assets',
                'name' => 'ASSETS',
                'order' => 1,
                'children' => [
                    [
                        'key' => 'current_assets',
                        'name' => 'Current Assets',
                        'order' => 1,
                    ],
                    [
                        'key' => 'non_current_assets',
                        'name' => 'Non-Current Assets',
                        'order' => 2,
                    ],
                ],
            ],
            [
                'key' => 'liabilities',
                'name' => 'LIABILITIES',
                'order' => 2,
                'children' => [
                    [
                        'key' => 'current_liabilities',
                        'name' => 'Current Liabilities',
                        'order' => 1,
                    ],
                    [
                        'key' => 'non_current_liabilities',
                        'name' => 'Non-Current Liabilities',
                        'order' => 2,
                    ],
                ],
            ],
            [
                'key' => 'equity',
                'name' => 'EQUITY',
                'order' => 3,
                'children' => [
                    [
                        'key' => 'paid_up_share_capital',
                        'name' => 'Paid-up Share Capital',
                        'order' => 1,
                    ],
                    [
                        'key' => 'statutory_funds',
                        'name' => 'Statutory Funds',
                        'order' => 2,
                    ],
                ],
            ],
        ];

        $this->seedHierarchy($statement, $sections);

        FinancialStatementSection::query()
            ->where('statement_type', 'balance_sheet')
            ->where('section_key', 'other_equity')
            ->update(['is_active' => false]);
    }

    private function seedIncomeStatement(): void
    {
        $statement = 'income_statement';

        $sections = [
            [
                'key' => 'revenue',
                'name' => 'REVENUE',
                'order' => 1,
            ],
            [
                'key' => 'expenses',
                'name' => 'EXPENSES',
                'order' => 2,
                'children' => [
                    [
                        'key' => 'interest_expenses',
                        'name' => 'Interest Expenses on Members Deposit',
                        'order' => 1,
                    ],
                    [
                        'key' => 'administrative_costs',
                        'name' => 'Administrative Costs',
                        'order' => 2,
                    ],
                ],
            ],
            [
                'key' => 'net_surplus_before_other_items',
                'name' => 'NET SURPLUS BEFORE OTHER ITEMS',
                'order' => 3,
            ],
            [
                'key' => 'other_items',
                'name' => 'ADD/DEDUCT OTHER ITEMS',
                'order' => 4,
            ],
            [
                'key' => 'total_other_items',
                'name' => 'TOTAL OTHER ITEMS',
                'order' => 5,
            ],
            [
                'key' => 'net_surplus',
                'name' => 'NET SURPLUS',
                'order' => 6,
            ],
            [
                'key' => 'allocation_of_net_surplus',
                'name' => 'ALLOCATION OF NET SURPLUS',
                'order' => 7,
                'children' => [
                    [
                        'key' => 'general_reserve_fund_allocation',
                        'name' => 'General Reserve Fund (10%)',
                        'order' => 1,
                    ],
                    [
                        'key' => 'education_training_fund_allocation',
                        'name' => 'Education and Training Fund (10%)',
                        'order' => 2,
                    ],
                    [
                        'key' => 'land_building_fund_allocation',
                        'name' => 'Optional Fund - Land & Building (7%)',
                        'order' => 3,
                    ],
                    [
                        'key' => 'community_development_fund_allocation',
                        'name' => 'Community Development Fund (3%)',
                        'order' => 4,
                    ],
                ],
            ],
        ];

        $this->seedHierarchy($statement, $sections);
    }

    /**
     * @param array<int, array{
     *     key: string,
     *     name: string,
     *     order: int,
     *     children?: array<int, array{key: string, name: string, order: int}>
     * }> $sections
     */
    private function seedHierarchy(
        string $statement,
        array $sections
    ): void {
        foreach ($sections as $sectionData) {
            $section = FinancialStatementSection::updateOrCreate(
                [
                    'statement_type' => $statement,
                    'section_key' => $sectionData['key'],
                ],
                [
                    'name' => $sectionData['name'],
                    'parent_id' => null,
                    'display_order' => $sectionData['order'],
                    'is_active' => true,
                ]
            );

            foreach ($sectionData['children'] ?? [] as $childData) {
                FinancialStatementSection::updateOrCreate(
                    [
                        'statement_type' => $statement,
                        'section_key' => $childData['key'],
                    ],
                    [
                        'name' => $childData['name'],
                        'parent_id' => $section->id,
                        'display_order' => $childData['order'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
