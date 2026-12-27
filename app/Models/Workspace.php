<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name'])]
class Workspace extends Model
{
    public function getConnectionName(): ?string
    {
        return config('mobile.primary_database')
            ? (string) config('mobile.auth_connection', 'sqlite')
            : parent::getConnectionName();
    }
}
