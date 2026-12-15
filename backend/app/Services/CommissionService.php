<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\Deal;
use App\Models\Setting;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommissionService
{
    public function estimateForWonDeal(Deal $deal): ?Commission
    {
        if ($deal->status !== 'won') {
            return null;
        }

        $existing = $deal->commission()->first();
        if ($existing) {
            if ($existing->status === 'awaiting_payment' && ! $deal->first_payment_confirmed_at) {
                $existing->update([
                    'base_amount' => $deal->deal_value,
                    'commission_amount' => $this->calculate($existing, $deal->deal_value),
                ]);
            }

            return $existing;
        }

        if ($deal->first_payment_confirmed_at) {
            return null;
        }

        $estimate = new Commission([
            'partner_id' => $deal->partner_id,
            'product_id' => $deal->product_id,
            'deal_id' => $deal->id,
            'base_amount' => $deal->deal_value,
            'commission_type' => $deal->partner->commission_type,
            'commission_rate' => $deal->partner->commission_rate,
            'status' => 'awaiting_payment',
        ]);
        $estimate->commission_amount = $this->calculate($estimate, $deal->deal_value);
        $estimate->save();

        return $estimate;
    }

    public function recordClearedPayment(Deal $deal, string $amount): void
    {
        $commission = $this->estimateForWonDeal($deal);
        if (! $commission || $commission->status !== 'awaiting_payment') {
            throw ValidationException::withMessages(['commission' => 'Review the existing commission before confirming this payment.']);
        }

        $earned = $this->calculate($commission, $amount);
        $commission->update([
            'base_amount' => $amount,
            'commission_amount' => $earned,
            'approved_at' => now(),
            'status' => $this->meetsPayoutMinimum($earned) ? 'for_payout' : 'approved',
        ]);
    }

    public function updateEstimateOrStatus(Commission $commission, array $data): Commission
    {
        return DB::transaction(function () use ($commission, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($commission->deal_id);
            $commission = Commission::query()->lockForUpdate()->findOrFail($commission->id);
            $status = $data['status'] ?? $commission->status;

            if (in_array($status, ['pending_approval', 'approved', 'for_payout', 'paid'], true) && ! $deal->first_payment_confirmed_at) {
                throw ValidationException::withMessages(['status' => 'Confirm the first cleared payment before making the commission payable.']);
            }

            if (isset($data['commission_amount']) && $deal->first_payment_confirmed_at) {
                throw ValidationException::withMessages(['commission_amount' => 'The commission amount is locked to the first cleared payment.']);
            }

            if ($status === 'for_payout' && ! $this->meetsPayoutMinimum($data['commission_amount'] ?? $commission->commission_amount)) {
                throw ValidationException::withMessages(['status' => 'The commission is below the configured minimum payout amount.']);
            }

            if ($status === 'approved' && ! $commission->approved_at) {
                $data['approved_at'] = now();
            }

            $commission->update($data);

            return $commission;
        });
    }

    private function meetsPayoutMinimum(string $amount): bool
    {
        return BigDecimal::of($amount)->isGreaterThan(0)
            && BigDecimal::of($amount)->isGreaterThanOrEqualTo(Setting::where('key', 'minimum_payout_amount')->value('value') ?? '0');
    }

    private function calculate(Commission $commission, string $base): string
    {
        if ($commission->commission_type === 'fixed') {
            return $commission->commission_rate;
        }

        return (string) BigDecimal::of($base)->multipliedBy($commission->commission_rate)
            ->dividedBy(100, 2, RoundingMode::HalfUp);
    }
}
