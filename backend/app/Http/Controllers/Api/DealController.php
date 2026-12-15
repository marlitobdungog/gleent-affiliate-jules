<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDealRequest;
use App\Http\Requests\UpdateDealRequest;
use App\Models\Deal;
use App\Services\DealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealController extends Controller
{
    protected $dealService;

    public function __construct(DealService $dealService)
    {
        $this->dealService = $dealService;
    }

    public function index(): JsonResponse
    {
        return response()->json(Deal::with(['partner', 'product', 'referral'])->get());
    }

    public function store(StoreDealRequest $request): JsonResponse
    {
        $deal = $this->dealService->createDeal($request->validated());
        return response()->json($deal, 201);
    }

    public function show(Deal $deal): JsonResponse
    {
        return response()->json($deal->load(['partner', 'product', 'referral', 'commission']));
    }

    public function update(UpdateDealRequest $request, Deal $deal): JsonResponse
    {
        $deal = $this->dealService->updateDeal($deal, $request->validated());
        return response()->json($deal);
    }

    public function destroy(Deal $deal): JsonResponse
    {
        $this->dealService->deleteDeal($deal);
        return response()->json(null, 204);
    }

    public function confirmFirstPayment(Request $request, Deal $deal): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999999.99'],
            'funds_received' => ['required', 'accepted'],
        ]);

        return response()->json($this->dealService->confirmFirstPayment($deal, (string) $validated['amount'], $request->user()->id));
    }
}
