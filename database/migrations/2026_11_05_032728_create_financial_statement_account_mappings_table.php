<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_statement_account_mappings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('section_id')
                ->constrained('financial_statement_sections')
                ->cascadeOnDelete();

            $table->foreignId('chart_of_account_id')
                ->constrained('chart_of_accounts')
                ->restrictOnDelete();

            $table->unsignedSmallInteger('display_order')->default(0);

            $table->timestamps();

            // An account can only be assigned to one financial statement section.
            $table->unique(
                'chart_of_account_id',
                'fs_account_mappings_account_unique'
            );

            $table->index(
                ['section_id', 'display_order'],
                'fs_account_mappings_section_order_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_statement_account_mappings');
    }
};
