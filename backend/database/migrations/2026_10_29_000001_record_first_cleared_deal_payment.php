<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->decimal('first_payment_amount', 15, 2)->nullable();
            $table->timestamp('first_payment_confirmed_at')->nullable();
            $table->foreignId('first_payment_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Earlier unpaid commissions had no recorded evidence of cleared funds.
        DB::table('commissions')
            ->whereNull('paid_at')
            ->whereIn('status', ['pending_approval', 'approved', 'for_payout'])
            ->update(['status' => 'awaiting_payment']);
    }

    public function down(): void
    {
        // Keep estimates non-payable during rollback.
        DB::table('commissions')->where('status', 'awaiting_payment')->update(['status' => 'pending_approval']);
        Schema::table('deals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('first_payment_confirmed_by');
            $table->dropColumn(['first_payment_amount', 'first_payment_confirmed_at']);
        });
    }
};
