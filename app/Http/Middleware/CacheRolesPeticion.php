<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CacheRolesPeticion
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('roles_por_usuario', []);
        try {
            return $next($request);
        } finally {
            $request->attributes->remove('roles_por_usuario');
        }
    }
}
