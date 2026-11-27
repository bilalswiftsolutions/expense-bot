<?php

declare(strict_types=1);

use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\VerifyWahaSignature;
use App\Http\Middleware\VerifyWhatsAppSignature;
use Illuminate\Support\Facades\Route;

Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])
    ->name('webhooks.whatsapp.verify');

Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
    ->middleware(VerifyWhatsAppSignature::class)
    ->name('webhooks.whatsapp.receive');

Route::post('webhooks/waha', [WhatsAppWebhookController::class, 'receiveWaha'])
    ->middleware(VerifyWahaSignature::class)
    ->name('webhooks.waha.receive');
