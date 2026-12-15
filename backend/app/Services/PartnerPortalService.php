<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\MarketingAsset;
use App\Models\Partner;
use App\Models\Payout;
use App\Models\Product;
use App\Models\Referral;
use Illuminate\Support\Collection;

class PartnerPortalService
{
    private const LEAD_STAGE_DESCRIPTIONS = [
        'new' => 'Referrals received, awaiting initial contact',
        'contacted' => 'Outreach made, gathering requirements',
        'qualified' => 'Lead meets criteria and shows buying intent',
        'demo_scheduled' => 'Product demo booked with sales team',
        'proposal_sent' => 'Commercial proposal delivered',
        'closed_won' => 'Deal successfully closed',
        'closed_lost' => 'Opportunity did not convert',
        'invalid' => 'Lead did not meet qualification criteria',
        'duplicate' => 'Duplicate of an existing lead',
    ];

    private const LEAD_STAGE_ORDER = [
        'new',
        'contacted',
        'qualified',
        'demo_scheduled',
        'proposal_sent',
        'closed_won',
        'closed_lost',
    ];

    public function getProfile(Partner $partner): array
    {
        $partner->load('user');

        return $this->formatPartnerProfile($partner);
    }

    public function getDashboard(Partner $partner): array
    {
        $referrals = $partner->referrals()->with('product')->latest()->take(4)->get();
        $totalReferrals = $partner->referrals()->count();
        $closedDeals = $partner->deals()->where('status', 'won')->count();
        $activeLeads = $partner->referrals()
            ->where(function ($query) {
                $query->where(function ($crmQuery) {
                    $crmQuery->whereNotNull('crm_lead_id')
                        ->where(function ($stageQuery) {
                            $stageQuery->whereNull('crm_stage_code')
                                ->orWhereNotIn('crm_stage_code', ['won', 'lost']);
                        });
                })->orWhere(function ($affiliateQuery) {
                    $affiliateQuery->whereNull('crm_lead_id')
                        ->whereNotIn('status', ['closed_won', 'closed_lost', 'invalid', 'duplicate']);
                });
            })
            ->count();

        $totalEarnings = (float) $partner->commissions()
            ->whereIn('status', ['approved', 'for_payout', 'paid'])
            ->sum('commission_amount');

        $pendingPayout = (float) $partner->payouts()
            ->whereIn('status', ['draft', 'pending', 'processing'])
            ->sum('amount');

        if ($pendingPayout === 0.0) {
            $pendingPayout = (float) $partner->commissions()
                ->where('status', 'for_payout')
                ->sum('commission_amount');
        }

        $conversionRate = $totalReferrals > 0
            ? (int) round(($closedDeals / $totalReferrals) * 100)
            : 0;

        return [
            'kpi' => [
                'total_referrals' => $totalReferrals,
                'active_leads' => $activeLeads,
                'closed_deals' => $closedDeals,
                'total_earnings' => $totalEarnings,
                'pending_payout' => $pendingPayout,
                'conversion_rate' => $conversionRate,
            ],
            'recent_referrals' => $referrals->map(fn (Referral $referral) => $this->formatReferral($referral))->values(),
            'profile' => $this->formatPartnerProfile($partner),
        ];
    }

    public function getReferrals(Partner $partner): Collection
    {
        return $partner->referrals()
            ->with('product')
            ->latest()
            ->get()
            ->map(fn (Referral $referral) => $this->formatReferral($referral));
    }

