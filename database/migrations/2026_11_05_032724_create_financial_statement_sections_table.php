<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_statement_sections', function (Blueprint $table) {
            $table->id();

            $table->string('statement_type', 30);
            $table->string('section_key', 100);
            $table->string('name', 150);

            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('financial_statement_sections')
                ->restrictOnDelete();

            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();

            $table->timestamps();

            $table->unique(
                ['statement_type', 'section_key'],
                'fs_sections_type_key_unique'
            );

            $table->index(
                ['statement_type', 'is_active', 'display_order'],
                'fs_sections_type_active_order_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_statement_sections');
    }
};
