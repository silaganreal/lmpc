<?php

namespace Tests\Unit;

use App\Services\Financial\LoanApplicationService;
use Tests\TestCase;

class LoanAmortizationTest extends TestCase
{
    public function test_calculates_first_month_interest(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 100_000,
            monthlyInterestRate: 2.00,
            termMonths: 12,
        );

        $this->assertEquals(2_000.00, $result['monthly_interest']);
    }

    public function test_calculates_diminishing_balance_total_interest(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 100_000,
            monthlyInterestRate: 2.00,
            termMonths: 12,
        );

        $this->assertEquals(13_471.53, $result['total_interest']);
    }

    public function test_calculates_total_payable_using_diminishing_balance(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 100_000,
            monthlyInterestRate: 2.00,
            termMonths: 12,
        );

        $this->assertEquals(113_471.53, $result['total_payable']);
    }

    public function test_calculates_fixed_monthly_amortization(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 4_000,
            monthlyInterestRate: 2.00,
            termMonths: 12,
        );

        $this->assertEquals(
            378.24,
            $result['monthly_amortization']
        );
    }

    public function test_calculates_providential_one_diminishing_balance(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 50_000,
            monthlyInterestRate: 1.50,
            termMonths: 12,
        );

        $this->assertEquals(750.00, $result['monthly_interest']);
        $this->assertEquals(5_007.99, $result['total_interest']);
        $this->assertEquals(55_007.99, $result['total_payable']);
    }

    public function test_zero_interest_uses_equal_principal_installments(): void
    {
        $result = app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 12_000,
            monthlyInterestRate: 0,
            termMonths: 12,
        );

        $this->assertEquals(0.00, $result['monthly_interest']);
        $this->assertEquals(12_000.00, $result['total_payable']);
        $this->assertEquals(1_000.00, $result['monthly_amortization']);
    }

    public function test_rejects_zero_principal(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 0,
            monthlyInterestRate: 2.00,
            termMonths: 12,
        );
    }

    public function test_rejects_negative_interest_rate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 100_000,
            monthlyInterestRate: -1.00,
            termMonths: 12,
        );
    }

    public function test_rejects_zero_term(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LoanApplicationService::class)->calculateAmortization(
            principalAmount: 100_000,
            monthlyInterestRate: 2.00,
            termMonths: 0,
        );
    }
}