    public function getLeadStages(Partner $partner): array
    {
        $crmStages = $partner->referrals()
            ->whereNotNull('crm_lead_id')
            ->selectRaw('crm_pipeline_id, crm_pipeline_name, crm_stage_id, crm_stage_code, crm_stage_name, crm_stage_sort_order, COUNT(*) as referral_count')
            ->groupBy('crm_pipeline_id', 'crm_pipeline_name', 'crm_stage_id', 'crm_stage_code', 'crm_stage_name', 'crm_stage_sort_order')
            ->orderBy('crm_pipeline_id')
            ->orderBy('crm_stage_sort_order')
            ->get()
            ->map(fn ($row) => [
                'key' => 'crm:'.$row->crm_pipeline_id.':'.$row->crm_stage_id,
                'stage' => $row->crm_stage_name ?: 'Unassigned CRM stage',
                'status' => 'crm_'.$row->crm_pipeline_id.'_'.$row->crm_stage_id,
                'stage_code' => $row->crm_stage_code,
                'pipeline' => $row->crm_pipeline_name,
                'count' => (int) $row->referral_count,
                'description' => $row->crm_pipeline_name ?: 'SprintHR CRM pipeline',
                'source' => 'crm',
                'sort_order' => (int) $row->crm_stage_sort_order,
            ]);

        $affiliateStages = $partner->referrals()
            ->whereNull('crm_lead_id')
            ->selectRaw('status, COUNT(*) as referral_count')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => [
                'key' => 'affiliate:'.$row->status,
                'stage' => $this->formatStatus($row->status),
                'status' => $row->status,
                'stage_code' => $row->status,
                'pipeline' => null,
                'count' => (int) $row->referral_count,
                'description' => self::LEAD_STAGE_DESCRIPTIONS[$row->status] ?? '',
                'source' => 'affiliate',
                'sort_order' => null,
            ]);

