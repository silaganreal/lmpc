<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_statement_account_mappings', function (Blueprint $table) {
            // Keep an index available for the chart_of_account_id foreign key.
            $table->index(
                'chart_of_account_id',
                'fs_account_mappings_account_fk_index'
            );

            // Allow the same account in different sections, but not twice
            // in the same section.
            $table->unique(
                ['section_id', 'chart_of_account_id'],
                'fs_account_mappings_section_account_unique'
            );

            // Remove the old single-column unique constraint.
            $table->dropUnique('fs_account_mappings_account_unique');
        });
    }

    public function down(): void
    {
        Schema::table('financial_statement_account_mappings', function (Blueprint $table) {
            // Restore the original single-column unique constraint first.
            $table->unique(
                'chart_of_account_id',
                'fs_account_mappings_account_unique'
            );

            $table->dropUnique(
                'fs_account_mappings_section_account_unique'
            );

            $table->dropIndex(
                'fs_account_mappings_account_fk_index'
            );
        });
    }
};
