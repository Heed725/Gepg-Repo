<?php

use App\Http\Controllers\GepgController;
use Illuminate\Support\Facades\Route;

Route::post('/gepg/bill', [GepgController::class, 'receive'])->defaults('type', 'gepgBillSubResp');
Route::post('/gepg/payment', [GepgController::class, 'receive'])->defaults('type', 'gepgPmtSpInfo');
Route::post('/gepg/reconciliation', [GepgController::class, 'receive'])->defaults('type', 'gepgSpReconcResp');
