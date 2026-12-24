<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->role instanceof UserRole) {
            abort(403, 'Unauthorized.');
        }

        foreach ($roles as $role) {
            if ($user->role->value === $role) {
                return $next($request);
            }
            if ($role === 'owner') {
                $menu = MenuAccessMiddleware::menuFor($request);
                if ($menu === 'orders_or_catalog'
                    ? ($user->canAccessMenu('orders') || $user->canAccessMenu('catalog'))
                    : ($menu && $user->canAccessMenu($menu))) {
                    return $next($request);
                }
            }
        }

        abort(403, 'Insufficient role permissions.');
    }
}
