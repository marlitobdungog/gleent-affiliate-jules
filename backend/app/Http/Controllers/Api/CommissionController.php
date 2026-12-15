<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCommissionRequest;
use App\Http\Requests\UpdateCommissionRequest;
use App\Models\Commission;
use App\Models\Deal;
use App\Services\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommissionController extends Controller
{
    public function __construct(private readonly CommissionService $commissionService) {}

    public function index(): JsonResponse
    {
        return response()->json(Commission::with(['partner', 'product', 'deal'])->get());
    }

    public function store(StoreCommissionRequest $request): JsonResponse
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($data['deal_id']);
            if (! in_array($data['status'], ['pending_approval', 'awaiting_payment'], true)
                || $deal->first_payment_confirmed_at || $deal->status !== 'won'
                || (int) $data['partner_id'] !== $deal->partner_id || (int) $data['product_id'] !== $deal->product_id) {
                throw ValidationException::withMessages(['commission' => 'A manual entry can only request an estimate for a matching unpaid Closed Won deal.']);
            }

            $commission = $this->commissionService->estimateForWonDeal($deal);

            return response()->json($commission, $commission->wasRecentlyCreated ? 201 : 200);
        });
    }

    public function show(Commission $commission): JsonResponse
    {
        return response()->json($commission->load(['partner', 'product', 'deal']));
    }

    public function update(UpdateCommissionRequest $request, Commission $commission): JsonResponse
    {
        return response()->json($this->commissionService->updateEstimateOrStatus($commission, $request->validated()));
    }

    public function destroy(Commission $commission): JsonResponse
    {
        DB::transaction(function () use ($commission) {
            $deal = Deal::withTrashed()->lockForUpdate()->findOrFail($commission->deal_id);
            if ($deal->first_payment_confirmed_at || $commission->status === 'paid') {
                throw ValidationException::withMessages(['commission' => 'A commission with a confirmed payment cannot be deleted.']);
            }
            $commission->delete();
        });
        return response()->json(null, 204);
    }

    public function approve(Commission $commission): JsonResponse
    {
        return response()->json($this->commissionService->updateEstimateOrStatus($commission, ['status' => 'approved']));
    }

    public function reject(Commission $commission): JsonResponse
    {
        return response()->json($this->commissionService->updateEstimateOrStatus($commission, ['status' => 'rejected']));
    }

    public function markForPayout(Commission $commission): JsonResponse
    {
        return response()->json($this->commissionService->updateEstimateOrStatus($commission, ['status' => 'for_payout']));
    }
}
