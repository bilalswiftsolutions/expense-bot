<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proves a webhook call really came from our WAHA container.
 *
 * WAHA signs the raw request body with a shared secret (HMAC-SHA512) and
 * sends the result in the X-Webhook-Hmac header.
 */
final readonly class VerifyWahaSignature
{
    public function __construct(
        #[Config('services.waha.webhook_secret')] private ?string $secret,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(blank($this->secret), Response::HTTP_FORBIDDEN, 'WAHA webhook secret is not configured.');

        $expected = hash_hmac('sha512', $request->getContent(), (string) $this->secret);

        abort_unless(
            hash_equals($expected, strtolower((string) $request->header('X-Webhook-Hmac'))),
            Response::HTTP_FORBIDDEN,
            'Invalid webhook signature.',
        );

        return $next($request);
    }
}
