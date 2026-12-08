<?php

namespace App\Models;

use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory;

    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class);
    }
}
