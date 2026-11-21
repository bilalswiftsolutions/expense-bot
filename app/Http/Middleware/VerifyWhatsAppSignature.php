<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proves a webhook call really came from Meta.
 *
 * Meta signs the raw request body with the app secret and sends the result
 * in the X-Hub-Signature-256 header. Anyone can find the webhook URL, so a
 * request without a valid signature is rejected before it is read.
 */
final readonly class VerifyWhatsAppSignature
{
    public function __construct(
        #[Config('services.whatsapp.app_secret')] private ?string $appSecret,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(blank($this->appSecret), Response::HTTP_FORBIDDEN, 'WhatsApp app secret is not configured.');

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), (string) $this->appSecret);

        abort_unless(
            hash_equals($expected, (string) $request->header('X-Hub-Signature-256')),
            Response::HTTP_FORBIDDEN,
            'Invalid webhook signature.',
        );

        return $next($request);
    }
}
