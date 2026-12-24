<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MenuAccessMiddleware
{
    public static function menuFor(Request $request): ?string
    {
        $path = preg_replace('#^api/#', '', $request->path()) ?? $request->path();
        $method = strtoupper($request->method());

        if ($path === 'user' || $path === 'logout') return null;
        if (in_array($path, ['settings/tenant', 'settings/app'], true) && $method === 'GET') return null;
        if (str_starts_with($path, 'reports/')) return 'reports';
        if (str_starts_with($path, 'finance/') || str_starts_with($path, 'expenses')) return 'finance';
        if (str_starts_with($path, 'users') || str_starts_with($path, 'roles') || $path === 'password/email') return 'users';
        if (str_starts_with($path, 'settings/') || str_starts_with($path, 'tenant/export') || str_starts_with($path, 'integrations/google')) return 'settings';

        if (str_starts_with($path, 'products') || str_starts_with($path, 'categories')) {
            // Staff with the Pesanan menu still need to browse the catalog
            // while making an order. Mutations remain catalog-only.
            if ($method === 'GET' && ($path === 'products' || $path === 'categories')) return 'orders_or_catalog';
            return 'catalog';
        }
        if (str_starts_with($path, 'suppliers') || str_starts_with($path, 'inventory') || str_starts_with($path, 'product-batches') || str_starts_with($path, 'imports') || str_starts_with($path, 'sheets-sync')) return 'catalog';

        return 'orders';
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }
        if ($user->isOwner()) {
            return $next($request);
        }

        $menu = self::menuFor($request);
        $allowed = $menu === null
            || ($menu === 'orders_or_catalog'
                ? ($user->canAccessMenu('orders') || $user->canAccessMenu('catalog'))
                : $user->canAccessMenu($menu));
        abort_unless($allowed, 403, 'Menu ini tidak tersedia untuk role Anda.');

        return $next($request);
    }
}
