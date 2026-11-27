<?php

declare(strict_types=1);

use App\Actions\RegisterIncomingMessage;
use App\Data\InboundMessage;

it('gives a new user the currency and timezone of their country', function (string $phone, string $currency, string $timezone): void {
    $message = app(RegisterIncomingMessage::class)->handle(
        new InboundMessage(id: 'msg-'.$phone, from: $phone, type: 'text', text: 'hi'),
    );

    expect($message->user)
        ->currency->toBe($currency)
        ->timezone->toBe($timezone);
})->with([
    'Pakistan' => ['923001112222', 'PKR', 'Asia/Karachi'],
    'Saudi Arabia' => ['966500000001', 'SAR', 'Asia/Riyadh'],
    'United Arab Emirates' => ['971500000001', 'AED', 'Asia/Dubai'],
    'anywhere else' => ['447700900123', 'SAR', 'Asia/Riyadh'],
]);