        return $crmStages->concat($affiliateStages)->values()->all();
    }

    public function getCommissions(Partner $partner): array
    {
        $commissions = $partner->commissions()
            ->with(['deal', 'product'])
            ->latest()
            ->get();

        $items = $commissions->map(fn (Commission $commission) => $this->formatCommission($commission));

        $totalEarned = (float) $commissions->whereIn('status', ['approved', 'for_payout', 'paid'])->sum('commission_amount');
        $pendingAmount = (float) $commissions
            ->whereIn('status', ['pending_approval', 'approved', 'for_payout'])
            ->sum('commission_amount');
        $paidAmount = (float) $commissions
            ->where('status', 'paid')
            ->sum('commission_amount');

        return [
            'summary' => [
                'total_earned' => $totalEarned,
                'pending_amount' => $pendingAmount,
                'paid_amount' => $paidAmount,
            ],
            'items' => $items->values(),
        ];
    }

    public function getPayouts(Partner $partner): array
    {
        $payouts = $partner->payouts()->latest()->get();
        $items = $payouts->map(fn (Payout $payout) => $this->formatPayout($payout));

        return [
            'summary' => [
                'total_paid' => (float) $payouts->where('status', 'paid')->sum('amount'),
                'pending_payout' => (float) $payouts->whereIn('status', ['draft', 'pending', 'processing'])->sum('amount'),
            ],
            'items' => $items->values(),
        ];
    }

    public function getMarketingAssets(Partner $partner): Collection
    {
        return MarketingAsset::query()
            ->where('is_active', true)
            ->where(function ($query) use ($partner) {
                $query->whereDoesntHave('products', fn ($productQuery) => $productQuery->withTrashed())
                    ->orWhereHas('products', fn ($productQuery) => $productQuery
                        ->where('status', 'active')
                        ->whereHas('partnerEligibilities', fn ($eligibilityQuery) => $eligibilityQuery
                            ->where('is_active', true)
                            ->where('partner_id', $partner->id)));
            })
            ->with(['products' => fn ($query) => $query
                ->where('status', 'active')
                ->whereHas('partnerEligibilities', fn ($eligibilityQuery) => $eligibilityQuery
                    ->where('is_active', true)
                    ->where('partner_id', $partner->id))
                ->select('products.id', 'name')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (MarketingAsset $asset) => $this->formatMarketingAsset($asset));
    }

    public function isMarketingAssetAvailable(MarketingAsset $asset, Partner $partner): bool
    {
        if (! $asset->is_active) {
            return false;
        }

        return ! $asset->products()->withTrashed()->exists()
            || $asset->products()
                ->where('status', 'active')
                ->whereHas('partnerEligibilities', fn ($query) => $query
                    ->where('is_active', true)
                    ->where('partner_id', $partner->id))
                ->exists();
    }

    public function getProducts(Partner $partner): Collection
    {
        return Product::query()
            ->where('status', 'active')
            ->whereHas('partnerEligibilities', fn ($query) => $query
                ->where('partner_id', $partner->id)
                ->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);
    }

    private function formatPartnerProfile(Partner $partner): array
    {
        return [
            'id' => $partner->id,
            'name' => $partner->name,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'company_name' => $partner->company_name,
            'partner_code' => $partner->partner_code,
            'partner_link' => $partner->partner_link,
            'status' => $this->formatStatus($partner->status),
            'status_raw' => $partner->status,
            'commission_type' => $partner->commission_type,
            'commission_rate' => (float) $partner->commission_rate,
            'joined_at' => $partner->joined_at?->toDateString(),
        ];
    }

    private function formatReferral(Referral $referral): array
    {
        return [
            'id' => (string) $referral->id,
            'lead_name' => $referral->lead_name,
            'company' => $referral->company_name,
            'email' => $referral->lead_email,
            'product' => $referral->product?->name,
            'status' => $referral->crm_stage_name ?: $this->formatStatus($referral->status),
            'status_raw' => $referral->status,
            'crm_pipeline_name' => $referral->crm_pipeline_name,
            'crm_stage_name' => $referral->crm_stage_name,
            'crm_stage_code' => $referral->crm_stage_code,
            'crm_stage_sort_order' => $referral->crm_stage_sort_order,
            'crm_stage_updated_at' => $referral->crm_stage_updated_at?->toISOString(),
            'source' => $referral->source,
            'signup_status' => $referral->signup_status,
            'submitted_at' => $referral->created_at?->toDateString(),
        ];
    }

    private function formatCommission(Commission $commission): array
    {
        $dealLabel = $commission->deal
            ? trim(($commission->deal->client_name ?: $commission->deal->deal_name).' — '.($commission->product?->name ?? ''))
            : ($commission->product?->name ?? 'Commission');

        $rate = $commission->commission_type === 'percentage'
            ? rtrim(rtrim(number_format((float) $commission->commission_rate, 2, '.', ''), '0'), '.').'%'
            : '₱'.number_format((float) $commission->commission_rate, 2);

        return [
            'id' => 'COM-'.str_pad((string) $commission->id, 4, '0', STR_PAD_LEFT),
            'deal' => $dealLabel,
            'amount' => (float) $commission->commission_amount,
            'rate' => $rate,
            'status' => $this->formatStatus($commission->status),
            'status_raw' => $commission->status,
            'earned_at' => $commission->status === 'awaiting_payment'
                ? null
                : ($commission->approved_at ?? $commission->created_at)?->toDateString(),
        ];
    }

    private function formatPayout(Payout $payout): array
    {
        return [
            'id' => 'PAY-'.str_pad((string) $payout->id, 3, '0', STR_PAD_LEFT),
            'period' => $this->formatPayoutPeriod($payout),
            'amount' => (float) $payout->amount,
            'method' => $payout->payment_method ?? 'Bank Transfer',
            'status' => $this->formatStatus($payout->status),
            'status_raw' => $payout->status,
            'requested_at' => $payout->created_at?->toDateString(),
            'paid_at' => $payout->paid_at?->toDateString(),
        ];
    }

    private function formatMarketingAsset(MarketingAsset $asset): array
    {
        return [
            'id' => (string) $asset->id,
            'title' => $asset->title,
            'type' => $asset->type,
            'format' => $asset->format,
            'size' => $this->formatFileSize($asset->file_size_bytes),
            'products' => $asset->products->pluck('name')->values(),
            'download_url' => '/api/partner/marketing-assets/'.$asset->id.'/download',
        ];
    }

    private function formatPayoutPeriod(Payout $payout): string
    {
        if ($payout->period_start && $payout->period_end) {
            return $payout->period_start->format('F Y');
        }

        return $payout->created_at?->format('F Y') ?? 'N/A';
    }

    private function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0).' KB';
        }

        return $bytes.' B';
    }

    private function formatStatus(string $status): string
    {
        return collect(explode('_', $status))
            ->map(fn (string $part) => ucfirst($part))
            ->implode(' ');
    }
}
