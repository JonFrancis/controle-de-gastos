<?php

namespace App\Models;

use Database\Factories\TripExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['description', 'amount_cents', 'is_equal_split', 'user_share_cents'])]
class TripExpense extends Model
{
    /** @use HasFactory<TripExpenseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'is_equal_split' => 'boolean',
            'user_share_cents' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
