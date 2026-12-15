<?php

namespace App\Services;

use App\Models\Application;
use App\Models\PartnerProductEligibility;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function __construct(private readonly PartnerService $partnerService) {}

    public function submit(User $user, array $data): Application
    {
        return DB::transaction(function () use ($user, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $application = Application::withTrashed()->where('user_id', $user->id)->first();

            if ($user->partner()->exists() || ($application
                && ! $application->trashed()
                && $application->status !== 'needs_more_info')) {
                throw ValidationException::withMessages(['application' => ['You already have an application for this account.']]);
            }

            $application ??= new Application;
            $application->fill(array_merge($data, [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'target_product_id' => $application->target_product_id ?? $this->defaultTargetProductId(),
                'status' => 'submitted',
            ]));

            if ($application->trashed()) {
                $application->restore();
            } else {
                $application->save();
            }

            return $application;
        });
    }

    public function record(array $data): Application
    {
        return Application::create(array_merge($data, [
            'target_product_id' => $data['target_product_id'] ?? $this->defaultTargetProductId(),
            'status' => 'submitted',
        ]));
    }

    public function approve(Application $application): array
    {
        return DB::transaction(function () use ($application) {
            $user = $application->user()->lockForUpdate()->first();
            $application = Application::query()->lockForUpdate()->findOrFail($application->id);

            if (! $user?->isPartner() || ! $user->hasVerifiedEmail() || $application->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'application' => ['The applicant must submit from a verified Gleent Affiliate account.'],
                ]);
            }

            if (! in_array($application->status, ['submitted', 'under_review', 'needs_more_info'], true)
                || $user->partner()->exists()) {
                throw ValidationException::withMessages([
                    'application' => ['This application is no longer available for approval.'],
                ]);
            }

            $targetProduct = $application->target_product_id ? Product::find($application->target_product_id) : null;
            if (! $targetProduct || $targetProduct->status !== 'active') {
                throw ValidationException::withMessages([
                    'target_product_id' => ['The selected product is not active and cannot be approved for promotion.'],
                ]);
            }

            $defaultType = $targetProduct?->default_commission_type
                ?? Setting::where('key', 'default_commission_type')->value('value')
                ?? 'percentage';
            $defaultRate = $targetProduct?->default_commission_rate
                ?? Setting::where('key', 'default_commission_rate')->value('value')
                ?? 10;

            $partner = $this->partnerService->createPartner([
                'user_id' => $user->id,
                'name' => $application->name,
                'email' => $user->email,
                'phone' => $application->phone,
                'company_name' => $application->company_name,
                'status' => 'active',
                'commission_type' => $defaultType,
                'commission_rate' => $defaultRate,
                'joined_at' => now(),
                'approved_at' => now(),
            ]);

            PartnerProductEligibility::create([
                'partner_id' => $partner->id,
                'product_id' => $targetProduct->id,
                'is_active' => true,
            ]);

            $application->update(['status' => 'approved']);

            return [
                'partner' => $partner,
            ];
        });
    }

    protected function defaultTargetProductId(): int
    {
        $productId = Product::where('slug', 'sprinthr')->where('status', 'active')->value('id')
            ?? Product::where('status', 'active')->value('id');

        if (! $productId) {
            throw ValidationException::withMessages([
                'target_product_id' => ['No default product is configured.'],
            ]);
        }

        return $productId;
    }
}
