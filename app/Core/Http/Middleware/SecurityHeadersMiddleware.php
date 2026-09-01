<?php

declare(strict_types=1);

namespace Intranet\Core\Http\Middleware;

use Intranet\Core\Http\MiddlewareInterface;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;

final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $response = $handler->handle($request);
        $isNewsletterPreview = preg_match('#^/admin/newsletters/(?:\d+/preview-document|preview-live)$#', $request->path()) === 1;

        if ($isNewsletterPreview) {
            return $response
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('X-Frame-Options', 'SAMEORIGIN')
                ->withHeader('Referrer-Policy', 'no-referrer')
                ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
                ->withHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data: https:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'")
                ->withHeader('Cache-Control', 'no-store');
        }

        return $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Content-Security-Policy', "default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'")
            ->withHeader('Cache-Control', 'no-store');
    }
}
