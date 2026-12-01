<?php

namespace Tests\Unit;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Services\Financial\LoanAmortizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanAmortizationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_installment_reconciles_principal_exactly(): void
    {
        $member = Member::create([
            'member_no' => 'M-TEST-0001',
            'first_name' => 'Test',
            'last_name' => 'Member',
            'membership_type' => 'regular',
            'status' => 'active',
        ]);

        $loanProduct = LoanProduct::create([
            'code' => 'TEST_LOAN',
            'name' => 'Test Loan',
            'interest_rate_monthly' => 1.50,
            'maximum_amount' => 100_000,
            'maximum_term_months' => 12,
            'term_type' => 'monthly',
            'is_active' => true,
        ]);

        $loan = Loan::create([
            'member_id' => $member->id,
            'loan_product_id' => $loanProduct->id,
            'loan_no' => 'LN-TEST-00001',
            'application_date' => '2026-10-06',
            'release_date' => '2026-10-06',
            'principal_amount' => 1_000.00,
            'interest_rate_monthly' => 1.50,
            'term_months' => 12,
            'monthly_amortization' => 98.33,
            'outstanding_principal' => 1_000.00,
            'outstanding_interest' => 180.00,
            'outstanding_penalty' => 0.00,
            'service_fee' => 20.00,
            'cbu_retention' => 30.00,
            'insurance_premium' => 0.00,
            'notarial_fee' => 0.00,
            'net_process' => 950.00,
            'status' => 'released',
        ]);

        app(LoanAmortizationService::class)->generate($loan);

        $amortizations = $loan->fresh()->amortizations()
            ->orderBy('installment_no')
            ->get();

        $this->assertCount(12, $amortizations);

        // Release date: October 6, 2026.
        // First installment should be due at the end of October.
        $this->assertEquals(
            '2026-10-31',
            $amortizations[0]->due_date->format('Y-m-d')
        );

        $this->assertEquals(
            '2026-11-30',
            $amortizations[1]->due_date->format('Y-m-d')
        );

        $this->assertEquals(
            '2026-12-31',
            $amortizations[2]->due_date->format('Y-m-d')
        );

        $totalPrincipal = round(
            $amortizations->sum(
                fn ($item) => (float) $item->principal_amount
            ),
            2
        );

        $this->assertEquals(1_000.00, $totalPrincipal);

        $lastInstallment = $amortizations->last();

        $this->assertEquals(
            (float) $lastInstallment->beginning_balance,
            (float) $lastInstallment->principal_amount
        );

        $this->assertEquals(
            0.00,
            round(
                (float) $lastInstallment->beginning_balance
                    - (float) $lastInstallment->principal_amount,
                2
            )
        );
    }

    public function test_principal_payments_increase_and_interest_declines(): void
    {
        $member = Member::create([
            'member_no' => 'M-TEST-0002',
            'first_name' => 'Test',
            'last_name' => 'Borrower',
            'membership_type' => 'regular',
            'status' => 'active',
        ]);

        $loanProduct = LoanProduct::create([
            'code' => 'TEST_LOAN_2',
            'name' => 'Test Loan 2',
            'interest_rate_monthly' => 2.00,
            'maximum_amount' => 100_000,
            'maximum_term_months' => 12,
            'term_type' => 'monthly',
            'is_active' => true,
        ]);

        $loan = Loan::create([
            'member_id' => $member->id,
            'loan_product_id' => $loanProduct->id,
            'loan_no' => 'LN-TEST-00002',
            'application_date' => '2026-10-15',
            'release_date' => '2026-10-15',
            'principal_amount' => 12_000.00,
            'interest_rate_monthly' => 2.00,
            'term_months' => 12,
            'monthly_amortization' => 1_134.72,
            'outstanding_principal' => 12_000.00,
            'outstanding_interest' => 2_880.00,
            'outstanding_penalty' => 0.00,
            'service_fee' => 240.00,
            'cbu_retention' => 360.00,
            'insurance_premium' => 0.00,
            'notarial_fee' => 0.00,
            'net_process' => 11_400.00,
            'status' => 'released',
        ]);

        app(LoanAmortizationService::class)->generate($loan);

        $amortizations = $loan->fresh()->amortizations()
            ->orderBy('installment_no')
            ->get();

        $this->assertCount(12, $amortizations);

        // Release date: October 15, 2026.
        // First installment should also be due at the end of October.
        $this->assertEquals(
            '2026-10-31',
            $amortizations[0]->due_date->format('Y-m-d')
        );

        $this->assertEquals(
            '2026-11-30',
            $amortizations[1]->due_date->format('Y-m-d')
        );

        // Principal portions must increase.
        $this->assertGreaterThan(
            (float) $amortizations[0]->principal_amount,
            (float) $amortizations[1]->principal_amount
        );

        $this->assertGreaterThan(
            (float) $amortizations[9]->principal_amount,
            (float) $amortizations[10]->principal_amount
        );

        // Interest portions must decline.
        $this->assertGreaterThan(
            (float) $amortizations[1]->interest_amount,
            (float) $amortizations[0]->interest_amount
        );

        $this->assertGreaterThan(
            (float) $amortizations[10]->interest_amount,
            (float) $amortizations[9]->interest_amount
        );

        // First installment: ₱12,000 × 2% = ₱240.
        $this->assertEquals(
            240.00,
            (float) $amortizations[0]->interest_amount
        );

        // Regular installments remain fixed before final reconciliation.
        foreach ($amortizations->take(11) as $amortization) {
            $this->assertEquals(
                1_134.72,
                (float) $amortization->total_due
            );
        }

        // Principal must reconcile to the original loan amount.
        $this->assertEquals(
            12_000.00,
            round(
                $amortizations->sum(
                    fn ($item) => (float) $item->principal_amount
                ),
                2
            )
        );

        // Final installment must clear the remaining principal.
        $lastInstallment = $amortizations->last();

        $this->assertEquals(
            (float) $lastInstallment->beginning_balance,
            (float) $lastInstallment->principal_amount
        );

        // The loan record must reflect the generated fixed installment.
        $this->assertEquals(
            1_134.72,
            (float) $loan->fresh()->monthly_amortization
        );
    }

    public function test_release_after_the_fifteenth_moves_first_due_date_to_next_month_end(): void
    {
        $member = Member::create([
            'member_no' => 'M-TEST-0003',
            'first_name' => 'Test',
            'last_name' => 'Borrower',
            'membership_type' => 'regular',
            'status' => 'active',
        ]);

        $loanProduct = LoanProduct::create([
            'code' => 'TEST_LOAN_3',
            'name' => 'Test Loan 3',
            'interest_rate_monthly' => 2.00,
            'maximum_amount' => 100_000,
            'maximum_term_months' => 12,
            'term_type' => 'monthly',
            'is_active' => true,
        ]);

        $loan = Loan::create([
            'member_id' => $member->id,
            'loan_product_id' => $loanProduct->id,
            'loan_no' => 'LN-TEST-00003',
            'application_date' => '2026-10-16',
            'release_date' => '2026-10-16',
            'principal_amount' => 12_000.00,
            'interest_rate_monthly' => 2.00,
            'term_months' => 12,
            'monthly_amortization' => 1_134.72,
            'outstanding_principal' => 12_000.00,
            'outstanding_interest' => 2_880.00,
            'outstanding_penalty' => 0.00,
            'service_fee' => 240.00,
            'cbu_retention' => 360.00,
            'insurance_premium' => 0.00,
            'notarial_fee' => 0.00,
            'net_process' => 11_400.00,
            'status' => 'released',
        ]);

        app(LoanAmortizationService::class)->generate($loan);

        $amortizations = $loan->fresh()->amortizations()
            ->orderBy('installment_no')
            ->get();

        $this->assertCount(12, $amortizations);

        // Release date: October 16, 2026.
        // First installment should be due at the end of November.
        $this->assertEquals(
            '2026-11-30',
            $amortizations[0]->due_date->format('Y-m-d')
        );

        $this->assertEquals(
            '2026-12-31',
            $amortizations[1]->due_date->format('Y-m-d')
        );

        $this->assertEquals(
            '2027-01-31',
            $amortizations[2]->due_date->format('Y-m-d')
        );
    }
}
