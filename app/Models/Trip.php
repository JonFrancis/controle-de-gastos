<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Trip extends Model
{
    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class);
    }
}
