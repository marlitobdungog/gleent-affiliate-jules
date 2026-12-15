<?php

namespace Database\Seeders;

use App\Models\Deal;
use App\Services\CommissionService;
use Illuminate\Database\Seeder;

class CommissionSeeder extends Seeder
{
    public function run(CommissionService $commissions): void
    {
        Deal::query()->where('status', 'won')->each(fn (Deal $deal) => $commissions->estimateForWonDeal($deal));
    }
}
