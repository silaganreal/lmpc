<?php

namespace App\Services\Financial;

use App\Models\Loan;
use App\Models\LoanAmortization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LoanAmortizationService
{
    /**
     * Generate the amortization schedule for a released loan.
     *
     * Uses fixed monthly installments with diminishing-balance interest.
     * Interest is calculated monthly against the outstanding principal.
     */
    public function generate(Loan $loan): void
    {
        if ($loan->status !== 'released') {
            throw new InvalidArgumentException(
                'Only released loans can have an amortization schedule generated.'
            );
        }

        if ($loan->term_months <= 0) {
            throw new InvalidArgumentException(
                'Loan term must be greater than zero.'
            );
        }

        DB::transaction(function () use ($loan): void {
            $loan->amortizations()->delete();

            $principal = round((float) $loan->principal_amount, 2);
            $monthlyRate = (float) $loan->interest_rate_monthly / 100;
            $termMonths = (int) $loan->term_months;

            if ($principal <= 0) {
                throw new InvalidArgumentException(
                    'Loan principal amount must be greater than zero.'
                );
            }

            // Calculate the fixed monthly installment.
            if ($monthlyRate === 0.0) {
                $fixedMonthlyAmortization = round(
                    $principal / $termMonths,
                    2
                );
            } else {
                $factor = (1 + $monthlyRate) ** $termMonths;

                $fixedMonthlyAmortization = round(
                    $principal
                        * ($monthlyRate * $factor)
                        / ($factor - 1),
                    2
                );
            }

            // Keep the loan record consistent with the generated schedule.
            $loan->monthly_amortization = $fixedMonthlyAmortization;
            $loan->save();

            $remainingPrincipal = $principal;

            $releaseDate = $loan->release_date
                ? Carbon::parse($loan->release_date)->startOfDay()
                : Carbon::today();

            $firstDueDate = $releaseDate->day <= 15
                ? $releaseDate->copy()->endOfMonth()
                : $releaseDate->copy()->addMonthNoOverflow()->endOfMonth();

            for ($installment = 1; $installment <= $termMonths; $installment++) {
                $dueDate = $firstDueDate
                    ->copy()
                    ->addMonthsNoOverflow($installment - 1)
                    ->endOfMonth();

                // Interest is calculated on the remaining principal.
                $interestPayment = round(
                    $remainingPrincipal * $monthlyRate,
                    2
                );

                // The final installment clears the remaining balance.
                $principalPayment = $installment === $termMonths
                    ? $remainingPrincipal
                    : min(
                        round(
                            $fixedMonthlyAmortization - $interestPayment,
                            2
                        ),
                        $remainingPrincipal
                    );

                $principalPayment = round($principalPayment, 2);

                $totalDue = round(
                    $principalPayment + $interestPayment,
                    2
                );

                $endingBalance = round(
                    $remainingPrincipal - $principalPayment,
                    2
                );

                LoanAmortization::create([
                    'loan_id' => $loan->id,
                    'installment_no' => $installment,
                    'due_date' => $dueDate,
                    'beginning_balance' => $remainingPrincipal,
                    'principal_amount' => $principalPayment,
                    'interest_amount' => $interestPayment,
                    'penalty_amount' => 0,
                    'total_due' => $totalDue,
                    'paid_amount' => 0,
                    'paid_date' => null,
                    'status' => 'pending',
                ]);

                $remainingPrincipal = $endingBalance;
            }
        });
    }
}
