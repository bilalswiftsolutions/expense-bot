<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RegisterIncomingMessage;
use App\Jobs\ProcessIncomingMessage;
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
     * Meta calls this for every message a user sends. The message is stored
     * and queued, and Meta gets its answer straight away.
     */
    public function receive(
        Request $request,
        WebhookPayloadParser $parser,
        RegisterIncomingMessage $register,
    ): JsonResponse {
        foreach ($parser->messages($request->json()->all()) as $inbound) {
            $message = $register->handle($inbound);

            if ($message->wasRecentlyCreated) {
                ProcessIncomingMessage::dispatch($message->id);
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
