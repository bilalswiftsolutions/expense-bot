<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ReceiveInboundMessage;
use App\Services\WhatsApp\WahaPayloadParser;
use App\Services\WhatsApp\WebhookPayloadParser;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    /**
     * Meta calls this once, when the webhook URL is saved in the developer
     * dashboard. Echoing the challenge back proves we own the URL.
     */
    public function verify(
        Request $request,
        #[Config('services.whatsapp.verify_token')] ?string $verifyToken,
    ): Response {
        $matches = filled($verifyToken)
            && $request->query('hub_mode') === 'subscribe'
            && hash_equals((string) $verifyToken, (string) $request->query('hub_verify_token'));

        abort_unless($matches, Response::HTTP_FORBIDDEN);

        return response((string) $request->query('hub_challenge'), Response::HTTP_OK)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * Meta's Cloud API calls this for every message a user sends.
     */
    public function receive(
        Request $request,
        WebhookPayloadParser $parser,
        ReceiveInboundMessage $receive,
    ): JsonResponse {
        foreach ($parser->messages($request->json()->all()) as $inbound) {
            $receive->handle($inbound);
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Our WAHA container calls this for every message the linked number
     * receives.
     */
    public function receiveWaha(
        Request $request,
        WahaPayloadParser $parser,
        ReceiveInboundMessage $receive,
    ): JsonResponse {
        $inbound = $parser->message($request->json()->all());

        if ($inbound !== null) {
            $receive->handle($inbound);
        }

        return response()->json(['status' => 'ok']);
    }
}
