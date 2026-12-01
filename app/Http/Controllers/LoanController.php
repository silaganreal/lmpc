<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanApplicationRequest;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Member;
use App\Services\Financial\LoanAmortizationService;
use App\Services\Financial\LoanApplicationService;
use App\Services\Financial\LoanService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoanController extends Controller
{
    public function __construct(
        private readonly LoanApplicationService $loanApplicationService,
        private readonly LoanAmortizationService $loanAmortizationService,
        private readonly LoanService $loanService,
    ) {}

    public function create(): Response
    {
        $loanProducts = LoanProduct::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $members = Member::query()
            ->where('status', 'active')
            ->orderBy('last_name')
            ->get([
                'id',
                'member_no',
                'first_name',
                'middle_name',
                'last_name',
            ]);

        $members->each(
            fn (Member $member) => $this->appendSblDetails(
                $member,
                $loanProducts
            )
        );

        return Inertia::render('Loans/Create', [
            'members' => $members,
            'loanProducts' => $loanProducts,
        ]);
    }

    public function createForMember(Member $member): Response
    {
        $loanProducts = LoanProduct::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'code',
                'name',
                'interest_rate_monthly',
                'eligibility_requirements',
            ]);

        $members = Member::query()
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get([
                'id',
                'member_no',
                'first_name',
                'middle_name',
                'last_name',
            ]);

        $members->each(
            fn (Member $item) => $this->appendSblDetails(
                $item,
                $loanProducts
            )
        );

        $this->appendSblDetails($member, $loanProducts);

        return Inertia::render('Loans/Create', [
            'members' => $members,
            'loanProducts' => $loanProducts,
            'selectedMember' => $member,
        ]);
    }

    public function store(
        StoreLoanApplicationRequest $request,
    ): RedirectResponse {
        $validated = $request->validated();

        /** @var Member $member */
        $member = Member::query()->findOrFail($validated['member_id']);

        /** @var LoanProduct $loanProduct */
        $loanProduct = LoanProduct::query()->findOrFail(
            $validated['loan_product_id']
        );

        try {
            $loan = $this->loanApplicationService->createApplication(
                member: $member,
                loanProduct: $loanProduct,
                principalAmount: (float) $validated['principal_amount'],
                termMonths: (int) $validated['term_months'],
                purpose: $validated['purpose'] ?? null,
                remarks: $validated['remarks'] ?? null,
                createdBy: $request->user()?->id,
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'principal_amount' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Loan application created successfully.');
    }

    public function submit(Loan $loan): RedirectResponse
    {
        if ($loan->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Only draft loan applications can be submitted.',
            ]);
        }

        $loan->update([
            'status' => 'pending',
        ]);

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Loan application submitted for review.');
    }

    public function show(Loan $loan): Response
    {
        $loan->load([
            'member',
            'loanProduct',
            'amortizations',
            'payments' => fn ($query) => $query
                ->with('createdBy:id,name')
                ->orderByDesc('payment_date')
                ->orderByDesc('id'),
            'restructurings' => fn ($query) => $query
                ->with([
                    'requestedBy',
                    'reviewedBy',
                    'amortizations' => fn ($scheduleQuery) => $scheduleQuery
                        ->orderBy('installment_no'),
                ])
                ->latest(),
        ]);

        return Inertia::render('Loans/Show', [
            'loan' => $loan,
        ]);
    }

    public function approve(Loan $loan): RedirectResponse
    {
        if (! in_array($loan->status, ['draft', 'pending'], true)) {
            return back()->with(
                'error',
                'Only draft or pending loans can be approved.'
            );
        }

        $loan->update([
            'status' => 'approved',
            'approval_date' => now(),
            'approved_by' => auth()->id(),
        ]);

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Loan application approved successfully.');
    }

    public function reject(Loan $loan): RedirectResponse
    {
        if (! in_array($loan->status, ['draft', 'pending'], true)) {
            return back()->with(
                'error',
                'Only draft or pending loans can be rejected.'
            );
        }

        $loan->update([
            'status' => 'rejected',
        ]);

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Loan application rejected.');
    }

    public function release(Loan $loan): RedirectResponse
    {
        if ($loan->status !== 'approved') {
            return back()->with(
                'error',
                'Only approved loans can be released.'
            );
        }

        DB::transaction(function () use ($loan): void {
            $loan->update([
                'status' => 'released',
                'release_date' => now(),
            ]);

            $this->loanAmortizationService->generate($loan->fresh());
        });

        return redirect()
            ->route('loans.show', $loan)
            ->with('success', 'Loan released and amortization schedule generated successfully.');
    }

    /**
     * Attach SBL and product-specific loan limits to a member.
     *
     * @param  Collection<int, LoanProduct>  $loanProducts
     */
    private function appendSblDetails(
        Member $member,
        Collection $loanProducts,
    ): Member {
        $member->setAttribute(
            'sbl_details',
            $this->loanService->singleBorrowerLimitDetails($member)
        );

        $productLimits = $loanProducts->mapWithKeys(
            function (LoanProduct $loanProduct) use ($member): array {
                try {
                    $maximum = $this->loanService->maximumLoanableAmount(
                        $member,
                        $loanProduct
                    );
                } catch (\InvalidArgumentException) {
                    // For products whose maximum requires additional
                    // eligibility information, such as LAB.
                    $maximum = null;
                }

                return [
                    $loanProduct->code => $maximum,
                ];
            }
        );

        $member->setAttribute(
            'loan_product_limits',
            $productLimits
        );

        return $member;
    }
}
