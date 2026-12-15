<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PartnerAccessService
{
    public function revokeIfInactive(Partner $partner, string $status): void
    {
        if (! in_array($status, ['active', 'approved'], true)) {
            $this->revokeSessions($partner->user);
        }
    }

    public function revokeSessions(?User $user): void
    {
        if (! $user) {
            return;
        }

        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }
    }
}
