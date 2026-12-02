<?php

use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/accounts', [WalletController::class, 'store']);
    Route::get('/accounts/{account}/balance', [WalletController::class, 'show'])->whereNumber('account');
    Route::post('/accounts/{account}/deposits', [WalletController::class, 'deposit'])->whereNumber('account');
    Route::post('/transfers', [WalletController::class, 'transfer']);
});
