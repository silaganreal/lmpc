<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialStatementSection extends Model
{
    protected $fillable = [
        'statement_type',
        'section_key',
        'name',
        'parent_id',
        'display_order',
        'is_active',
        'allows_account_mapping',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
            'allows_account_mapping' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FinancialStatementSection, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(
            FinancialStatementSection::class,
            'parent_id'
        );
    }

    /**
     * @return HasMany<FinancialStatementSection, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(
            FinancialStatementSection::class,
            'parent_id'
        )->orderBy('display_order');
    }

    /**
     * @return HasMany<FinancialStatementAccountMapping, $this>
     */
    public function accountMappings(): HasMany
    {
        return $this->hasMany(
            FinancialStatementAccountMapping::class,
            'section_id'
        )->orderBy('display_order');
    }
}
