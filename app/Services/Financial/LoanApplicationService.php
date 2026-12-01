<?php

namespace App\Services\Financial;

use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LoanApplicationService
{
    public function __construct(
        private readonly LoanService $loanService,
    ) {}

    /**
     * Calculate loan deductions.
     *
     * @return array<string, float>
     */
    public function calculateDeductions(
        Member $member,
        LoanProduct $loanProduct,
        float $principalAmount,
        int $termMonths,
    ): array {
        if ($principalAmount <= 0) {
            throw new InvalidArgumentException(
                'Loan principal amount must be greater than zero.'
            );
        }

        if ($termMonths <= 0) {
            throw new InvalidArgumentException(
                'Loan term must be greater than zero.'
            );
        }

        // CBU retention: 3.5% for Providential 1, Providential 2, and Emergency.
        $cbuRetention = in_array(
            $loanProduct->code,
            ['PROVIDENTIAL_1', 'PROVIDENTIAL_2', 'EMERGENCY'],
            true
        )
            ? round($principalAmount * 0.035, 2)
            : 0.0;

        // Insurance: 1.2% per year, except LAB.
        $insurancePremium = $loanProduct->code === 'LAB'
            ? 0.0
            : round(
                $principalAmount * 0.012 * ($termMonths / 12),
                2
            );

        // Service fee: 2%, capped at ₱1,600.
        $serviceFee = min(
            round($principalAmount * 0.02, 2),
            1_600.00
        );

        // Notarial fee applies to loans of ₱30,000 or more.
        $notarialFee = $principalAmount >= 30_000
            ? 150.00
            : 0.0;

        $totalDeductions = $cbuRetention
            + $serviceFee
            + $insurancePremium
            + $notarialFee;

        $netProcess = $principalAmount - $totalDeductions;

        return [
            'principal_amount' => $principalAmount,
            'cbu_retention' => $cbuRetention,
            'service_fee' => $serviceFee,
            'insurance_premium' => $insurancePremium,
            'notarial_fee' => $notarialFee,
            'total_deductions' => $totalDeductions,
            'net_process' => $netProcess,
        ];
    }

    /**
     * Calculate loan amortization using fixed monthly installments
     * and diminishing-balance interest.
     *
     * @return array<string, float>
     */
    public function calculateAmortization(
        float $principalAmount,
        float $monthlyInterestRate,
        int $termMonths,
    ): array {
        if ($principalAmount <= 0) {
            throw new InvalidArgumentException(
                'Loan principal amount must be greater than zero.'
            );
        }

        if ($monthlyInterestRate < 0) {
            throw new InvalidArgumentException(
                'Monthly interest rate cannot be negative.'
            );
        }

        if ($termMonths <= 0) {
            throw new InvalidArgumentException(
                'Loan term must be greater than zero.'
            );
        }

        $monthlyRate = $monthlyInterestRate / 100;

        // Calculate the fixed monthly installment.
        if ($monthlyRate === 0.0) {
            $monthlyAmortization = round(
                $principalAmount / $termMonths,
                2
            );
        } else {
            $factor = (1 + $monthlyRate) ** $termMonths;

            $monthlyAmortization = round(
                $principalAmount
                    * ($monthlyRate * $factor)
                    / ($factor - 1),
                2
            );
        }

        // Simulate the installments to calculate the rounded totals.
        $remainingPrincipal = round($principalAmount, 2);
        $totalInterest = 0.0;
        $totalPayable = 0.0;
        $firstMonthInterest = 0.0;

        for ($installment = 1; $installment <= $termMonths; $installment++) {
            $interestPayment = round(
                $remainingPrincipal * $monthlyRate,
                2
            );

            if ($installment === 1) {
                $firstMonthInterest = $interestPayment;
            }

            $principalPayment = $installment === $termMonths
                ? $remainingPrincipal
                : min(
                    round($monthlyAmortization - $interestPayment, 2),
                    $remainingPrincipal
                );

            $payment = round(
                $principalPayment + $interestPayment,
                2
            );

            $totalInterest += $interestPayment;
            $totalPayable += $payment;

            $remainingPrincipal = round(
                $remainingPrincipal - $principalPayment,
                2
            );
        }

        return [
            'principal_amount' => $principalAmount,
            'monthly_interest' => $firstMonthInterest,
            'total_interest' => round($totalInterest, 2),
            'total_payable' => round($totalPayable, 2),
            'monthly_amortization' => $monthlyAmortization,
        ];
    }

    /**
     * Create a new loan application.
     */
    public function createApplication(
        Member $member,
        LoanProduct $loanProduct,
        float $principalAmount,
        int $termMonths,
        ?string $purpose = null,
        ?string $remarks = null,
        ?int $createdBy = null,
    ): Loan {
        if ($principalAmount <= 0) {
            throw new InvalidArgumentException(
                'Loan principal amount must be greater than zero.'
            );
        }

        if ($termMonths <= 0) {
            throw new InvalidArgumentException(
                'Loan term must be greater than zero.'
            );
        }

        return DB::transaction(function () use (
            $member,
            $loanProduct,
            $principalAmount,
            $termMonths,
            $purpose,
            $remarks,
            $createdBy,
        ): Loan {
            // Lock the member record to prevent simultaneous applications
            // from using the same available SBL.
            $lockedMember = Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Ensure the CBU balance is freshly loaded.
            $lockedMember->unsetRelation('cbuAccount');

            // Check the selected loan product's individual maximum.
            $maximumLoanable = $this->loanService->maximumLoanableAmount(
                $lockedMember,
                $loanProduct,
            );

            if ($principalAmount > $maximumLoanable) {
                throw new InvalidArgumentException(
                    'Loan amount exceeds the member\'s maximum loanable amount.'
                );
            }

            // Check the member's remaining SBL across all loan windows.
            $sblDetails = $this->loanService->singleBorrowerLimitDetails(
                $lockedMember
            );

            if ($principalAmount > $sblDetails['available_sbl']) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Loan amount exceeds the available Single Borrower\'s Limit. '
                        .'Maximum additional loanable amount is ₱%s.',
                        number_format($sblDetails['available_sbl'], 2)
                    )
                );
            }

            // Providential 2 eligibility.
            if (
                $loanProduct->code === 'PROVIDENTIAL_2'
                && ! $this->loanService->canAvailProvidentialTwo($lockedMember)
            ) {
                throw new InvalidArgumentException(
                    'Member does not meet the requirements for Providential 2.'
                );
            }

            $deductions = $this->calculateDeductions(
                $lockedMember,
                $loanProduct,
                $principalAmount,
                $termMonths,
            );

            $amortization = $this->calculateAmortization(
                $principalAmount,
                (float) $loanProduct->interest_rate_monthly,
                $termMonths,
            );

            return Loan::create([
                'member_id' => $lockedMember->id,
                'loan_product_id' => $loanProduct->id,
                'loan_no' => $this->generateLoanNumber(),
                'application_date' => Carbon::today(),

                'principal_amount' => $principalAmount,
                'interest_rate_monthly' => $loanProduct->interest_rate_monthly,
                'term_months' => $termMonths,
                'monthly_amortization' => $amortization['monthly_amortization'],

                'outstanding_principal' => $principalAmount,
                'outstanding_interest' => 0,
                'outstanding_penalty' => 0,

                'service_fee' => $deductions['service_fee'],
                'cbu_retention' => $deductions['cbu_retention'],
                'insurance_premium' => $deductions['insurance_premium'],
                'notarial_fee' => $deductions['notarial_fee'],
                'net_process' => $deductions['net_process'],

                'status' => 'draft',
                'purpose' => $purpose,
                'remarks' => $remarks,
                'created_by' => $createdBy,
            ]);
        });
    }

    /**
     * Generate the next loan number.
     */
    private function generateLoanNumber(): string
    {
        $year = Carbon::now()->year;

        $lastLoan = Loan::query()
            ->whereYear('created_at', $year)
            ->latest('id')
            ->first();

        $nextNumber = $lastLoan
            ? ((int) substr($lastLoan->loan_no, -5)) + 1
            : 1;

        return sprintf(
            'LN-%d-%05d',
            $year,
            $nextNumber,
        );
    }
}
