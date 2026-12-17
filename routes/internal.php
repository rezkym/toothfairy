<?php

use App\Http\Controllers\Internal\WhatsappEventController;
use App\Http\Middleware\VerifyWhatsappServiceSignature;
use Illuminate\Support\Facades\Route;

// Rute antar-layanan, di luar grup `web` (tanpa sesi, cookie, dan CSRF); hanya terjangkau dari jaringan internal (07-environments-docker-staging.md).
Route::post('internal/whatsapp/events', [WhatsappEventController::class, 'store'])
    ->middleware(VerifyWhatsappServiceSignature::class)->name('internal.whatsapp.events');
