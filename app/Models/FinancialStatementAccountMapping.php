<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialStatementAccountMapping extends Model
{
    protected $fillable = [
        'section_id',
        'chart_of_account_id',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FinancialStatementSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(
            FinancialStatementSection::class,
            'section_id'
        );
    }

    /**
     * @return BelongsTo<ChartOfAccount, $this>
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(
            ChartOfAccount::class,
            'chart_of_account_id'
        );
    }
}
