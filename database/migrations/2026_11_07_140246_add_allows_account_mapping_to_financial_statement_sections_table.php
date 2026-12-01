<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_statement_sections', function (Blueprint $table) {
            $table->boolean('allows_account_mapping')
                ->default(false)
                ->after('is_active');
        });

        DB::table('financial_statement_sections')
            ->whereIn('section_key', [
                'current_assets',
                'non_current_assets',
                'current_liabilities',
                'non_current_liabilities',
                'paid_up_share_capital',
                'statutory_funds',
                'revenue',
                'interest_expenses_on_members_deposit',
                'administrative_costs',
            ])
            ->update(['allows_account_mapping' => true]);
    }

    public function down(): void
    {
        Schema::table('financial_statement_sections', function (Blueprint $table) {
            $table->dropColumn('allows_account_mapping');
        });
    }
};
