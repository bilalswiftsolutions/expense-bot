<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WhatsApp\WahaSessions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

#[Signature('waha:connect
    {--code : Link by typing a code on the phone instead of scanning a QR code}')]
#[Description('Set up the WAHA session and link the bot\'s WhatsApp number')]
class ConnectWaha extends Command
{
    private const array SETTLED = ['SCAN_QR_CODE', 'WORKING', 'FAILED'];

    public function handle(
        WahaSessions $sessions,
        #[Config('expenses.bot_phone')] ?string $botPhone,
    ): int {
        $this->components->task('Configuring the WAHA session', fn () => $sessions->configure());

        $status = $this->waitForSettledStatus($sessions);

        return match ($status['status'] ?? null) {
            'WORKING' => $this->linked($status, $botPhone),
            'SCAN_QR_CODE' => $this->option('code') ? $this->showCode($sessions, $botPhone) : $this->showQrCode($sessions),
            default => $this->failed($status),
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function waitForSettledStatus(WahaSessions $sessions): ?array
    {
        $status = null;

        foreach (range(1, 30) as $attempt) {
            $status = $sessions->status();

            if (in_array($status['status'] ?? null, self::SETTLED, true)) {
                return $status;
            }

            Sleep::for(2)->seconds();
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function linked(array $status, ?string $botPhone): int
    {
        $me = is_array($status['me'] ?? null) ? $status['me'] : [];
        $id = is_string($me['id'] ?? null) ? $me['id'] : 'unknown';
        $phone = strstr($id, '@', true) ?: $id;

        $this->components->info("WhatsApp is linked as {$phone}.");

        if ($botPhone !== null && $phone !== $botPhone) {
            $this->components->warn("EXPENSES_BOT_PHONE is {$botPhone}, but the linked number is {$phone}.");
        }

        return self::SUCCESS;
    }

    private function showQrCode(WahaSessions $sessions): int
    {
        $png = $sessions->qrCodePng();

        if ($png === null) {
            $this->components->error('WAHA did not return a QR code. Open the WAHA dashboard instead: http://localhost:3000/dashboard');

            return self::FAILURE;
        }

        Storage::disk('local')->put('waha-qr.png', $png);

        $this->components->info('Scan the QR code with the bot\'s phone.');
        $this->components->bulletList([
            'QR code: storage/app/private/waha-qr.png (it changes every few seconds; run this command again if it expires)',
            'On the phone: WhatsApp → Settings → Linked devices → Link a device',
            'Or use the WAHA dashboard: http://localhost:3000/dashboard',
            'Then run this command again to confirm the link',
        ]);

        return self::SUCCESS;
    }

    private function showCode(WahaSessions $sessions, ?string $botPhone): int
    {
        if ($botPhone === null) {
            $this->components->error('Set EXPENSES_BOT_PHONE in .env to link with a code.');

            return self::FAILURE;
        }

        $code = $sessions->requestLinkCode($botPhone);

        if ($code === null) {
            $this->components->error('WAHA did not return a code. Try the QR code instead.');

            return self::FAILURE;
        }

        $this->components->info("Link code: {$code}");
        $this->components->bulletList([
            'On the phone: WhatsApp → Settings → Linked devices → Link a device',
            'Choose "Link with phone number instead" and type the code',
            'Then run this command again to confirm the link',
        ]);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>|null  $status
     */
    private function failed(?array $status): int
    {
        $this->components->error('The WAHA session is '.($status['status'] ?? 'not responding').'. Check: docker compose logs waha');

        return self::FAILURE;
    }
}
