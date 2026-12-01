<?php

namespace Tests\Unit;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Services\Financial\LoanApplicationService;
use App\Services\Financial\LoanService;
use Database\Seeders\LoanProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanApplicationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LoanProductSeeder::class);
    }

    public function test_calculates_two_percent_service_fee(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $result = app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 10_000,
            termMonths: 12,
        );

        $this->assertSame(200.0, $result['service_fee']);
    }

    public function test_service_fee_is_capped_at_sixteen_hundred_pesos(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $result = app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 100_000,
            termMonths: 12,
        );

        $this->assertEquals(1_600.0, $result['service_fee']);
    }

    public function test_notarial_fee_is_zero_for_loans_below_thirty_thousand(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $result = app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 29_999,
            termMonths: 12,
        );

        $this->assertEquals(0.0, $result['notarial_fee']);
    }

    public function test_notarial_fee_is_one_hundred_fifty_for_loans_of_thirty_thousand_or_more(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $result = app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 30_000,
            termMonths: 12,
        );

        $this->assertEquals(150.0, $result['notarial_fee']);
    }

    public function test_calculates_net_process_correctly(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $result = app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 30_000,
            termMonths: 12,
        );

        /*
         * Principal:           30,000
         * CBU retention 3.5%:  1,050
         * Service fee 2%:      600
         * Insurance 1.2%:      360
         * Notarial fee:        150
         * -----------------------
         * Net process:         27,840
         */
        $this->assertSame(27_840.0, $result['net_process']);
    }

    public function test_rejects_zero_principal_amount(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 0,
            termMonths: 12,
        );
    }

    public function test_rejects_zero_term(): void
    {
        $member = $this->createMember();
        $product = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->calculateDeductions(
            member: $member,
            loanProduct: $product,
            principalAmount: 10_000,
            termMonths: 0,
        );
    }

    public function test_creates_loan_application_with_calculated_values(): void
    {
        $member = $this->createMember();

        $member->cbuAccount()->create([
            'current_balance' => 50_000,
        ]);

        $loanProduct = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $loan = app(LoanApplicationService::class)->createApplication(
            member: $member,
            loanProduct: $loanProduct,
            principalAmount: 40_000,
            termMonths: 12,
            purpose: 'Emergency expenses',
        );

        $this->assertInstanceOf(Loan::class, $loan);
        $this->assertSame($member->id, $loan->member_id);
        $this->assertSame($loanProduct->id, $loan->loan_product_id);

        $this->assertSame(40_000.00, (float) $loan->principal_amount);
        $this->assertSame(800.00, (float) $loan->service_fee);
        $this->assertSame(1_400.00, (float) $loan->cbu_retention);
        $this->assertSame(480.00, (float) $loan->insurance_premium);
        $this->assertSame(150.00, (float) $loan->notarial_fee);
        $this->assertSame(37_170.00, (float) $loan->net_process);

        $this->assertSame('draft', $loan->status);
        $this->assertSame('Emergency expenses', $loan->purpose);

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'member_id' => $member->id,
            'loan_product_id' => $loanProduct->id,
            'status' => 'draft',
        ]);
    }

    public function test_rejects_loan_amount_above_maximum_loanable_amount(): void
    {
        $member = $this->createMember();

        $member->cbuAccount()->create([
            'current_balance' => 10_000,
        ]);

        $loanProduct = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->createApplication(
            member: $member,
            loanProduct: $loanProduct,
            principalAmount: 100_001,
            termMonths: 12,
        );
    }

    public function test_creates_loan_with_generated_loan_number(): void
    {
        $member = $this->createMember();

        $member->cbuAccount()->create([
            'current_balance' => 50_000,
        ]);

        $loanProduct = LoanProduct::where('code', 'EMERGENCY')->firstOrFail();

        $loan = app(LoanApplicationService::class)->createApplication(
            member: $member,
            loanProduct: $loanProduct,
            principalAmount: 20_000,
            termMonths: 12,
        );

        $this->assertMatchesRegularExpression(
            '/^LN-\d{4}-\d{5}$/',
            $loan->loan_no,
        );
    }

    public function test_member_can_apply_for_multiple_loan_windows_within_overall_sbl(): void
    {
        $member = $this->createMember();

        $member->cbuAccount()->create([
            'current_balance' => 10_000,
        ]);

        $loanApplicationService = app(LoanApplicationService::class);

        $providentialOne = LoanProduct::where(
            'code',
            'PROVIDENTIAL_1'
        )->firstOrFail();

        $emergencyLoan = LoanProduct::where(
            'code',
            'EMERGENCY'
        )->firstOrFail();

        // CBU: ₱10,000
        // Overall SBL: ₱40,000
        //
        // First application: Providential 1 = ₱15,000.
        $firstLoan = $loanApplicationService->createApplication(
            member: $member,
            loanProduct: $providentialOne,
            principalAmount: 15_000,
            termMonths: 12,
        );

        $this->assertSame('draft', $firstLoan->status);

        // Remaining SBL: ₱40,000 - ₱15,000 = ₱25,000.
        // A different loan window can use the remaining amount.
        $secondLoan = $loanApplicationService->createApplication(
            member: $member,
            loanProduct: $emergencyLoan,
            principalAmount: 25_000,
            termMonths: 12,
        );

        $this->assertSame('draft', $secondLoan->status);

        $sblDetails = app(LoanService::class)
            ->singleBorrowerLimitDetails($member);

        $this->assertSame(40_000.00, $sblDetails['sbl_limit']);
        $this->assertSame(40_000.00, $sblDetails['existing_loan_exposure']);
        $this->assertSame(0.00, $sblDetails['available_sbl']);
    }

    public function test_member_cannot_exceed_overall_sbl_across_multiple_loan_windows(): void
    {
        $member = $this->createMember();

        $member->cbuAccount()->create([
            'current_balance' => 10_000,
        ]);

        $loanApplicationService = app(LoanApplicationService::class);

        $providentialOne = LoanProduct::where(
            'code',
            'PROVIDENTIAL_1'
        )->firstOrFail();

        $emergencyLoan = LoanProduct::where(
            'code',
            'EMERGENCY'
        )->firstOrFail();

        // First loan uses ₱15,000 of the ₱40,000 SBL.
        $loanApplicationService->createApplication(
            member: $member,
            loanProduct: $providentialOne,
            principalAmount: 15_000,
            termMonths: 12,
        );

        // Second loan uses the remaining ₱25,000.
        $loanApplicationService->createApplication(
            member: $member,
            loanProduct: $emergencyLoan,
            principalAmount: 25_000,
            termMonths: 12,
        );

        // A third application must be rejected.
        $this->expectException(\InvalidArgumentException::class);

        $loanApplicationService->createApplication(
            member: $member,
            loanProduct: $emergencyLoan,
            principalAmount: 1_000,
            termMonths: 12,
        );
    }

    private function createMember(): Member
    {
        return Member::create([
            'member_no' => 'MEM-'.uniqid(),
            'first_name' => 'Test',
            'middle_name' => null,
            'last_name' => 'Member',
            'suffix' => null,
            'date_of_birth' => '1990-01-01',
            'sex' => 'male',
            'civil_status' => 'single',
            'nationality' => 'Filipino',
            'religion' => null,
            'place_of_birth' => 'Tacloban City',
            'tin' => null,
            'mobile' => '09170000000',
            'telephone' => null,
            'email' => null,
            'residence_type' => null,
            'membership_type' => 'regular',
            'date_joined' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    public function test_emergency_loan_has_three_point_five_percent_cbu_retention(): void
    {
        $member = $this->createMember();

        foreach (['PROVIDENTIAL_1', 'PROVIDENTIAL_2', 'EMERGENCY'] as $code) {
            $product = LoanProduct::where('code', $code)->firstOrFail();

            $result = app(LoanApplicationService::class)->calculateDeductions(
                member: $member,
                loanProduct: $product,
                principalAmount: 10_000,
                termMonths: 12,
            );

            $this->assertSame(350.0, $result['cbu_retention']);
        }
    }
}
