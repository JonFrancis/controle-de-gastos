<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payment_method_id', 'closing_date', 'paid_at'])]
class CardInvoicePayment extends Model
{
    protected function casts(): array
    {
        return ['closing_date' => 'date', 'paid_at' => 'datetime'];
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
