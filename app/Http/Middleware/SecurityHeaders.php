<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);
        view()->share('cspNonce', $nonce);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // geolocation=self: the delivery map picker uses the Geolocation API
        // from the top-level document; `geolocation=()` disabled the API
        // entirely (instant PERMISSION_DENIED, no browser prompt ever shown,
        // manual grants ignored). Same-origin only keeps it restrictive.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=self');

        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age='.config('security.hsts_max_age').'; includeSubDomains'
            );
        }

        $cspConfig = config('security.csp', []);
        $cspConfig['script_src'] = array_merge(
            $cspConfig['script_src'] ?? [],
            ["'nonce-{$nonce}'"],
        );

        // Vite serves development modules from its own origin (the local
        // Windows setup currently resolves localhost to IPv6 loopback).
        // Permit only the local HMR server, and only while Laravel is local
        // and the Vite hot file exists. Production CSP stays unchanged.
        if (app()->environment('local') && is_file(public_path('hot'))) {
            $viteHosts = ['http://[::1]:5173', 'http://localhost:5173', 'http://127.0.0.1:5173'];
            $cspConfig['script_src'] = array_merge($cspConfig['script_src'] ?? [], $viteHosts);
            $cspConfig['style_src'] = array_merge($cspConfig['style_src'] ?? [], $viteHosts);
            $cspConfig['connect_src'] = array_merge(
                $cspConfig['connect_src'] ?? [],
                $viteHosts,
                ['ws://[::1]:5173', 'ws://localhost:5173', 'ws://127.0.0.1:5173'],
            );
        }

        $csp = collect($cspConfig)
            ->map(fn (array $values, string $directive) => str_replace('_', '-', $directive).' '.implode(' ', $values))
            ->implode('; ');

        if ($csp !== '') {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
