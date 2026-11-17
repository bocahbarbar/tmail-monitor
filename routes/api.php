<?php

use App\Http\Controllers\Api\OtpApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| Prefix otomatis: /api
| Contoh: GET /api/example@mail.com  → OTP terakhir
|         GET /api/example@mail.com/all → 10 OTP terakhir
*/

// POST /api/otp → OTP terakhir, email di request body
Route::post('/otp', [OtpApiController::class, 'getLatestOtp']);

// POST /api/otp/all → 10 OTP terakhir, email di request body
Route::post('/otp/all', [OtpApiController::class, 'getAllOtp']);

// GET /api/otp/data → Fetch dari mail accounts & return OTP 2 menit terakhir (dipakai dashboard)
Route::get('/otp/data', [OtpApiController::class, 'fetchData'])->name('api.otp.data');

// POST /api/otp/test-inject → [TEST ONLY] Simulasi email masuk & ekstrak OTP tanpa temp-mail.io
Route::post('/otp/test-inject', [OtpApiController::class, 'testInject'])->name('api.otp.test-inject');
