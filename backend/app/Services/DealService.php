<?php

namespace App\Services;

use App\Models\Deal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DealService
{
    public function __construct(private readonly CommissionService $commissionService) {}

    public function updateDeal(Deal $deal, array $data): Deal
    {
        return DB::transaction(function () use ($deal, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            if ($deal->first_payment_confirmed_at && ($data['status'] ?? 'won') !== 'won') {
                throw ValidationException::withMessages(['status' => 'A deal with a confirmed payment must remain Closed Won.']);
            }

            $deal->update($data);
            $this->commissionService->estimateForWonDeal($deal);

            return $deal;
        });
    }

    public function createDeal(array $data): Deal
    {
        return DB::transaction(function () use ($data) {
            $deal = Deal::create($data);
            $this->commissionService->estimateForWonDeal($deal);

            return $deal;
        });
    }

    public function confirmFirstPayment(Deal $deal, string $amount, int $adminId): Deal
    {
        return DB::transaction(function () use ($deal, $amount, $adminId) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            if ($deal->first_payment_confirmed_at) {
                return $deal->load('commission');
            }

            if ($deal->status !== 'won') {
                throw ValidationException::withMessages(['status' => 'Mark the deal Closed Won before confirming payment.']);
            }

            if (BigDecimal::of($amount)->isGreaterThan($deal->deal_value)) {
                throw ValidationException::withMessages(['amount' => 'The first payment cannot exceed the current deal value.']);
            }

            $this->commissionService->recordClearedPayment($deal, $amount);
            $deal->forceFill([
                'first_payment_amount' => $amount,
                'first_payment_confirmed_at' => now(),
                'first_payment_confirmed_by' => $adminId,
            ])->save();

            return $deal->load('commission');
        });
    }

    public function deleteDeal(Deal $deal): void
    {
        DB::transaction(function () use ($deal) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            if ($deal->first_payment_confirmed_at) {
                throw ValidationException::withMessages(['deal' => 'A deal with a confirmed payment cannot be deleted.']);
            }

            $deal->delete();
        });
    }
}
