<?php

use App\Http\Controllers\MobileSnapshotController;
use App\Http\Middleware\VerifyMobileSyncToken;
use Illuminate\Support\Facades\Route;

Route::post('/mobile/snapshot', [MobileSnapshotController::class, 'store'])
    ->middleware(VerifyMobileSyncToken::class)
    ->name('api.mobile.snapshot');
