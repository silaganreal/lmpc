<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\FinancialStatementAccountMapping;
use App\Models\FinancialStatementSection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FinancialStatementMappingController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'statement_type' => [
                'nullable',
                'in:balance_sheet,income_statement',
            ],
        ]);

        $statementType = $validated['statement_type'] ?? 'balance_sheet';

        $sections = FinancialStatementSection::query()
            ->where('statement_type', $statementType)
            ->where('is_active', true)
            ->with([
                'children' => function ($query) {
                    $query->where('is_active', true)
                        ->orderBy('display_order');
                },
                'accountMappings' => function ($query) {
                    $query->orderBy('display_order')
                        ->with([
                            'chartOfAccount:id,account_code,account_name,account_type,normal_balance,is_active,is_posting_allowed',
                        ]);
                },
                'children.accountMappings' => function ($query) {
                    $query->orderBy('display_order')
                        ->with([
                            'chartOfAccount:id,account_code,account_name,account_type,normal_balance,is_active,is_posting_allowed',
                        ]);
                },
            ])
            ->whereNull('parent_id')
            ->orderBy('display_order')
            ->get();

        $allowedAccountTypes = $statementType === 'balance_sheet'
            ? ['asset', 'liability', 'equity']
            : ['income', 'expense'];

        $unmappedAccounts = ChartOfAccount::query()
            ->where('is_active', true)
            ->where('is_posting_allowed', true)
            ->whereIn('account_type', $allowedAccountTypes)
            ->whereDoesntHave(
                'financialStatementMappings',
                function ($query) use ($statementType) {
                    $query->whereHas('section', function ($sectionQuery) use ($statementType) {
                        $sectionQuery->where('statement_type', $statementType);
                    });
                }
            )
            ->orderBy('account_code')
            ->get([
                'id',
                'account_code',
                'account_name',
                'account_type',
                'normal_balance',
            ]);

        return Inertia::render(
            'Accounting/Financial-Statement-Mapping/Index',
            [
                'sections' => $sections,
                'unmappedAccounts' => $unmappedAccounts,
                'filters' => [
                    'statement_type' => $statementType,
                ],
            ]
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'section_id' => ['required', 'integer', 'exists:financial_statement_sections,id'],
            'chart_of_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
        ]);

        DB::transaction(function () use ($validated) {
            $section = FinancialStatementSection::query()
                ->whereKey($validated['section_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $account = ChartOfAccount::query()
                ->whereKey($validated['chart_of_account_id'])
                ->where('is_active', true)
                ->where('is_posting_allowed', true)
                ->firstOrFail();

            $this->validateMappingCompatibility($section, $account);

            $existingMapping = FinancialStatementAccountMapping::query()
                ->where('chart_of_account_id', $account->id)
                ->whereHas('section', function ($query) use ($section) {
                    $query->where('statement_type', $section->statement_type);
                })
                ->lockForUpdate()
                ->first();

            if ($existingMapping) {
                $existingMapping->update([
                    'section_id' => $section->id,
                    'display_order' => FinancialStatementAccountMapping::query()
                        ->where('section_id', $section->id)
                        ->count() + 1,
                ]);

                return;
            }

            FinancialStatementAccountMapping::create([
                'section_id' => $section->id,
                'chart_of_account_id' => $account->id,
                'display_order' => FinancialStatementAccountMapping::query()
                    ->where('section_id', $section->id)
                    ->count() + 1,
            ]);
        });

        return back()->with('success', 'Account mapping saved successfully.');
    }

    public function update(Request $request, FinancialStatementAccountMapping $mapping): RedirectResponse
    {
        $validated = $request->validate([
            'section_id' => ['required', 'integer', 'exists:financial_statement_sections,id'],
        ]);

        DB::transaction(function () use ($validated, $mapping) {
            $mapping = FinancialStatementAccountMapping::query()
                ->lockForUpdate()
                ->findOrFail($mapping->id);

            $section = FinancialStatementSection::query()
                ->whereKey($validated['section_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $account = ChartOfAccount::query()
                ->whereKey($mapping->chart_of_account_id)
                ->firstOrFail();

            $this->validateMappingCompatibility($section, $account);

            $alreadyMapped = FinancialStatementAccountMapping::query()
                ->where('chart_of_account_id', $account->id)
                ->where('id', '!=', $mapping->id)
                ->whereHas('section', function ($query) use ($section) {
                    $query->where('statement_type', $section->statement_type);
                })
                ->exists();

            if ($alreadyMapped) {
                throw ValidationException::withMessages([
                    'section_id' => 'This account is already mapped in this financial statement.',
                ]);
            }

            $mapping->update([
                'section_id' => $section->id,
                'display_order' => FinancialStatementAccountMapping::query()
                    ->where('section_id', $section->id)
                    ->count() + 1,
            ]);
        });

        return back()->with('success', 'Account mapping updated successfully.');
    }

    public function destroy(FinancialStatementAccountMapping $mapping): RedirectResponse
    {
        $mapping->delete();

        return back()->with('success', 'Account mapping removed successfully.');
    }

    private function validateMappingCompatibility(
        FinancialStatementSection $section,
        ChartOfAccount $account
    ): void {
        if (! $section->allows_account_mapping) {
            throw ValidationException::withMessages([
                'section_id' => 'This section does not accept account mappings.',
            ]);
        }

        if (
            ! $account->is_active ||
            ! $account->is_posting_allowed
        ) {
            throw ValidationException::withMessages([
                'chart_of_account_id' => 'Only active, posting-allowed accounts can be mapped.',
            ]);
        }

        $rootSection = $section;

        while ($rootSection->parent_id !== null) {
            $rootSection = FinancialStatementSection::query()
                ->findOrFail($rootSection->parent_id);
        }

        $allowedTypes = match ($rootSection->section_key) {
            'assets' => ['asset'],
            'liabilities' => ['liability'],
            'equity' => ['equity'],
            'revenue' => ['income'],
            'expenses' => ['expense'],
            default => [],
        };

        if (! in_array($account->account_type, $allowedTypes, true)) {
            throw ValidationException::withMessages([
                'chart_of_account_id' => 'This account type is not compatible with the selected section.',
            ]);
        }
    }
}
